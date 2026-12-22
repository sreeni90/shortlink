<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates "Authorization: Bearer slk_…" for the REST API. On every
 * request the key must be unrevoked, its creator must still be a verified
 * manager (or the owner) of the key's workspace, and the key must carry the
 * scope the route asks for. Each key may make shortlink.api.per_minute
 * requests a minute; failed attempts are rate limited per address.
 */
class AuthenticateApiKey
{
    public const FAILURES_PER_MINUTE = 10;

    public function __construct(private CurrentWorkspace $current) {}

    public function handle(Request $request, Closure $next, string $scope): Response
    {
        $failKey = 'api-auth-fail|'.$request->ip();
        if (RateLimiter::tooManyAttempts($failKey, self::FAILURES_PER_MINUTE)) {
            return $this->error('Too many failed attempts. Try again in a minute.', 429, ['Retry-After' => (string) RateLimiter::availableIn($failKey)]);
        }

        $plain = (string) $request->bearerToken();
        $key = $plain !== '' ? ApiKey::findByPlain($plain) : null;

        if (! $key || $key->isRevoked()) {
            RateLimiter::hit($failKey, 60);

            return $this->error($plain === '' ? 'Send an API key as "Authorization: Bearer <key>".' : 'This API key is not valid or was revoked.', 401, ['WWW-Authenticate' => 'Bearer']);
        }

        $workspace = $key->workspace;
        $user = $key->user;
        $membership = $workspace && $user ? $user->activeMembershipFor($workspace) : null;
        $role = $membership ? $workspace->roleOf($user) : null;

        if (! $membership || ! $role?->atLeast(ApiKey::REQUIRED_ROLE) || ! $user->hasVerifiedEmail()) {
            return $this->error('The person who made this key is no longer a manager of its workspace, so the key does not work.', 403);
        }

        if (! $key->allows($scope)) {
            return $this->error('This API key does not have the '.$scope.' permission.', 403);
        }

        // Per key, counted after authentication so one busy key cannot slow another.
        $limitKey = 'api-key|'.$key->getKey();
        $perMinute = max(1, (int) config('shortlink.api.per_minute', 60));
        if (RateLimiter::tooManyAttempts($limitKey, $perMinute)) {
            return $this->error('Too many requests for this key. Try again in a minute.', 429, [
                'Retry-After' => (string) RateLimiter::availableIn($limitKey),
                'X-RateLimit-Limit' => (string) $perMinute,
                'X-RateLimit-Remaining' => '0',
            ]);
        }
        RateLimiter::hit($limitKey, 60);

        $this->current->set($workspace, $membership, $role);
        Auth::setUser($user);
        $request->setUserResolver(fn () => $user);
        $request->attributes->set('api_key', $key);

        if (! $key->last_used_at || $key->last_used_at->lt(now()->subMinute())) {
            $key->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        $response = $next($request);
        $response->headers->set('X-RateLimit-Limit', (string) $perMinute);
        $response->headers->set('X-RateLimit-Remaining', (string) RateLimiter::remaining($limitKey, $perMinute));

        return $response;
    }

    private function error(string $message, int $status, array $headers = []): JsonResponse
    {
        return response()->json(['message' => $message], $status, $headers + ['Cache-Control' => 'no-store, private']);
    }
}
