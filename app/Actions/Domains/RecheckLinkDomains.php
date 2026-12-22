<?php

namespace App\Actions\Domains;

use App\Models\LinkDomain;
use App\Support\ActivityLogger;

/**
 * Daily recheck of verified domains. A domain whose TXT record has been
 * missing for ALLOWED_FAILED_CHECKS checks in a row stops serving links and
 * must be verified again, so a host that changed hands is not kept.
 * A failed lookup (timeout) does not count against the domain.
 */
class RecheckLinkDomains
{
    public function __construct(private VerifyLinkDomain $verify) {}

    /** @return array{checked: int, lapsed: int} */
    public function handle(): array
    {
        $checked = 0;
        $lapsed = 0;

        LinkDomain::query()->whereNotNull('verified_hostname')->whereNull('suspended_at')
            ->with('workspace')->orderBy('id')->each(function (LinkDomain $domain) use (&$checked, &$lapsed) {
                $present = $this->verify->recordPresent($domain);
                $checked++;

                if ($present === null) {
                    return;
                }

                if ($present) {
                    $domain->forceFill(['last_checked_at' => now(), 'failed_checks' => 0])->save();

                    return;
                }

                $failures = $domain->failed_checks + 1;
                if ($failures < LinkDomain::ALLOWED_FAILED_CHECKS) {
                    $domain->forceFill(['last_checked_at' => now(), 'failed_checks' => $failures])->save();

                    return;
                }

                $domain->forceFill([
                    'last_checked_at' => now(),
                    'failed_checks' => $failures,
                    'verified_hostname' => null,
                    'verified_at' => null,
                ])->save();
                ActivityLogger::record($domain->workspace, null, 'domain.lapsed', $domain, ['name' => $domain->hostname]);
                $lapsed++;
            });

        return ['checked' => $checked, 'lapsed' => $lapsed];
    }
}
