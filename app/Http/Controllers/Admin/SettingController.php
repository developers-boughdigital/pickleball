<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Support\Articles\Ai;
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
        ]);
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
