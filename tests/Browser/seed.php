<?php

// Demo data with long labels for the browser pass (tests/Browser/run.mjs).
// Run after `starter:install`: php tests/Browser/seed.php
// Uses the app's own actions, so the same rules apply as in the app.

use App\Actions\ApiKeys\CreateApiKey;
use App\Actions\Domains\AddLinkDomain;
use App\Actions\Links\CreateShortLink;
use App\Actions\Links\ImportShortLinks;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Str;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$owner = User::query()->where('email', 'owner@example.org')->firstOrFail();
$workspace = $owner->workspaces()->firstOrFail();
$create = app(CreateShortLink::class);

$create->handle($owner, $workspace, [
    'alias' => 'northern-gardeners-seed-swap-calendar-26',
    'destination' => 'https://example.org/community/gardening/cooperative/seed-library/calendar/seed-swaps-and-plant-exchanges-for-the-whole-growing-season?region=northern-hemisphere&format=printable',
]);
$create->handle($owner, $workspace, [
    'alias' => 'members-only',
    'destination' => 'https://example.org/members/minutes',
    'password' => 'Browser-Link-Pass-9',
]);
$create->handle($owner, $workspace, [
    'destination' => 'https://example.org/menu.pdf',
]);

// A branded domain. DNS cannot be published from a test runner, so the seed
// marks it verified directly; tests/Feature/Links/BrandedDomainTest covers the check.
$domain = app(AddLinkDomain::class)->handle($owner, $workspace, 'go.northern-hemisphere-community-gardening.example');
$domain->forceFill(['verified_hostname' => $domain->hostname, 'verified_at' => now(), 'last_checked_at' => now()])->save();
app(AddLinkDomain::class)->handle($owner, $workspace, 'links.seed-library-volunteers-and-plant-exchange.example');
$create->handle($owner, $workspace, [
    'alias' => 'autumn-bulbs',
    'destination' => 'https://example.org/community/gardening/autumn-bulb-planting-workshop',
    'domain' => $domain,
]);

app(CreateApiKey::class)->handle($owner, $workspace, 'Newsletter scheduling tool for the seed swap calendar and plant exchange reminders', ['links:read', 'links:write']);

$import = app(ImportShortLinks::class)->handle($owner, $workspace, (string) Str::uuid(), 'spring-planting-campaign-links-for-every-allotment-noticeboard.csv', [
    ['line' => 2, 'destination' => 'https://example.org/spring/allotment-noticeboard-poster', 'alias' => 'spring-noticeboard', 'expires_at' => '', 'domain' => ''],
    ['line' => 3, 'destination' => 'not a web address', 'alias' => 'broken-row', 'expires_at' => '', 'domain' => ''],
    ['line' => 4, 'destination' => 'https://example.org/spring/seed-potatoes', 'alias' => '', 'expires_at' => '2020-01-01 10:00', 'domain' => ''],
]);

file_put_contents(__DIR__.'/../../storage/app/browser-pass.json', json_encode([
    'startPaths' => ['/w/{ws}/links/import/'.$import->id],
    'keyScreens' => [['name' => 'import-result', 'match' => '^/w/[^/]+/links/import/'.$import->id.'$', 'label' => 'Bulk import result']],
], JSON_PRETTY_PRINT));

echo "Seeded 4 links, 2 domains, 1 API key and 1 import.\n";
