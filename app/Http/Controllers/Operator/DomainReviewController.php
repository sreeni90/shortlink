<?php

namespace App\Http\Controllers\Operator;

use App\Actions\Domains\ModerateLinkDomain;
use App\Http\Controllers\Controller;
use App\Models\LinkDomain;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Per-domain abuse handling. Operators see every branded domain with the
 * workspace that holds it and can suspend a whole domain with a reason.
 */
class DomainReviewController extends Controller
{
    public function index(Request $request): View
    {
        $search = strtolower(trim((string) $request->query('q')));

        $query = LinkDomain::query()->with('workspace')->withCount('shortLinks')
            ->orderByRaw('suspended_at is null')->orderBy('hostname');
        if ($search !== '') {
            $query->where('hostname', 'like', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_substr($search, 0, 100)).'%');
        }

        return view('operator.domains', [
            'domains' => $query->paginate(25)->withQueryString(),
            'search' => $search,
        ]);
    }

    public function suspend(Request $request, ModerateLinkDomain $moderate, string $domain): RedirectResponse
    {
        $record = $this->find($domain);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $moderate->suspend($request->user(), $record, $data['reason']);

        return back(303, [], route('operator.domains.index'))
            ->with('status', 'Domain '.$record->hostname.' suspended. All of its links stopped.');
    }

    public function restore(Request $request, ModerateLinkDomain $moderate, string $domain): RedirectResponse
    {
        $record = $this->find($domain);
        $moderate->restore($request->user(), $record);

        return back(303, [], route('operator.domains.index'))->with('status', 'Domain '.$record->hostname.' restored.');
    }

    private function find(string $id): LinkDomain
    {
        abort_unless(ctype_digit($id), 404);

        return LinkDomain::query()->findOrFail((int) $id);
    }
}
