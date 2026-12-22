<?php

namespace App\Actions\ApiKeys;

use App\Models\ApiKey;
use App\Models\User;
use App\Models\Workspace;
use App\Support\ActivityLogger;
use Illuminate\Validation\ValidationException;

/**
 * Makes a workspace API key. The plain key is returned once, to be shown to
 * the person who made it; only its SHA-256 is stored.
 */
class CreateApiKey
{
    /**
     * @param  list<string>  $scopes
     * @return array{0: ApiKey, 1: string}
     */
    public function handle(User $actor, Workspace $workspace, string $name, array $scopes): array
    {
        $scopes = array_values(array_intersect(array_keys(ApiKey::SCOPES), $scopes));
        if ($scopes === []) {
            throw ValidationException::withMessages(['scopes' => 'Choose at least one permission.']);
        }

        if ($workspace->apiKeys()->whereNull('revoked_at')->count() >= ApiKey::MAX_ACTIVE_PER_WORKSPACE) {
            throw ValidationException::withMessages(['name' => 'A workspace can have up to '.ApiKey::MAX_ACTIVE_PER_WORKSPACE.' active keys. Revoke one first.']);
        }

        $plain = ApiKey::generate();

        $key = $workspace->apiKeys()->create([
            'user_id' => $actor->getKey(),
            'name' => $name,
            'prefix' => ApiKey::prefixOf($plain),
            'token_hash' => ApiKey::hash($plain),
            'scopes' => $scopes,
        ]);

        ActivityLogger::record($workspace, $actor, 'api_key.created', $key, ['name' => $name]);

        return [$key, $plain];
    }
}
