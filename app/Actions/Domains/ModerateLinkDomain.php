<?php

namespace App\Actions\Domains;

use App\Models\LinkDomain;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;

/**
 * Operator decisions on a whole domain. A suspended domain stops every link
 * on it, on its own host and on the installation's address alike, and its
 * owners cannot remove or re-verify it until an operator restores it.
 */
class ModerateLinkDomain
{
    public function suspend(User $operator, LinkDomain $domain, string $reason): LinkDomain
    {
        return DB::transaction(function () use ($operator, $domain, $reason) {
            /** @var LinkDomain $fresh */
            $fresh = LinkDomain::query()->whereKey($domain->getKey())->lockForUpdate()->firstOrFail();
            $fresh->forceFill(['suspended_at' => now(), 'suspension_reason' => $reason, 'suspended_by' => $operator->getKey()])->save();
            ActivityLogger::record($fresh->workspace, $operator, 'domain.suspended', $fresh, ['name' => $fresh->hostname]);

            return $fresh;
        });
    }

    public function restore(User $operator, LinkDomain $domain): LinkDomain
    {
        return DB::transaction(function () use ($operator, $domain) {
            /** @var LinkDomain $fresh */
            $fresh = LinkDomain::query()->whereKey($domain->getKey())->lockForUpdate()->firstOrFail();
            if (! $fresh->isSuspended()) {
                return $fresh;
            }
            $fresh->forceFill(['suspended_at' => null, 'suspension_reason' => null, 'suspended_by' => null])->save();
            ActivityLogger::record($fresh->workspace, $operator, 'domain.restored', $fresh, ['name' => $fresh->hostname]);

            return $fresh;
        });
    }
}
