<?php

namespace App\Http\Controllers;

use App\Models\ListingReport;
use App\Models\Venue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** "Tell us about a court", "tell us about a coach" and "report incorrect details" from the public site. */
class ListingReportController extends Controller
{
    /**
     * The page of its own: pick what's wrong, then the venue or where the court is. A link from a
     * venue can name it (?venue={slug}) and one from Find play can say a court is missing (?kind=new_court).
     */
    public function create(Request $request): View
    {
        $venues = Venue::query()->visible()->orderBy('name')->get(['name', 'slug', 'suburb', 'state'])
            ->mapWithKeys(fn (Venue $venue) => [collect([$venue->name, trim($venue->suburb.' '.$venue->state)])->filter()->implode(', ') => $venue->slug]);
        $picked = $venues->search((string) $request->query('venue'));

        return view('report.create', [
            'venues' => $venues,
            'kind' => array_key_exists((string) $request->query('kind'), ListingReport::KINDS) ? $request->query('kind') : ($picked ? 'incorrect_details' : null),
            'picked' => $picked ?: null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // Bots fill every field; people never see this one.
        if (filled($request->input('website'))) {
            return back()->with('report_sent', true);
        }

        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(ListingReport::KINDS))],
            'venue' => ['nullable', 'string', 'exists:venues,slug'],
            // Typed on the report page when the venue isn't in its list.
            'venue_name' => ['nullable', 'string', 'max:150'],
            'state' => ['nullable', Rule::in(Venue::STATES)],
            'area' => ['nullable', 'string', 'max:150'],
            'name' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'details' => ['required', 'string', 'min:5', 'max:2000'],
        ], [
            'details.required' => 'Tell us where the court is, who the coach is, or what needs fixing.',
            'details.min' => 'Tell us a little more, so we can find it.',
        ]);

        $venue = isset($data['venue']) ? Venue::firstWhere('slug', $data['venue']) : null;

        ListingReport::create([
            'kind' => $data['kind'],
            'reportable_type' => $venue ? $venue->getMorphClass() : null,
            'reportable_id' => $venue?->getKey(),
            'state' => $data['state'] ?? $venue?->state,
            'area' => $data['area'] ?? ($venue ? null : ($data['venue_name'] ?? null)),
            'name' => $data['name'] ?? null,
            'email' => $data['email'] ?? null,
            'details' => $data['details'],
            'ip_hash' => hash('sha256', $request->ip().config('app.key')),
        ]);

        return back()->with('report_sent', true)->withFragment('tell-us');
    }
}
