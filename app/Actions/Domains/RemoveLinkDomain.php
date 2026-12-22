<?php

namespace App\Actions\Domains;

use App\Models\LinkDomain;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Validation\ValidationException;

/**
 * Removes a branded domain. Refused while links still use it, because their
 * printed addresses would stop working, and while an operator holds it.
 */
class RemoveLinkDomain
{
    public function handle(User $actor, LinkDomain $domain): void
    {
        if ($domain->isSuspended()) {
            throw ValidationException::withMessages(['remove' => 'The site operator suspended this domain, so it stays until they restore it.']);
        }

        $inUse = $domain->shortLinks()->count();
        if ($inUse > 0) {
            throw ValidationException::withMessages(['remove' => 'Links still use this domain ('.$inUse.'). Delete them first; their printed addresses would stop working.']);
        }

        ActivityLogger::record($domain->workspace, $actor, 'domain.removed', $domain, ['name' => $domain->hostname]);
        $domain->delete();
    }
}
