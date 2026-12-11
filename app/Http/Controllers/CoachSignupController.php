<?php

namespace App\Http\Controllers;

use App\Http\Requests\Admin\CoachRequest;
use App\Models\ActivityLog;
use App\Models\Coach;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * "List yourself as a coach": one form that makes the account (for visitors) and the coach
 * profile. Signing up is the coach's yes to being listed; we look at every profile before it goes live.
 */
class CoachSignupController extends Controller
{
    /** The few things we ask up front. Everything else is in the coach dashboard. */
    public const FIELDS = ['first_name', 'last_name', 'phone', 'suburb', 'state', 'areas', 'accreditation', 'levels', 'lesson_types', 'rate_cents'];

    /** The "For coaches" page: what listing involves, with the ways in (register, log in, or the dashboard). */
    public function home(Request $request): View
    {
        return view('coaches.home', ['user' => $request->user(), 'coach' => $request->user()?->coach]);
    }

    /** The log in form, worded for coaches, that ends on the coach dashboard. */
    public function login(Request $request): View
    {
        $request->session()->put('url.intended', route('coach.dashboard'));

        return view('auth.login', ['forCoaches' => true]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        if ($request->user()?->coach) {
            return redirect()->route('coach.dashboard');
        }

        return view('coaches.join', ['user' => $request->user()]);
    }

    /** Sign in first, then back to the form. */
    public function signIn(): RedirectResponse
    {
        return redirect()->route('coaches.join');
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user?->coach) {
            return redirect()->route('coach.dashboard');
        }

        $rules = [
            ...Arr::only(CoachRequest::profileFields(), [...self::FIELDS, 'levels.*']),
            'consent' => ['accepted'],
        ];
        if (! $user) {
            $rules += [
                'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users'],
                'password' => ['required', 'confirmed', Password::defaults()],
            ];
        }
        $data = Validator::make(CoachRequest::prepare($request->all()), $rules, [
            'consent.accepted' => 'Tick the box to say we may list you. We can’t show your profile without it.',
            'email.unique' => 'There’s already an account with this email. Log in first, then come back to this page.',
        ], [...CoachRequest::labels(), 'email' => 'Email', 'password' => 'Password'])->validate();

        $coach = DB::transaction(function () use ($data, &$user) {
            if (! $user) {
                $user = User::create([
                    'name' => trim($data['first_name'].' '.($data['last_name'] ?? '')),
                    'email' => $data['email'],
                    'password' => $data['password'],
                ]);
                event(new Registered($user));
            }

            return Coach::create([
                ...Arr::only($data, self::FIELDS),
                'user_id' => $user->id,
                'email' => $user->email,
                'consent' => 'yes',
                'consent_at' => today(),
                'source_type' => 'Signed up on the site',
                'record_status' => 'to_check',
                'status' => 'pending',
            ]);
        });

        if (! $request->user()) {
            Auth::login($user);
            $request->session()->regenerate();
            ActivityLog::record('auth.registered', "Registered as {$user->email}", $user, $user->name);
        }
        ActivityLog::record('coach.signed_up', "{$coach->name()} signed up as a coach", $coach, $coach->name());

        return redirect()->route('coach.dashboard')->with('status', "Thanks, {$coach->first_name}! Your coach profile is in. We look at every profile before it goes live. In the meantime, add a photo and a short bio below.");
    }
}
