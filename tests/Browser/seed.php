<?php

// Demo data with long labels for the browser pass (tests/Browser/run.mjs).
// Run after `starter:install`: php tests/Browser/seed.php
// Uses the app's own actions, so the same rules apply as in the app.

use App\Actions\Links\CreateShortLink;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;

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

echo "Seeded 3 links.\n";
