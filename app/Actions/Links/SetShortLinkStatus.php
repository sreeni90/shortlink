<?php

namespace App\Actions\Links;

use App\Models\LinkChange;
use App\Models\ShortLink;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enabled ↔ paused. Pausing takes effect on the next request because
 * redirects are never cached. Owners cannot reactivate a suspended link.
 */
class SetShortLinkStatus
{
    public function handle(User $actor, ShortLink $link, string $status): ShortLink
    {
        return DB::transaction(function () use ($actor, $link, $status) {
            /** @var ShortLink $fresh */
            $fresh = ShortLink::query()->whereKey($link->getKey())->lockForUpdate()->firstOrFail();

            if ($status === ShortLink::ENABLED && $fresh->isSuspended()) {
                throw ValidationException::withMessages(['status' => 'This link was suspended by the site operator. Only the operator can restore it.']);
            }

            if ($fresh->status === $status) {
                return $fresh;
            }

            $fresh->forceFill(['status' => $status])->save();
            $action = $status === ShortLink::PAUSED ? 'paused' : 'resumed';
            LinkChange::record($fresh, $actor, $action);
            ActivityLogger::record($fresh->workspace, $actor, 'link.'.$action, $fresh, ['name' => $fresh->alias]);

            return $fresh;
        });
    }
}
