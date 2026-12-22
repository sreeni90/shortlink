<?php

namespace App\Http\Controllers\Links;

use App\Actions\Links\CreateShortLink;
use App\Actions\Links\DeleteShortLink;
use App\Actions\Links\SetShortLinkStatus;
use App\Actions\Links\UpdateShortLink;
use App\Http\Controllers\Controller;
use App\Http\Requests\ShortLinkRequest;
use App\Models\ShortLink;
use App\ShortLinks\Alias;
use App\ShortLinks\QrCode;
use App\Support\ActivityLogger;
use App\Support\Csv;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ShortLinkController extends Controller
{
    public const FILTERS = ['all' => 'All', 'active' => 'Active', 'paused' => 'Paused', 'expired' => 'Expired', 'suspended' => 'Suspended'];

    public function index(Request $request, CurrentWorkspace $current): View
    {
        $workspace = $current->workspace;
        $this->authorize('view', $workspace);

        $filter = array_key_exists((string) $request->query('status'), self::FILTERS) ? (string) $request->query('status') : 'all';
        $search = Str::limit(trim((string) $request->query('q')), 100, '');

        $query = $workspace->shortLinks()->with('domain')->withSum('dailyVisits as redirects', 'count')->latest('id');
        self::applyFilter($query, $filter);

        if ($search !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
            $query->where(fn ($q) => $q->where('alias', 'like', $like)->orWhere('destination', 'like', $like));
        }

        return view('links.index', [
            'workspace' => $workspace,
            'links' => $query->paginate(25)->withQueryString(),
            'filter' => $filter,
            'search' => $search,
            'filters' => self::FILTERS,
        ]);
    }

    /** The library's status filter, shared with the API. */
    public static function applyFilter(Builder|HasMany $query, string $filter): void
    {
        match ($filter) {
            'active' => $query->where('status', ShortLink::ENABLED)->whereNull('suspended_at')
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->where(fn ($q) => $q->whereNull('link_domain_id')->orWhereHas('domain', fn ($d) => $d->whereNull('suspended_at'))),
            'paused' => $query->where('status', ShortLink::PAUSED),
            'expired' => $query->whereNotNull('expires_at')->where('expires_at', '<=', now()),
            'suspended' => $query->where(fn ($q) => $q->whereNotNull('suspended_at')->orWhereHas('domain', fn ($d) => $d->whereNotNull('suspended_at'))),
            default => null,
        };
    }

    public function create(CurrentWorkspace $current): View
    {
        $this->authorize('view', $current->workspace);

        return view('links.create', [
            'workspace' => $current->workspace,
            'suggestedAlias' => Alias::random(),
            'creationKey' => (string) Str::uuid(),
            'base' => ShortLink::publicUrlFor(''),
            'domains' => $current->workspace->linkDomains()->whereNotNull('verified_hostname')->whereNull('suspended_at')->orderBy('hostname')->get(),
        ]);
    }

    public function store(ShortLinkRequest $request, CurrentWorkspace $current, CreateShortLink $create): RedirectResponse
    {
        $workspace = $current->workspace;
        $this->authorize('view', $workspace);

        $expiresAt = $request->expiresAt();
        if ($expiresAt && $expiresAt->lessThanOrEqualTo(now())) {
            throw ValidationException::withMessages(['expires_at' => 'Choose an expiry in the future.']);
        }

        $link = $create->handle($request->user(), $workspace, [
            'destination' => $request->validated('destination'),
            'alias' => $request->validated('alias'),
            'password' => $request->validated('password'),
            'expires_at' => $expiresAt,
            'creation_key' => $request->validated('creation_key'),
            'domain' => $request->validated('domain') ? $workspace->linkDomains()->whereKey((int) $request->validated('domain'))->first() ?? throw ValidationException::withMessages(['domain' => 'Choose a verified domain of this workspace.']) : null,
        ]);

        return redirect()->route('links.show', [$workspace->slug, $link->id])
            ->with('status', 'Link created: '.$link->publicUrl())->setStatusCode(303);
    }

    public function show(CurrentWorkspace $current, string $link): View
    {
        $record = $this->find($current, $link);
        $this->authorize('view', $record);

        $since = now('UTC')->subDays(29)->toDateString();
        $daily = $record->dailyVisits()->where('day_utc', '>=', $since)
            ->selectRaw('day_utc, SUM(count) as total')->groupBy('day_utc')->orderByDesc('day_utc')->get();
        $referrers = $record->dailyVisits()
            ->selectRaw('referrer_host, SUM(count) as total')->groupBy('referrer_host')->orderByDesc('total')->limit(20)->get();

        return view('links.show', [
            'workspace' => $current->workspace,
            'link' => $record,
            'total' => (int) $record->dailyVisits()->sum('count'),
            'daily' => $daily,
            'referrers' => $referrers,
            'changes' => $record->changes()->with('actor')->latest('id')->limit(20)->get(),
        ]);
    }

    public function edit(CurrentWorkspace $current, string $link): View
    {
        $record = $this->find($current, $link);
        $this->authorize('update', $record);

        return view('links.edit', [
            'workspace' => $current->workspace,
            'link' => $record,
            'expiresLocal' => $record->expires_at?->copy()->setTimezone($current->workspace->timezone ?: 'UTC')->format(ShortLinkRequest::EXPIRY_FORMAT),
        ]);
    }

    public function update(ShortLinkRequest $request, CurrentWorkspace $current, UpdateShortLink $update, string $link): RedirectResponse
    {
        $record = $this->find($current, $link);
        $this->authorize('update', $record);

        $expiresAt = $request->expiresAt();
        $changed = $expiresAt?->getTimestamp() !== $record->expires_at?->getTimestamp();
        if ($expiresAt && $changed && $expiresAt->lessThanOrEqualTo(now())) {
            throw ValidationException::withMessages(['expires_at' => 'Choose an expiry in the future to renew the link.']);
        }

        $update->handle($request->user(), $record, [
            'destination' => $request->validated('destination'),
            'password_action' => $request->validated('password_action'),
            'password' => $request->validated('password'),
            'expires_at' => $expiresAt,
        ]);

        return redirect()->route('links.show', [$current->workspace->slug, $record->id])
            ->with('status', 'Link saved. The printed address and QR code are unchanged.')->setStatusCode(303);
    }

    public function status(Request $request, CurrentWorkspace $current, SetShortLinkStatus $set, string $link): RedirectResponse
    {
        $record = $this->find($current, $link);
        $this->authorize('update', $record);
        $data = $request->validate(['status' => ['required', Rule::in([ShortLink::ENABLED, ShortLink::PAUSED])]]);

        $set->handle($request->user(), $record, $data['status']);

        return back(303, [], route('links.index', $current->workspace->slug))
            ->with('status', $data['status'] === ShortLink::PAUSED ? 'Link paused. Its address now returns “not found”.' : 'Link resumed.');
    }

    public function destroy(Request $request, CurrentWorkspace $current, DeleteShortLink $delete, string $link): RedirectResponse
    {
        $record = $this->find($current, $link);
        $this->authorize('delete', $record);

        $delete->handle($request->user(), $record);

        return redirect()->route('links.index', $current->workspace->slug)
            ->with('status', 'Link deleted. Its alias stays reserved.')->setStatusCode(303);
    }

    public function qr(Request $request, CurrentWorkspace $current, string $link): Response
    {
        $record = $this->find($current, $link);
        $this->authorize('view', $record);

        $format = $request->query('format') === 'png' && QrCode::canRenderPng() ? 'png' : 'svg';
        $body = $format === 'png' ? QrCode::png($record->publicUrl()) : QrCode::svg($record->publicUrl());
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response($body, 200, [
            'Content-Type' => $format === 'png' ? 'image/png' : 'image/svg+xml',
            'Content-Disposition' => $disposition.'; filename="'.$record->alias.'-qr.'.$format.'"',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function export(Request $request, CurrentWorkspace $current, string $link): StreamedResponse
    {
        $record = $this->find($current, $link);
        $this->authorize('export', $record);

        ActivityLogger::record($current->workspace, $request->user(), 'link.exported', $record, ['name' => $record->alias]);

        $rows = $record->dailyVisits()->orderBy('day_utc')->orderBy('referrer_host')->cursor()
            ->map(fn ($row) => [$record->alias, $row->day_utc->toDateString(), $row->referrer_host === '' ? '(direct)' : $row->referrer_host, $row->count]);

        $filename = $record->alias.'-redirects-'.now('UTC')->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($rows) {
            fpassthru(Csv::toStream(['alias', 'day_utc', 'referrer_host', 'successful_redirects'], $rows));
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }

    /** Links are loaded through the workspace, never by id alone. */
    private function find(CurrentWorkspace $current, string $id): ShortLink
    {
        abort_unless(ctype_digit($id), 404);

        return $current->workspace->shortLinks()->whereKey((int) $id)->firstOrFail();
    }
}
