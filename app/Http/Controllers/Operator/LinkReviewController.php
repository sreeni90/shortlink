<?php

namespace App\Http\Controllers\Operator;

use App\Actions\Links\ModerateShortLink;
use App\Http\Controllers\Controller;
use App\Models\AbuseReport;
use App\Models\ShortLink;
use App\ShortLinks\Alias;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Abuse review for installation operators. Operators see the reported link,
 * its destination and the report; they get no other workspace access.
 */
class LinkReviewController extends Controller
{
    public function index(Request $request): View
    {
        $alias = Alias::normalize((string) $request->query('alias'));
        $found = $alias !== '' && Alias::isValid($alias)
            ? ShortLink::withTrashed()->with('workspace')->where('alias', $alias)->first()
            : null;

        return view('operator.links', [
            'reports' => AbuseReport::query()->whereNull('resolved_at')->with('shortLink.workspace')->orderBy('id')->paginate(25),
            'suspended' => ShortLink::withTrashed()->whereNotNull('suspended_at')->with('workspace')->latest('suspended_at')->limit(50)->get(),
            'alias' => $alias,
            'found' => $found,
            'searched' => $alias !== '',
        ]);
    }

    public function suspend(Request $request, ModerateShortLink $moderate, string $link): RedirectResponse
    {
        $record = $this->find($link);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);

        $moderate->suspend($request->user(), $record, $data['reason']);

        return back(303, [], route('operator.links.index'))->with('status', 'Link /r/'.$record->alias.' suspended. Redirects stopped.');
    }

    public function restore(Request $request, ModerateShortLink $moderate, string $link): RedirectResponse
    {
        $record = $this->find($link);
        $moderate->restore($request->user(), $record);

        return back(303, [], route('operator.links.index'))->with('status', 'Link /r/'.$record->alias.' restored.');
    }

    public function dismiss(Request $request, ModerateShortLink $moderate, string $report): RedirectResponse
    {
        abort_unless(ctype_digit($report), 404);
        $moderate->dismiss($request->user(), AbuseReport::query()->findOrFail((int) $report));

        return back(303, [], route('operator.links.index'))->with('status', 'Report dismissed.');
    }

    private function find(string $id): ShortLink
    {
        abort_unless(ctype_digit($id), 404);

        return ShortLink::withTrashed()->findOrFail((int) $id);
    }
}
