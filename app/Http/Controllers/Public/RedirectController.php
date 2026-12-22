<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\LinkDomain;
use App\Models\ShortLink;
use App\ShortLinks\Alias;
use App\ShortLinks\Destination;
use App\ShortLinks\UnlockGrants;
use App\ShortLinks\VisitRecorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public side of a link. Status, suspension, expiry, password and the
 * revision of any unlock grant are evaluated on every request, and every
 * response is private and no-store, so a paused link stops at once.
 */
class RedirectController extends Controller
{
    /** Wrong passwords allowed per minute from one address, and in total for one link. */
    public const ATTEMPTS_PER_ADDRESS = 5;

    public const ATTEMPTS_PER_LINK = 30;

    public function show(Request $request, UnlockGrants $grants, VisitRecorder $visits, string $alias): Response
    {
        $link = $this->find($request, $alias);

        if ($stop = $this->refusal($link)) {
            return $stop;
        }

        if ($link->isProtected() && ! $grants->allows($link)) {
            return response()->view('redirect.prompt', ['link' => $link], 200);
        }

        $visits->record($link, $request);

        return $this->redirectTo($link);
    }

    public function unlock(Request $request, UnlockGrants $grants, string $alias): Response
    {
        $link = $this->find($request, $alias);

        if ($stop = $this->refusal($link)) {
            return $stop;
        }

        if (! $link->isProtected()) {
            return redirect()->route('links.redirect', $link->alias, 303);
        }

        $keys = ['link-unlock|'.$link->getKey().'|'.$request->ip() => self::ATTEMPTS_PER_ADDRESS, 'link-unlock|'.$link->getKey() => self::ATTEMPTS_PER_LINK];
        foreach ($keys as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return response()->view('redirect.throttled', ['seconds' => RateLimiter::availableIn($key)], 429)
                    ->header('Retry-After', (string) RateLimiter::availableIn($key));
            }
        }

        $request->validate(['password' => ['required', 'string', 'max:200']]);

        if (! Hash::check((string) $request->input('password'), $link->password_hash)) {
            foreach (array_keys($keys) as $key) {
                RateLimiter::hit($key, 60);
            }

            throw ValidationException::withMessages(['password' => 'That password is not correct.'])
                ->redirectTo(route('links.redirect', $link->alias));
        }

        $request->session()->regenerate();
        $grants->grant($link);

        return redirect()->route('links.redirect', $link->alias, 303);
    }

    private function find(Request $request, string $alias): ShortLink
    {
        $alias = Alias::normalize($alias);
        abort_unless(Alias::isValid($alias), 404);

        // Deleted links are excluded, so their reserved aliases return 404.
        $query = ShortLink::query()->with('domain')->where('alias', $alias);

        // On a branded domain only that domain's links exist.
        $domain = $request->attributes->get('link_domain');
        if ($domain instanceof LinkDomain) {
            $query->where('link_domain_id', $domain->getKey());
        }

        return $query->firstOr(fn () => abort(404));
    }

    /** Suspension (of the link or its domain) first, then owner status, then expiry. */
    private function refusal(ShortLink $link): ?Response
    {
        if ($link->isSuspended() || $link->isDomainSuspended()) {
            return response()->view('redirect.suspended', ['link' => $link], 410);
        }

        if ($link->isPaused()) {
            abort(404);
        }

        if ($link->isExpired()) {
            return response()->view('redirect.expired', ['link' => $link], 410);
        }

        // Checked again in case rules tightened after the link was saved.
        if (Destination::problem($link->destination) !== null) {
            return response()->view('redirect.suspended', ['link' => $link], 410);
        }

        return null;
    }

    private function redirectTo(ShortLink $link): RedirectResponse
    {
        // 302, never 301: browsers and proxies must ask again on the next scan.
        return redirect()->away($link->destination, 302);
    }
}
