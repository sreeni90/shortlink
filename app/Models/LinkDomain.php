<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A branded host such as go.example.com. A workspace proves it controls the
 * host with a DNS TXT record before the host can serve its links. Operators
 * can suspend a domain; suspension stops every link on it until restored.
 */
class LinkDomain extends Model
{
    /** The record name is this prefix, a dot and the hostname. */
    public const RECORD_PREFIX = '_shortlink-challenge';

    public const RECORD_VALUE_PREFIX = 'shortlink-verification=';

    /** Daily rechecks that may fail in a row before the domain stops serving. */
    public const ALLOWED_FAILED_CHECKS = 3;

    public const MAX_PER_WORKSPACE = 10;

    protected $guarded = ['id'];

    protected $hidden = ['verification_token'];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'suspended_at' => 'datetime',
            'failed_checks' => 'integer',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function shortLinks(): HasMany
    {
        return $this->hasMany(ShortLink::class);
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null && $this->verified_hostname !== null;
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /** Verified and not suspended: the host serves this workspace's links. */
    public function isActive(): bool
    {
        return $this->isVerified() && ! $this->isSuspended();
    }

    public function recordName(): string
    {
        return self::RECORD_PREFIX.'.'.$this->hostname;
    }

    public function recordValue(): string
    {
        return self::RECORD_VALUE_PREFIX.$this->verification_token;
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->isSuspended() => 'Suspended',
            $this->isVerified() => 'Verified',
            default => 'Waiting for DNS',
        };
    }

    public function baseUrl(): string
    {
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) === 'http' ? 'http' : 'https';

        return $scheme.'://'.$this->hostname;
    }

    /** Hostnames that currently serve links, for the "points back into this shortener" rule. */
    public static function servedHostnames(): array
    {
        return self::query()->whereNotNull('verified_hostname')->pluck('verified_hostname')->all();
    }

    /** The verified domain row (suspended or not) that a request host belongs to. */
    public static function forHost(string $host): ?self
    {
        return self::query()->where('verified_hostname', strtolower(rtrim($host, '.')))->first();
    }
}
