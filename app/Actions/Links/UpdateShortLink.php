<?php

namespace App\Actions\Links;

use App\Models\LinkChange;
use App\Models\ShortLink;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Changes the destination, password or expiry. Any change increments the
 * revision, which invalidates every unlock grant for the old revision. The
 * alias, the printed address and an operator suspension are never touched.
 */
class UpdateShortLink
{
    /**
     * @param  array{destination: string, password_action: string, password?: ?string, expires_at?: ?Carbon}  $data
     *                                                                                                               password_action is keep, set or remove.
     */
    public function handle(User $actor, ShortLink $link, array $data): ShortLink
    {
        return DB::transaction(function () use ($actor, $link, $data) {
            /** @var ShortLink $fresh */
            $fresh = ShortLink::query()->whereKey($link->getKey())->lockForUpdate()->firstOrFail();

            $actions = [];
            $changes = [];

            if ($data['destination'] !== $fresh->destination) {
                $changes['destination'] = $data['destination'];
                $actions[] = 'destination_changed';
            }

            if ($data['password_action'] === 'set' && filled($data['password'] ?? null)) {
                $changes['password_hash'] = Hash::make($data['password']);
                $actions[] = 'password_changed';
            } elseif ($data['password_action'] === 'remove' && $fresh->password_hash !== null) {
                $changes['password_hash'] = null;
                $actions[] = 'password_removed';
            }

            $expires = $data['expires_at'] ?? null;
            if (! $this->sameInstant($expires, $fresh->expires_at)) {
                $changes['expires_at'] = $expires;
                $actions[] = 'expiry_changed';
            }

            if ($changes === []) {
                return $fresh;
            }

            $changes['revision'] = $fresh->revision + 1;
            $fresh->forceFill($changes)->save();

            foreach ($actions as $action) {
                LinkChange::record($fresh, $actor, $action);
            }
            ActivityLogger::record($fresh->workspace, $actor, 'link.updated', $fresh, ['name' => $fresh->alias, 'fields' => $actions]);

            return $fresh;
        });
    }

    private function sameInstant(?Carbon $a, ?Carbon $b): bool
    {
        if ($a === null || $b === null) {
            return $a === $b;
        }

        return $a->getTimestamp() === $b->getTimestamp();
    }
}
