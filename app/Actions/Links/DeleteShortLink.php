<?php

namespace App\Actions\Links;

use App\Models\LinkChange;
use App\Models\ShortLink;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Support\Facades\DB;

/** Soft deletes the link. Its alias stays reserved and its address returns 404. */
class DeleteShortLink
{
    public function handle(User $actor, ShortLink $link): void
    {
        DB::transaction(function () use ($actor, $link) {
            LinkChange::record($link, $actor, 'deleted');
            $link->delete();
            ActivityLogger::record($link->workspace, $actor, 'link.deleted', $link, ['name' => $link->alias]);
        });
    }
}
