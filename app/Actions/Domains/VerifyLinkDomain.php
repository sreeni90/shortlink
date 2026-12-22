<?php

namespace App\Actions\Domains;

use App\Models\LinkDomain;
use App\Models\User;
use App\ShortLinks\Dns\DnsResolver;
use App\Support\ActivityLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Proves control of a branded domain: the TXT record
 * _shortlink-challenge.<host> must hold shortlink-verification=<token>.
 * Only DNS is asked; no web page on the domain is fetched.
 */
class VerifyLinkDomain
{
    public function __construct(private DnsResolver $dns) {}

    /** Whether the domain's challenge record is published right now; null when DNS could not be asked. */
    public function recordPresent(LinkDomain $domain): ?bool
    {
        $values = $this->dns->txt($domain->recordName());
        if ($values === null) {
            return null;
        }

        foreach ($values as $value) {
            if (hash_equals($domain->recordValue(), trim($value, " \t\"'"))) {
                return true;
            }
        }

        return false;
    }

    public function handle(User $actor, LinkDomain $domain): LinkDomain
    {
        if ($domain->isSuspended()) {
            throw ValidationException::withMessages(['verify' => 'The site operator suspended this domain. It cannot be verified until they restore it.']);
        }

        if ($domain->isVerified()) {
            return $domain;
        }

        $present = $this->recordPresent($domain);
        if ($present === null) {
            throw ValidationException::withMessages(['verify' => 'DNS could not be checked just now. Try again in a minute.']);
        }
        if (! $present) {
            throw ValidationException::withMessages(['verify' => 'The TXT record was not found yet. DNS changes can take up to an hour to show; check the name and value, then try again.']);
        }

        if (LinkDomain::query()->where('hostname', $domain->hostname)->whereNotNull('suspended_at')->exists()) {
            throw ValidationException::withMessages(['verify' => 'This domain is already in use on this installation.']);
        }

        try {
            DB::transaction(function () use ($domain) {
                $domain->forceFill([
                    'verified_hostname' => $domain->hostname,
                    'verified_at' => now(),
                    'last_checked_at' => now(),
                    'failed_checks' => 0,
                ])->save();
            });
        } catch (UniqueConstraintViolationException) {
            $domain->refresh();
            throw ValidationException::withMessages(['verify' => 'This domain is already in use on this installation.']);
        }

        ActivityLogger::record($domain->workspace, $actor, 'domain.verified', $domain, ['name' => $domain->hostname]);

        return $domain;
    }
}
