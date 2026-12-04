<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

/** Placeholders at their final addresses, so links keep working once the real page ships. Not indexed. */
class ComingSoonController extends Controller
{
    /** Address => [title, what the page will do]. */
    public const PAGES = [
        'calendar' => ['Calendar', 'Tournaments, come and try days and social events across Australia, in one calendar you can filter by where you live.'],
        'sessions' => ['Sessions', 'Every club session in one list: when, where, what level it suits and what it costs, so you can find a game tonight.'],
        'find-my-level' => ['Find my level', 'A few quick questions that place you between new player and open, so you can pick sessions that suit you.'],
        'guides' => ['Guides', 'Plain-English guides to playing pickleball, from your first game to tournament play.'],
        'rules' => ['Rules', 'The rules of pickleball in plain English, from the serve to the kitchen, with diagrams.'],
        'gear' => ['Gear', 'Paddles, balls and shoes, compared and explained by people who play.'],
        'contact' => ['Contact us', 'A way to reach our team with questions, ideas and corrections.'],
        'privacy' => ['Privacy', 'How we collect, use and look after your information.'],
        'terms' => ['Terms of use', 'The terms for using the site and listing a club, venue or coach.'],
    ];

    public function __invoke(string $page): View
    {
        // The wording can be changed in Content > Pages; these are the built-in versions.
        return view('coming-soon', [
            'page' => $page,
            'title' => page_text("soon.{$page}_title"),
            'summary' => page_text("soon.{$page}_summary"),
        ]);
    }
}
