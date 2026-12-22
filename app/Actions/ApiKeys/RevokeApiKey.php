<?php

namespace App\Actions\ApiKeys;

use App\Models\ApiKey;
use App\Models\User;
use App\Support\ActivityLogger;

/** Revokes a key. The next request made with it is refused. */
class RevokeApiKey
{
    public function handle(User $actor, ApiKey $key): void
    {
        if ($key->isRevoked()) {
            return;
        }

        $key->forceFill(['revoked_at' => now(), 'revoked_by' => $actor->getKey()])->save();
        ActivityLogger::record($key->workspace, $actor, 'api_key.revoked', $key, ['name' => $key->name]);
    }
}
