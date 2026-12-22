<?php

namespace App\Actions\Links;

use App\Models\AbuseReport;
use App\Models\LinkChange;
use App\Models\ShortLink;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Operator decisions. Suspension stops redirects on the next request and
 * survives owner edits and status changes until an operator restores it.
 */
class ModerateShortLink
{
    public function suspend(User $operator, ShortLink $link, string $reason): ShortLink
    {
        return DB::transaction(function () use ($operator, $link, $reason) {
            /** @var ShortLink $fresh */
            $fresh = ShortLink::withTrashed()->whereKey($link->getKey())->lockForUpdate()->firstOrFail();
            $fresh->forceFill(['suspended_at' => now(), 'suspension_reason' => $reason])->save();
            LinkChange::record($fresh, $operator, 'suspended');

            $fresh->abuseReports()->whereNull('resolved_at')->update([
                'reviewed_by' => $operator->getKey(),
                'decision' => 'suspended',
                'resolved_at' => now(),
            ]);

            return $fresh;
        });
    }

    public function restore(User $operator, ShortLink $link): ShortLink
    {
        return DB::transaction(function () use ($operator, $link) {
            /** @var ShortLink $fresh */
            $fresh = ShortLink::withTrashed()->whereKey($link->getKey())->lockForUpdate()->firstOrFail();
            if (! $fresh->isSuspended()) {
                return $fresh;
            }
            $fresh->forceFill(['suspended_at' => null, 'suspension_reason' => null])->save();
            LinkChange::record($fresh, $operator, 'restored');

            return $fresh;
        });
    }

    public function dismiss(User $operator, AbuseReport $report): void
    {
        if ($report->resolved_at !== null) {
            return;
        }

        $report->forceFill([
            'reviewed_by' => $operator->getKey(),
            'decision' => 'dismissed',
            'resolved_at' => now(),
        ])->save();
    }
}
