<?php

namespace App\ShortLinks;

use App\Models\ShortLink;
use Illuminate\Contracts\Session\Session;

/**
 * Short-lived session access to a password-protected link. A grant is tied to
 * the link revision, so any edit (including a new password) invalidates it.
 */
class UnlockGrants
{
    public const MINUTES = 30;

    private const KEY = 'short_link_grants';

    public function __construct(private Session $session) {}

    public function grant(ShortLink $link): void
    {
        $grants = $this->session->get(self::KEY, []);
        $grants[$link->getKey()] = ['revision' => $link->revision, 'until' => now()->addMinutes(self::MINUTES)->getTimestamp()];
        // Keep the session small: drop grants that have run out.
        $grants = array_filter($grants, fn ($g) => ($g['until'] ?? 0) > time());
        $this->session->put(self::KEY, $grants);
    }

    public function allows(ShortLink $link): bool
    {
        $grant = $this->session->get(self::KEY.'.'.$link->getKey());

        return is_array($grant)
            && (int) ($grant['revision'] ?? 0) === (int) $link->revision
            && (int) ($grant['until'] ?? 0) > now()->getTimestamp();
    }
}
