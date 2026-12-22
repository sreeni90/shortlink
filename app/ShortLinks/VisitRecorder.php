<?php

namespace App\ShortLinks;

use App\Models\ShortLink;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Counts successful redirects per UTC day and referring host. Password
 * prompts, denied attempts, HEAD requests and known preview bots are never
 * counted. Only the referrer's host is stored: no path, query or fragment.
 */
class VisitRecorder
{
    private const BOT_PATTERN = '/bot\b|bot\/|crawl|spider|slurp|preview|facebookexternalhit|facebookcatalog|embedly|whatsapp|telegram|discord|skype|vkshare|pinterest|outbrain|bitlybot|headless|curl\/|wget\/|python-requests|go-http-client|okhttp|httpclient|java\//i';

    public function shouldCount(Request $request): bool
    {
        if (! $request->isMethod('GET')) {
            return false;
        }

        $agent = (string) $request->userAgent();

        return $agent !== '' && ! preg_match(self::BOT_PATTERN, $agent);
    }

    public function record(ShortLink $link, Request $request): void
    {
        if (! $this->shouldCount($request)) {
            return;
        }

        $count = DB::getQueryGrammar()->wrap('count');

        DB::table('daily_visits')->upsert(
            [[
                'short_link_id' => $link->getKey(),
                'day_utc' => now('UTC')->toDateString(),
                'referrer_host' => $this->referrerHost($request),
                'count' => 1,
            ]],
            ['short_link_id', 'day_utc', 'referrer_host'],
            ['count' => DB::raw($count.' + 1')],
        );
    }

    /** The referring host, or the empty direct bucket. */
    public function referrerHost(Request $request): string
    {
        $referer = (string) $request->headers->get('referer', '');
        if ($referer === '') {
            return '';
        }

        $host = parse_url($referer, PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return '';
        }

        $host = Destination::normalizeHost($host);
        if ($host === null || strlen($host) > 191) {
            return '';
        }

        // Our own pages (the password prompt) are not a referring site.
        return in_array($host, Destination::ownHosts(), true) ? '' : $host;
    }
}
