<?php

namespace App\Actions\Domains;

use App\Models\LinkDomain;
use App\Models\User;
use App\Models\Workspace;
use App\ShortLinks\Hostname;
use App\Support\ActivityLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Claims a hostname for a workspace. The claim serves nothing until the
 * workspace proves control with a DNS TXT record (VerifyLinkDomain).
 * Several workspaces may wait on the same host; the first to verify wins.
 */
class AddLinkDomain
{
    public function handle(User $actor, Workspace $workspace, string $input): LinkDomain
    {
        $host = Hostname::normalize($input, $problem);
        if ($host === null) {
            throw ValidationException::withMessages(['hostname' => $problem]);
        }

        if ($workspace->linkDomains()->count() >= LinkDomain::MAX_PER_WORKSPACE) {
            throw ValidationException::withMessages(['hostname' => 'A workspace can have up to '.LinkDomain::MAX_PER_WORKSPACE.' domains. Remove one first.']);
        }

        // A domain held by the operator, or already serving another workspace, cannot be claimed.
        $held = LinkDomain::query()->where('hostname', $host)
            ->where(fn ($q) => $q->whereNotNull('suspended_at')->orWhereNotNull('verified_hostname'))
            ->where('workspace_id', '!=', $workspace->getKey())
            ->exists();
        if ($held) {
            throw ValidationException::withMessages(['hostname' => 'This domain is already in use on this installation.']);
        }

        try {
            $domain = $workspace->linkDomains()->create([
                'hostname' => $host,
                'verification_token' => Str::lower(Str::random(32)),
                'created_by' => $actor->getKey(),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['hostname' => 'This workspace already has that domain.']);
        }

        ActivityLogger::record($workspace, $actor, 'domain.added', $domain, ['name' => $host]);

        return $domain;
    }
}
