<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\AbuseReport;
use App\Models\ShortLink;
use App\ShortLinks\Alias;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Anyone can report a link without following it. Reports are only visible to
 * operators. A repeated submission of the same form stores one report.
 */
class AbuseReportController extends Controller
{
    public function create(Request $request): View
    {
        return view('reports.create', [
            'alias' => Alias::normalize(Str::limit((string) $request->query('alias'), 60, '')),
            'submissionKey' => (string) Str::uuid(),
            'categories' => AbuseReport::CATEGORIES,
        ]);
    }

    public function store(Request $request, ?string $alias = null): RedirectResponse
    {
        if ($alias !== null) {
            $request->merge(['alias' => $alias]);
        }
        $request->merge(['alias' => Alias::normalize($request->input('alias'))]);

        $data = $request->validate([
            'alias' => ['required', 'string', 'max:40'],
            'category' => ['required', Rule::in(array_keys(AbuseReport::CATEGORIES))],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'submission_key' => ['nullable', 'uuid'],
        ]);

        $link = Alias::isValid($data['alias']) ? ShortLink::query()->where('alias', $data['alias'])->first() : null;
        if (! $link) {
            throw ValidationException::withMessages(['alias' => 'No link with that alias was found. Check the part after /r/.'])
                ->redirectTo(route('reports.create'));
        }

        $key = $data['submission_key'] ?? null;
        if (! $key || ! AbuseReport::query()->where('submission_key', $key)->exists()) {
            try {
                AbuseReport::query()->create([
                    'short_link_id' => $link->getKey(),
                    'category' => $data['category'],
                    'description' => $data['description'],
                    'submission_key' => $key,
                ]);
            } catch (UniqueConstraintViolationException) {
                // The same form arrived twice at once; one report is kept.
            }
        }

        return redirect()->route('reports.thanks')->setStatusCode(303);
    }

    public function thanks(): View
    {
        return view('reports.thanks');
    }
}
