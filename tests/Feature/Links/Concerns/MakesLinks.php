<?php

namespace Tests\Feature\Links\Concerns;

use App\Actions\Links\CreateShortLink;
use App\Models\ShortLink;
use App\Models\User;
use App\Models\Workspace;

trait MakesLinks
{
    protected function makeLink(Workspace $workspace, ?User $actor = null, array $data = []): ShortLink
    {
        return app(CreateShortLink::class)->handle($actor ?? $workspace->owner, $workspace, array_merge([
            'destination' => 'https://example.com/menu.pdf',
            'alias' => null,
        ], $data));
    }

    /** A browser-like request to the public address. */
    protected function visit(string $alias, array $headers = [])
    {
        $this->flushHeaders();

        return $this->withHeaders(array_merge(['User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) Firefox/140.0'], $headers))
            ->get('/r/'.$alias);
    }
}
