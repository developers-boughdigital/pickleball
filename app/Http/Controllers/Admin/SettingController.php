<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\Setting;
use App\Support\Articles\Ai;
use App\Support\Articles\Studio;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function edit(): View
    {
        return view('admin.settings', [
            'settings' => $this->current(),
            'timezones' => DateTimeZone::listIdentifiers(),
            'googleCallback' => route('auth.google.callback'),
            // For the Platform admin's "Article studio dashboard" card.
            'studio' => [
                'separate' => Studio::separate(),
                'path' => Studio::path(),
                'roles' => Studio::roles(),
                'allRoles' => Role::where('name', '!=', Role::SUPER_ADMIN)->with('permissions:id,name')->orderBy('name')->get(),
            ],
        ]);
    }

    /**
     * Where the article studio lives: in the main dashboard, or as a dashboard of
     * its own at an address the Platform admin picks, for the roles they pick.
     */
    public function updateStudio(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'studio_mode' => ['required', Rule::in(['inside', 'separate'])],
            'studio_path' => ['required_if:studio_mode,separate', 'nullable', 'string', 'max:30', 'regex:'.Studio::PATH_PATTERN, Rule::notIn(Studio::reserved())],
            'studio_roles' => ['array'],
            'studio_roles.*' => [Rule::exists('roles', 'name')],
        ], [
            'studio_path.regex' => 'Use lower-case letters, numbers and hyphens only, like “studio” or “newsroom”.',
            'studio_path.not_in' => 'The site already uses that address. Pick another, like “studio” or “newsroom”.',
        ], ['studio_path' => 'address']);

        $before = ['mode' => Studio::separate() ? 'separate' : 'inside', 'path' => Studio::path(), 'roles' => Studio::roles()];
        $after = [
            'mode' => $data['studio_mode'],
            'path' => Str::lower($data['studio_path'] ?? '') ?: Studio::path(),
            'roles' => collect($data['studio_roles'] ?? [])->reject(fn ($role) => $role === Role::SUPER_ADMIN)->sort()->values()->all(),
        ];

        Setting::put(['studio_mode' => $after['mode'], 'studio_path' => $after['path'], 'studio_roles' => json_encode($after['roles'])]);
        Setting::applyToConfig();

        // The studio's addresses are set when the routes load, so a server that caches its routes rebuilds them.
        if (app()->routesAreCached()) {
            Artisan::call('route:cache');
        }

        $changes = collect($after)->map(fn ($value, $key) => ['from' => $before[$key], 'to' => $value])->reject(fn ($change) => $change['from'] === $change['to']);
        if ($changes->isNotEmpty()) {
            ActivityLog::record('settings.studio', $after['mode'] === 'separate' ? "Moved the article studio to /{$after['path']}" : 'Put the article studio back in the main dashboard', changes: $changes->all());
        }

        return redirect()->to(route('admin.settings').'#studio')->with('status', match (true) {
            $changes->isEmpty() => 'Nothing to change.',
            $after['mode'] === 'separate' => 'Saved. The article studio is now its own dashboard at '.url($after['path']).'.',
            default => 'Saved. Articles are back in the main dashboard.',
        });
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'app_name' => ['required', 'string', 'max:60'],
            'app_url' => ['required', 'url:http,https', 'max:255'],
            'timezone' => ['required', 'timezone:all'],
            'google_client_id' => ['nullable', 'string', 'max:255'],
            'google_client_secret' => ['nullable', 'string', 'max:255'],
            // Google sends people back here, so it has to reach our callback route.
            'google_redirect' => ['nullable', 'url:http,https', 'max:255', 'ends_with:/auth/google/callback'],
            // The AI that writes article drafts, and a key for each provider (see Ai::PROVIDERS).
            'ai_provider' => ['nullable', Rule::in(array_keys(Ai::PROVIDERS))],
            'ai_model' => ['nullable', 'string', 'max:150'],
            'ai_base_url' => ['nullable', 'url:http,https', 'max:255', Rule::requiredIf(fn () => $request->input('ai_provider') === 'custom')],
            'ai_max_tokens' => ['nullable', 'integer', 'min:1000', 'max:128000'],
            'anthropic_api_key' => ['nullable', 'string', 'max:255', 'starts_with:sk-ant-'],
            ...collect(array_keys(Ai::PROVIDERS))->reject(fn ($provider) => $provider === 'anthropic')
                ->mapWithKeys(fn ($provider) => [Ai::keySetting($provider) => ['nullable', 'string', 'max:300']])->all(),
            'remove_keys' => ['array'],
            'remove_keys.*' => [Rule::in(collect(array_keys(Ai::PROVIDERS))->map(fn ($provider) => Ai::keySetting($provider))->all())],
            // No SVG: it can carry scripts and is served from our own domain.
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'remove_logo' => ['boolean'],
        ]);

        $before = $this->current();
        $values = collect($data)->except('logo', 'remove_logo', 'remove_keys')->all();

        // The AI section is saved only when the form sends it, so a post without it leaves it alone.
        if (! $request->has('ai_provider')) {
            $values = collect($values)->reject(fn ($value, $key) => str_starts_with($key, 'ai_'))->all();
        }

        // Like the Google secret, AI keys are never sent back to the browser: blank keeps the saved one, the tick box removes it.
        foreach (array_keys(Ai::PROVIDERS) as $provider) {
            $key = Ai::keySetting($provider);
            if (in_array($key, $data['remove_keys'] ?? [])) {
                $values[$key] = null;
            } elseif (blank($values[$key] ?? null)) {
                unset($values[$key]);
            }
        }
        $values['app_url'] = rtrim($values['app_url'], '/');
        $values['google_redirect'] ??= route('auth.google.callback');

        // The secret is never sent back to the browser, so blank means "keep it".
        // Clearing the client ID turns Google sign-in off, secret included.
        if (blank($values['google_client_id'])) {
            $values['google_client_secret'] = null;
        } elseif (blank($values['google_client_secret'])) {
            unset($values['google_client_secret']);
        }

        if ($request->hasFile('logo')) {
            $values['logo'] = $this->storeLogo($request->file('logo'), $before['logo']);
        } elseif ($request->boolean('remove_logo')) {
            $this->deleteLogo($before['logo']);
            $values['logo'] = null;
        }

        Setting::put($values);
        Setting::applyToConfig();

        $changes = collect($values)
            ->map(fn ($value, $key) => ['from' => $before[$key] ?? null, 'to' => $value])
            ->reject(fn ($change) => $change['from'] === $change['to'])
            ->map(fn ($change, $key) => in_array($key, Setting::SECRET)
                ? ['from' => $change['from'] ? 'hidden' : null, 'to' => $change['to'] ? 'hidden (changed)' : null]
                : $change);

        if ($changes->isNotEmpty()) {
            ActivityLog::record('settings.updated', 'Changed system settings', changes: $changes->all());
        }

        return redirect()->route('admin.settings')->with('status', $changes->isEmpty() ? 'Nothing to change.' : 'Settings saved.');
    }

    /**
     * "Test connection": checks a key with its provider and lists the models it
     * can use. A key left blank on the form means the saved one.
     */
    public function testAi(Request $request): JsonResponse
    {
        $data = $request->validate([
            'provider' => ['required', Rule::in(array_keys(Ai::PROVIDERS))],
            'key' => ['nullable', 'string', 'max:300'],
            'base_url' => ['nullable', 'url:http,https', 'max:255'],
        ]);

        return response()->json(Ai::test($data['provider'], ($data['key'] ?? null) ?: Ai::key($data['provider']), ($data['base_url'] ?? null) ?: config('services.ai.base_url')));
    }

    /**
     * What's in effect now: saved settings, or .env where nothing is saved.
     *
     * @return array<string, string|null>
     */
    private function current(): array
    {
        // An empty .env entry comes through as '', the form sends null; both mean "not set".
        $current = collect(Setting::CONFIG)->map(fn (string $config) => filled(config($config)) ? config($config) : null)->all();

        // config/services.php defaults to a relative path; show the full URL Google needs.
        $current['google_redirect'] = url($current['google_redirect'] ?? route('auth.google.callback', absolute: false));

        return $current;
    }

    private function storeLogo(UploadedFile $file, ?string $old): string
    {
        $name = 'logo-'.Str::random(10).'.'.$file->extension();
        $file->move(public_path('uploads'), $name);
        $this->deleteLogo($old);

        return "uploads/{$name}";
    }

    private function deleteLogo(?string $path): void
    {
        // Only ever delete our own uploads.
        if ($path && Str::startsWith($path, 'uploads/logo-')) {
            File::delete(public_path($path));
        }
    }
}
