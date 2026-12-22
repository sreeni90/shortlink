<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A campaign link. Only actions write these rows: nothing is mass assignable
 * from requests, so status, suspension and revision cannot be posted.
 */
#[Hidden(['password_hash', 'creation_key'])]
class ShortLink extends Model
{
    use SoftDeletes;

    public const ENABLED = 'enabled';

    public const PAUSED = 'paused';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'suspended_at' => 'datetime',
            'revision' => 'integer',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** The branded domain the link was created on, or null for the installation's own address. */
    public function domain(): BelongsTo
    {
        return $this->belongsTo(LinkDomain::class, 'link_domain_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function dailyVisits(): HasMany
    {
        return $this->hasMany(DailyVisit::class);
    }

    public function changes(): HasMany
    {
        return $this->hasMany(LinkChange::class);
    }

    public function abuseReports(): HasMany
    {
        return $this->hasMany(AbuseReport::class);
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /** An operator suspended the branded domain the link lives on. */
    public function isDomainSuspended(): bool
    {
        return $this->link_domain_id !== null && $this->domain?->isSuspended() === true;
    }

    public function isPaused(): bool
    {
        return $this->status === self::PAUSED;
    }

    /** Expired at and after the exact expiry instant. */
    public function isExpired(?Carbon $now = null): bool
    {
        return $this->expires_at !== null && ($now ?? now())->greaterThanOrEqualTo($this->expires_at);
    }

    public function isProtected(): bool
    {
        return $this->password_hash !== null;
    }

    /** The label shown in the library. Suspension is reported separately from owner state. */
    public function displayStatus(): string
    {
        return match (true) {
            $this->isPaused() => 'Paused',
            $this->isExpired() => 'Expired',
            default => 'Active',
        };
    }

    /**
     * The printed address. It depends on the alias and the domain chosen at
     * creation only, never on the destination, so editing keeps it.
     */
    public function publicUrl(): string
    {
        return self::publicUrlFor($this->alias, $this->link_domain_id ? $this->domain : null);
    }

    public static function publicUrlFor(string $alias, ?LinkDomain $domain = null): string
    {
        $base = $domain ? $domain->baseUrl() : rtrim((string) config('app.url'), '/');

        return $base.'/r/'.$alias;
    }

    public function destinationHost(): string
    {
        return (string) parse_url($this->destination, PHP_URL_HOST);
    }
}
