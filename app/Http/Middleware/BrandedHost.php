<?php

namespace App\Http\Middleware;

use App\Models\LinkDomain;
use App\ShortLinks\Destination;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A verified branded domain serves its links, their password prompts and the
 * abuse report form, and nothing else: no sign-in page, dashboard or API on a
 * customer's domain. The domain is shared with the controllers through the
 * request, so a link is only found on the domain it was made for.
 */
class BrandedHost
{
    public const ALLOWED_ROUTES = ['links.redirect', 'links.unlock', 'reports.create', 'reports.store', 'reports.store.alias', 'reports.thanks'];

    public function handle(Request $request, Closure $next): Response
    {
        $host = strtolower($request->getHost());
        $appHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));

        if ($host === '' || $host === $appHost || Destination::normalizeHost($host) === null) {
            return $next($request);
        }

        $domain = rescue(fn () => LinkDomain::forHost($host), null, false);
        if (! $domain) {
            // A host someone has claimed but not (or no longer) verified serves nothing.
            $claimed = rescue(fn () => LinkDomain::query()->where('hostname', $host)->exists(), false, false);
            abort_if($claimed, 404);

            return $next($request);
        }

        abort_unless($request->routeIs(...self::ALLOWED_ROUTES), 404);
        $request->attributes->set('link_domain', $domain);

        return $next($request);
    }
}
