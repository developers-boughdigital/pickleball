<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/** The "For clubs" page: how a club or venue claims its page, and what they can do once it's theirs. */
class ForClubsController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();

        return view('clubs.home', [
            'user' => $user,
            // So someone who already runs a listing gets straight back to it.
            'roles' => $user
                ? $user->listingRoles()->with('listing')->latest()->get()->filter(fn ($role) => $role->listing)->values()
                : collect(),
        ]);
    }
}
