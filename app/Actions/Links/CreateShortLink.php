<?php

namespace App\Actions\Links;

use App\Models\LinkChange;
use App\Models\LinkDomain;
use App\Models\ShortLink;
use App\Models\User;
use App\Models\Workspace;
use App\ShortLinks\Alias;
use App\Support\ActivityLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Reserves an alias and saves the link. The unique index on short_links.alias
 * decides concurrent claims: exactly one insert wins, the other gets a
 * validation error. Generated aliases retry a bounded number of times.
 */
class CreateShortLink
{
    /**
     * @param  array{destination: string, alias?: ?string, password?: ?string, expires_at?: ?Carbon, creation_key?: ?string, domain?: ?LinkDomain}  $data
     */
    public function handle(User $actor, Workspace $workspace, array $data): ShortLink
    {
        $key = $data['creation_key'] ?? null;
        if ($key && ($existing = $this->replayed($actor, $workspace, $key))) {
            return $existing;
        }

        // A branded domain must belong to this workspace and be serving links right now.
        $domain = $data['domain'] ?? null;
        if ($domain) {
            $domain = $workspace->linkDomains()->whereKey($domain->getKey())->first();
            if (! $domain?->isActive()) {
                throw ValidationException::withMessages(['domain' => 'Choose a verified domain of this workspace.']);
            }
        }

        $chosen = Alias::normalize($data['alias'] ?? null);
        if ($chosen !== '' && ! Alias::isValid($chosen)) {
            throw ValidationException::withMessages(['alias' => 'Use 4–40 lowercase letters, digits and dashes.']);
        }
        $attempts = $chosen === '' ? Alias::GENERATE_ATTEMPTS : 1;

        for ($i = 1; $i <= $attempts; $i++) {
            $alias = $chosen !== '' ? $chosen : Alias::random();

            if ($chosen !== '' && ShortLink::withTrashed()->where('alias', $alias)->exists()) {
                throw $this->taken();
            }

            try {
                return DB::transaction(function () use ($actor, $workspace, $data, $alias, $key, $domain) {
                    $link = ShortLink::query()->create([
                        'workspace_id' => $workspace->getKey(),
                        'link_domain_id' => $domain?->getKey(),
                        'alias' => $alias,
                        'destination' => $data['destination'],
                        'status' => ShortLink::ENABLED,
                        'password_hash' => filled($data['password'] ?? null) ? Hash::make($data['password']) : null,
                        'expires_at' => $data['expires_at'] ?? null,
                        'revision' => 1,
                        'created_by' => $actor->getKey(),
                        'creation_key' => $key,
                    ]);

                    LinkChange::record($link, $actor, 'created');
                    ActivityLogger::record($workspace, $actor, 'link.created', $link, ['name' => $alias]);

                    return $link;
                });
            } catch (UniqueConstraintViolationException $e) {
                // The same form submitted twice at once: return the first link.
                if ($key && ($existing = $this->replayed($actor, $workspace, $key))) {
                    return $existing;
                }

                if ($chosen !== '') {
                    throw $this->taken();
                }
            }
        }

        throw ValidationException::withMessages(['alias' => 'A free alias could not be generated. Try again or enter your own.']);
    }

    private function replayed(User $actor, Workspace $workspace, string $key): ?ShortLink
    {
        return $workspace->shortLinks()
            ->where('creation_key', $key)
            ->where('created_by', $actor->getKey())
            ->first();
    }

    private function taken(): ValidationException
    {
        return ValidationException::withMessages(['alias' => 'This alias is already taken. Aliases stay reserved even after a link is deleted.']);
    }
}
