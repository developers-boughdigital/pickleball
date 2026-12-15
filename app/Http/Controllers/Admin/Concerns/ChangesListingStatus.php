<?php

namespace App\Http\Controllers\Admin\Concerns;

use App\Models\ActivityLog;
use App\Models\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Publish, hide or draft the ticked listings, or every one matching the filters. Only checked
 * listings can be published; the rest are skipped and counted, unless a Platform admin forces
 * it, which marks them checked by that admin.
 */
trait ChangesListingStatus
{
    /** @param Builder $matching the list's query with its current filters */
    protected function changeStatus(Request $request, Builder $matching, string $noun): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['published', 'hidden', 'draft'])],
            'ids' => ['required_without:all', 'array', 'max:1000'],
            'ids.*' => ['string'],
            'all' => ['nullable', 'boolean'],
            'force' => ['nullable', 'boolean'],
        ], ['ids.required_without' => "Tick at least one {$noun} first."]);

        $listings = $request->boolean('all') ? $matching : $matching->getModel()->newQuery()->whereKey($data['ids']);
        $status = $data['status'];
        $force = $request->boolean('force') && static::canForce($request);

        $changed = 0;
        $notChecked = 0;
        $listings->clone()->where('status', '!=', $status)->eachById(function (Model $listing) use ($status, $force, $request, &$changed, &$notChecked) {
            if ($status === 'published' && $listing->record_status !== 'checked') {
                if (! $force) {
                    $notChecked++;

                    return;
                }
                static::markChecked($listing, $request);
            }
            $listing->update(['status' => $status]);
            $changed++;
        });

        $verb = ['published' => 'Published', 'hidden' => 'Hid', 'draft' => 'Moved back to draft'][$status];
        $message = $changed ? "{$verb} ".static::countOf($changed, $noun).'.' : 'Nothing changed.';
        if ($notChecked) {
            $message .= ' Skipped '.static::countOf($notChecked, $noun).' that '.($notChecked === 1 ? 'isn’t' : 'aren’t').' checked yet. Only checked listings can go live.';
        }

        if ($changed) {
            ActivityLog::record("{$noun}.status_changed", "{$verb} ".static::countOf($changed, $noun).($force ? ' (forced, marked checked)' : ''));
        }

        return back()->with('status', $message);
    }

    /** Only a Platform admin may publish what nobody has checked. */
    protected static function canForce(Request $request): bool
    {
        return (bool) $request->user()?->hasRole(Role::SUPER_ADMIN);
    }

    /** Forced live: the record says who vouched for it, and when. */
    protected static function markChecked(Model $listing, Request $request): void
    {
        $listing->forceFill(['record_status' => 'checked', 'checked_at' => today(), 'checked_by' => $request->user()->name]);
    }

    protected static function countOf(int $count, string $noun): string
    {
        return number_format($count).' '.Str::plural($noun, $count);
    }
}
