<?php

namespace App\Http\Controllers\Links;

use App\Actions\Domains\AddLinkDomain;
use App\Actions\Domains\RemoveLinkDomain;
use App\Actions\Domains\VerifyLinkDomain;
use App\Http\Controllers\Controller;
use App\Models\LinkDomain;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LinkDomainController extends Controller
{
    public function index(CurrentWorkspace $current): View
    {
        $workspace = $current->workspace;
        $this->authorize('manageDomains', $workspace);

        $target = config('shortlink.domains.target') ?: parse_url((string) config('app.url'), PHP_URL_HOST);

        return view('domains.index', [
            'workspace' => $workspace,
            'domains' => $workspace->linkDomains()->withCount('shortLinks')->orderBy('hostname')->get(),
            'target' => $target,
        ]);
    }

    public function store(Request $request, CurrentWorkspace $current, AddLinkDomain $add): RedirectResponse
    {
        $workspace = $current->workspace;
        $this->authorize('manageDomains', $workspace);
        $data = $request->validateWithBag('addDomain', ['hostname' => ['required', 'string', 'max:255']]);

        try {
            $domain = $add->handle($request->user(), $workspace, $data['hostname']);
        } catch (ValidationException $e) {
            throw $e->errorBag('addDomain');
        }

        return redirect()->route('domains.index', $workspace->slug)
            ->with('status', 'Domain '.$domain->hostname.' added. Publish the TXT record shown below, then choose Check DNS.')->setStatusCode(303);
    }

    public function verify(Request $request, CurrentWorkspace $current, VerifyLinkDomain $verify, string $domain): RedirectResponse
    {
        $workspace = $current->workspace;
        $this->authorize('manageDomains', $workspace);
        $record = $this->find($current, $domain);

        try {
            $verify->handle($request->user(), $record);
        } catch (ValidationException $e) {
            throw $e->errorBag('domain'.$record->id);
        }

        return redirect()->route('domains.index', $workspace->slug)
            ->with('status', 'Domain '.$record->hostname.' verified. New links can use it.')->setStatusCode(303);
    }

    public function destroy(Request $request, CurrentWorkspace $current, RemoveLinkDomain $remove, string $domain): RedirectResponse
    {
        $workspace = $current->workspace;
        $this->authorize('manageDomains', $workspace);
        $record = $this->find($current, $domain);

        try {
            $remove->handle($request->user(), $record);
        } catch (ValidationException $e) {
            throw $e->errorBag('domain'.$record->id);
        }

        return redirect()->route('domains.index', $workspace->slug)
            ->with('status', 'Domain '.$record->hostname.' removed.')->setStatusCode(303);
    }

    private function find(CurrentWorkspace $current, string $id): LinkDomain
    {
        abort_unless(ctype_digit($id), 404);

        return $current->workspace->linkDomains()->whereKey((int) $id)->firstOrFail();
    }
}
