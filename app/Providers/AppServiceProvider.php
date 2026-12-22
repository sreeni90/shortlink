<?php

namespace App\Providers;

use App\Http\Middleware\ResolveWorkspace;
use App\Models\LinkDomain;
use App\ShortLinks\Destination;
use App\ShortLinks\Dns\DnsResolver;
use App\ShortLinks\Dns\SystemDnsResolver;
use App\Support\CurrentWorkspace;
use App\Support\Installation;
use App\Support\Settings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CurrentWorkspace::class);
        $this->app->scoped(Settings::class);
        $this->app->bind(DnsResolver::class, SystemDnsResolver::class);

        // Before setup there is no APP_KEY. A temporary private key signs the
        // installer session only; setup writes the real key.
        if (empty(config('app.key')) && ! Installation::flagExists() && ! $this->app->runningInConsole()) {
            config(['app.key' => Installation::temporaryKey()]);
        }
    }

    public function boot(): void
    {
        Password::defaults(fn () => Password::min(12)->max(1024));

        RateLimiter::for('installer', fn (Request $request) => Limit::perMinute(5)->by('installer|'.$request->ip()));
        RateLimiter::for('auth-mail', fn (Request $request) => Limit::perMinute(6)->by('auth-mail|'.($request->user()?->getKey() ?: $request->ip())));
        RateLimiter::for('link-reports', fn (Request $request) => Limit::perMinute(5)->by('link-reports|'.$request->ip()));
        RateLimiter::for('link-imports', fn (Request $request) => Limit::perMinute(6)->by('link-imports|'.($request->user()?->getKey() ?: $request->ip())));
        RateLimiter::for('domain-checks', fn (Request $request) => Limit::perMinute(6)->by('domain-checks|'.($request->user()?->getKey() ?: $request->ip())));
        RateLimiter::for('invitations', fn (Request $request) => Limit::perMinute(10)->by('invitations|'.$request->ip()));

        // Branded hosts that serve links may not be used as link destinations.
        // Before setup the table does not exist yet, and there are no such hosts.
        Destination::$servedHosts = function (): array {
            try {
                return LinkDomain::servedHostnames();
            } catch (QueryException) {
                return [];
            }
        };

        Livewire::addPersistentMiddleware([ResolveWorkspace::class]);
    }
}
