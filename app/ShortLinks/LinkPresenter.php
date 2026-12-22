<?php

namespace App\ShortLinks;

use App\Models\ShortLink;

/** The JSON shape of a link in the REST API. Never includes the password. */
class LinkPresenter
{
    public static function toArray(ShortLink $link): array
    {
        return [
            'id' => $link->id,
            'alias' => $link->alias,
            'url' => $link->publicUrl(),
            'destination' => $link->destination,
            'domain' => $link->link_domain_id ? $link->domain?->hostname : null,
            'status' => $link->status,
            'state' => self::state($link),
            'password_protected' => $link->isProtected(),
            'expires_at' => $link->expires_at?->toIso8601ZuluString(),
            'redirects' => (int) ($link->redirects ?? $link->dailyVisits()->sum('count')),
            'created_at' => $link->created_at?->toIso8601ZuluString(),
            'updated_at' => $link->updated_at?->toIso8601ZuluString(),
        ];
    }

    /** One word for what a visitor gets right now. */
    public static function state(ShortLink $link): string
    {
        return match (true) {
            $link->isSuspended() || $link->isDomainSuspended() => 'suspended',
            $link->isPaused() => 'paused',
            $link->isExpired() => 'expired',
            default => 'active',
        };
    }
}
