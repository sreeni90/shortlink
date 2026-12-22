<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A workspace API key. Only the SHA-256 of the key is stored; the key itself
 * is shown once when it is made. A key acts with its creator's rights, and
 * stops working when the creator is no longer a manager of the workspace.
 */
#[Hidden(['token_hash'])]
class ApiKey extends Model
{
    public const MARKER = 'slk_';

    public const SCOPES = [
        'links:read' => 'Read links and their redirect counts',
        'links:write' => 'Create and delete links',
    ];

    /** The role a key's creator must still hold for the key to work. */
    public const REQUIRED_ROLE = Role::Manager;

    public const MAX_ACTIVE_PER_WORKSPACE = 20;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function allows(string $scope): bool
    {
        return in_array($scope, (array) $this->scopes, true);
    }

    /** A new random key: slk_ followed by 40 letters and digits. */
    public static function generate(): string
    {
        return self::MARKER.Str::random(40);
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }

    public static function prefixOf(string $plain): string
    {
        return substr($plain, strlen(self::MARKER), 8);
    }

    /** Looks a presented key up by its hash. Malformed keys never reach the database. */
    public static function findByPlain(string $plain): ?self
    {
        if (! preg_match('/^'.self::MARKER.'[A-Za-z0-9]{40}$/', $plain)) {
            return null;
        }

        return self::query()->where('token_hash', self::hash($plain))->first();
    }

    public function scopeLabels(): array
    {
        return array_values(array_intersect_key(self::SCOPES, array_flip((array) $this->scopes)));
    }
}
