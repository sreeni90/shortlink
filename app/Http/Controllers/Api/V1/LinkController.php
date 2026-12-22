<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Links\CreateShortLink;
use App\Actions\Links\DeleteShortLink;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Links\ShortLinkController;
use App\Models\ShortLink;
use App\ShortLinks\Alias;
use App\ShortLinks\Destination;
use App\ShortLinks\LinkPresenter;
use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * GET /api/v1/links, GET /api/v1/links/{id}, POST /api/v1/links and
 * DELETE /api/v1/links/{id}. The key's workspace is the only one reachable.
 */
class LinkController extends Controller
{
    public function index(Request $request, CurrentWorkspace $current): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', Rule::in(array_keys(ShortLinkController::FILTERS))],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = $current->workspace->shortLinks()->with('domain')->withSum('dailyVisits as redirects', 'count')->latest('id');
        ShortLinkController::applyFilter($query, (string) ($request->query('status') ?: 'all'));

        $page = $query->paginate((int) config('shortlink.api.per_page', 50))->withQueryString();

        return $this->json([
            'data' => $page->getCollection()->map(fn (ShortLink $link) => LinkPresenter::toArray($link))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
            'links' => ['next' => $page->nextPageUrl(), 'prev' => $page->previousPageUrl()],
        ]);
    }

    public function show(CurrentWorkspace $current, string $link): JsonResponse
    {
        return $this->json(['data' => LinkPresenter::toArray($this->find($current, $link))]);
    }

    public function store(Request $request, CurrentWorkspace $current, CreateShortLink $create): JsonResponse
    {
        $workspace = $current->workspace;

        $idempotency = $request->header('Idempotency-Key');
        if ($idempotency !== null && ! Str::isUuid($idempotency)) {
            throw ValidationException::withMessages(['idempotency_key' => 'The Idempotency-Key header must be a UUID.']);
        }

        $data = $request->validate([
            'destination' => ['required', 'string', 'max:'.Destination::MAX_LENGTH, function (string $attribute, mixed $value, Closure $fail) {
                if ($problem = Destination::problem(trim((string) $value))) {
                    $fail($problem);
                }
            }],
            'alias' => ['nullable', 'string', 'max:40', function (string $attribute, mixed $value, Closure $fail) {
                if (! Alias::isValid(Alias::normalize((string) $value))) {
                    $fail('Use 4–40 lowercase letters, digits and dashes. Start and end with a letter or digit.');
                }
            }],
            'password' => ['nullable', 'string', 'min:4', 'max:200'],
            'expires_at' => ['nullable', 'date'],
            'domain' => ['nullable', 'string', 'max:191'],
        ]);

        $expiresAt = filled($data['expires_at'] ?? null) ? Carbon::parse($data['expires_at'])->seconds(0)->utc() : null;
        if ($expiresAt && $expiresAt->lessThanOrEqualTo(now())) {
            throw ValidationException::withMessages(['expires_at' => 'Choose an expiry in the future.']);
        }

        $domain = null;
        if (filled($data['domain'] ?? null)) {
            $domain = $workspace->linkDomains()->where('verified_hostname', strtolower(trim($data['domain'])))->whereNull('suspended_at')->first();
            if (! $domain) {
                throw ValidationException::withMessages(['domain' => 'Use a verified domain of this workspace, or leave domain out.']);
            }
        }

        $link = $create->handle($request->user(), $workspace, [
            'destination' => trim($data['destination']),
            'alias' => Alias::normalize($data['alias'] ?? null),
            'password' => $data['password'] ?? null,
            'expires_at' => $expiresAt,
            'creation_key' => $idempotency ? strtolower($idempotency) : null,
            'domain' => $domain,
        ]);

        $link->load('domain');

        return $this->json(['data' => LinkPresenter::toArray($link)], $link->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, CurrentWorkspace $current, DeleteShortLink $delete, string $link): Response
    {
        $record = $this->find($current, $link);
        abort_unless($request->user()->can('delete', $record), 403);

        $delete->handle($request->user(), $record);

        return response()->noContent()->header('Cache-Control', 'no-store, private');
    }

    private function find(CurrentWorkspace $current, string $id): ShortLink
    {
        abort_unless(ctype_digit($id), 404);

        return $current->workspace->shortLinks()->with('domain')->withSum('dailyVisits as redirects', 'count')
            ->whereKey((int) $id)->firstOrFail();
    }

    private function json(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status, ['Cache-Control' => 'no-store, private'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
