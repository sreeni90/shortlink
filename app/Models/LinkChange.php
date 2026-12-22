<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LinkChange extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'at' => 'datetime',
            'revision' => 'integer',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public static function record(ShortLink $link, ?User $actor, string $action): self
    {
        return self::query()->create([
            'short_link_id' => $link->getKey(),
            'actor_id' => $actor?->getKey(),
            'action' => $action,
            'revision' => $link->revision,
            'destination_host' => $link->destinationHost() ?: null,
            'at' => now(),
        ]);
    }
}
