<?php

namespace App\Http\Controllers\Links;

use App\Actions\ApiKeys\CreateApiKey;
use App\Actions\ApiKeys\RevokeApiKey;
use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ApiKeyController extends Controller
{
    public function index(CurrentWorkspace $current): View
    {
        $this->authorize('manageApiKeys', $current->workspace);

        return $this->page($current);
    }

    /** The new key is shown in this response only, never stored, flashed or logged. */
    public function store(Request $request, CurrentWorkspace $current, CreateApiKey $create): Response
    {
        $workspace = $current->workspace;
        $this->authorize('manageApiKeys', $workspace);

        $data = $request->validateWithBag('createKey', [
            'name' => ['required', 'string', 'max:100'],
            'scopes' => ['required', 'array'],
            'scopes.*' => ['string', Rule::in(array_keys(ApiKey::SCOPES))],
        ], ['scopes.required' => 'Choose at least one permission.']);

        [$key, $plain] = $create->handle($request->user(), $workspace, trim($data['name']), $data['scopes']);

        return response($this->page($current, ['created' => $key, 'plain' => $plain]))
            ->header('Cache-Control', 'no-store, private');
    }

    public function destroy(Request $request, CurrentWorkspace $current, RevokeApiKey $revoke, string $key): RedirectResponse
    {
        $workspace = $current->workspace;
        $this->authorize('manageApiKeys', $workspace);
        abort_unless(ctype_digit($key), 404);

        $record = $workspace->apiKeys()->whereKey((int) $key)->firstOrFail();
        $revoke->handle($request->user(), $record);

        return redirect()->route('api-keys.index', $workspace->slug)
            ->with('status', 'Key “'.$record->name.'” revoked. Requests made with it are refused from now on.')->setStatusCode(303);
    }

    private function page(CurrentWorkspace $current, array $extra = []): View
    {
        $workspace = $current->workspace;

        return view('api-keys.index', $extra + [
            'workspace' => $workspace,
            'keys' => $workspace->apiKeys()->with('user')->orderByRaw('revoked_at is null desc')->latest('id')->get(),
            'scopes' => ApiKey::SCOPES,
            'apiBase' => rtrim((string) config('app.url'), '/').'/api/v1',
            'created' => null,
            'plain' => null,
        ]);
    }
}
