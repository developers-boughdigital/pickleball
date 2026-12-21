<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\FindsListing;
use App\Models\ActivityLog;
use App\Models\Club;
use App\Models\Coach;
use App\Models\Venue;
use App\Support\Media\ListingPhotos;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * The square picture of a venue, club or coach, cropped in the browser (resources/js/photo-picker.js).
 * Staff change it from the admin; people who run a club or venue change theirs from its Manage page.
 * Coaches change their own from the coach dashboard (CoachDashboardController), which saves it the same way.
 */
class ListingPhotoController extends Controller
{
    use FindsListing;

    /** Staff with edit rights for that kind: venues.update, clubs.update or coaches.update. */
    public function adminUpdate(Request $request, string $kind, string $slug): JsonResponse|RedirectResponse
    {
        return static::save($request, $this->forStaff($request, $kind, $slug), $kind);
    }

    public function adminDestroy(Request $request, string $kind, string $slug): JsonResponse|RedirectResponse
    {
        return static::forget($request, $this->forStaff($request, $kind, $slug), $kind);
    }

    /** Whoever runs the club or venue (an approved claim with edit rights). */
    public function ownerUpdate(Request $request, string $kind, string $slug): JsonResponse|RedirectResponse
    {
        return static::save($request, $this->forOwner($request, $kind, $slug), $kind);
    }

    public function ownerDestroy(Request $request, string $kind, string $slug): JsonResponse|RedirectResponse
    {
        return static::forget($request, $this->forOwner($request, $kind, $slug), $kind);
    }

    /** Checks the upload, saves it where Image storage says, and answers the picker (JSON) or a plain form. */
    public static function save(Request $request, Model $listing, string $kind): JsonResponse|RedirectResponse
    {
        $request->validate(['photo' => ListingPhotos::RULES], [
            'photo.max' => 'That picture is over 8 MB. Try a smaller one.',
            'photo.image' => 'That file isn’t a picture. Use a JPG, PNG or WebP.',
            'photo.mimes' => 'Use a JPG, PNG or WebP picture.',
        ], ['photo' => 'picture']);

        try {
            $url = ListingPhotos::replace($listing, $request->file('photo'), $kind);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['photo' => $e->getMessage()]);
        } catch (HttpClientException) {
            throw ValidationException::withMessages(['photo' => 'The picture couldn’t be saved to the image storage. Please try again, or tell the site’s admin.']);
        }

        ActivityLog::record("{$kind}.photo", 'Changed the picture of '.static::name($listing), $listing, static::name($listing));

        return $request->wantsJson()
            ? response()->json(['url' => $url, 'stored' => $listing->photo, 'message' => 'Picture saved.'])
            : back()->with('status', 'Picture saved.');
    }

    public static function forget(Request $request, Model $listing, string $kind): JsonResponse|RedirectResponse
    {
        if ($listing->photo) {
            ListingPhotos::remove($listing);
            ActivityLog::record("{$kind}.photo", 'Removed the picture of '.static::name($listing), $listing, static::name($listing));
        }

        return $request->wantsJson()
            ? response()->json(['url' => null, 'stored' => null, 'message' => 'Picture removed.'])
            : back()->with('status', 'Picture removed.');
    }

    private function forStaff(Request $request, string $kind, string $slug): Model
    {
        $model = match ($kind) {
            'venue' => Venue::class,
            'club' => Club::class,
            'coach' => Coach::class,
            default => abort(404),
        };
        abort_unless($request->user()->can(ListingPhotos::KINDS[$kind].'.update'), 403);

        return $model::where('slug', $slug)->firstOrFail();
    }

    private function forOwner(Request $request, string $kind, string $slug): Club|Venue
    {
        $listing = $this->findListing($kind, $slug);
        abort_unless($listing->isEditableBy($request->user()), 403, 'You don’t manage this listing.');

        return $listing;
    }

    private static function name(Model $listing): string
    {
        return $listing instanceof Coach ? $listing->name() : (string) $listing->name;
    }
}
