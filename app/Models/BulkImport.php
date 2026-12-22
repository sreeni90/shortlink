<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The outcome of one CSV upload, kept so the result file can be downloaded later. */
class BulkImport extends Model
{
    /** Result files are removed after this many days. */
    public const KEEP_DAYS = 30;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'results' => 'array',
            'total_rows' => 'integer',
            'created_count' => 'integer',
            'failed_count' => 'integer',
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
}
