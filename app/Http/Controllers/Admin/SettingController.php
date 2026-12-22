<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\ComingSoonController;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ArticleCategory;
use App\Models\Role;
use App\Models\Setting;
use App\Support\Articles\Ai;
use App\Support\Articles\Shortcodes;
use App\Support\Articles\Studio;
use App\Support\Media\ListingPhotos;
use App\Support\Media\MediaStorage;
use App\Support\Media\S3Client;
use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

class SettingController extends Controller
{
    /** The settings the Image storage card saves. */
    private const STORAGE = ['media_driver', 'media_folder', 'media_compression', 's3_key', 's3_secret', 's3_region', 's3_bucket', 's3_endpoint', 's3_url'];

    public function edit(): View
    {
        return view('admin.settings', [
            'settings' => $this->current(),
            'timezones' => DateTimeZone::listIdentifiers(),
            'googleCallback' => route('auth.google.callback'),
            'studio' => [
                'separate' => Studio::separate(),
                'path' => Studio::path(),
                'roles' => Studio::roles(),
                'section' => Studio::section(),
                'folder' => Studio::folder(),
                'history' => Studio::history(),
                'allRoles' => Role::where('name', '!=', Role::SUPER_ADMIN)->with('permissions:id,name')->orderBy('name')->get(),
            ],
        ]);
    }

    /** The studio sits in the main dashboard, or at its own address for chosen roles. */
    public function updateStudio(Request $request): RedirectResponse
    {
        // Not sent means unchanged.
        $request->mergeIfMissing(['articles_section' => Studio::section(), 'articles_folder' => Studio::folder()]);
        $request->merge(collect($request->only(['studio_path', 'articles_section', 'articles_folder']))->map(fn ($value) => Str::lower(trim((string) $value, '/ ')))->all());
        // Reserved paths and "Coming soon" pages are off limits.
        $taken = [...Studio::RESERVED, ...array_keys(ComingSoonController::PAGES)];
        $address = ['string', 'max:30', 'regex:'.Studio::PATH_PATTERN];

        $data = $request->validate([
            'studio_mode' => ['required', Rule::in(['inside', 'separate'])],
            'studio_path' => ['required_if:studio_mode,separate', 'nullable', ...$address, Rule::notIn($taken), 'different:articles_section',
                // Old addresses of the Learn hub still redirect, so they're taken too.
                Rule::notIn(Studio::oldSections())],
            'studio_roles' => ['array'],
            'studio_roles.*' => [Rule::exists('roles', 'name')],
            'articles_section' => ['required', ...$address, Rule::notIn($taken)],
            // A category slug here would shadow /university/{category}; videos and faqs are the hub's own pages.
            'articles_folder' => ['required', ...$address, Rule::notIn([Studio::AUTHORS, ...Studio::PAGES]),
                Rule::notIn(ArticleCategory::whereNull('parent_id')->pluck('slug')->all())],
        ], [
            '*.regex' => 'Use lower-case letters, numbers and hyphens only.',
            '*.not_in' => 'The site already uses that address. Pick another.',
            'studio_path.different' => 'The studio and the public articles need different addresses.',
            'articles_folder.not_in' => 'That name is taken by author pages, the videos or FAQs page, or a category. Pick another.',
        ], ['studio_path' => 'studio address', 'articles_section' => 'section address', 'articles_folder' => 'article folder']);

        $before = [
            'mode' => Studio::separate() ? 'separate' : 'inside', 'path' => Studio::path(), 'roles' => Studio::roles(),
            'section' => Studio::section(), 'folder' => Studio::folder(),
        ];
        $after = [
            'mode' => $data['studio_mode'],
            'path' => ($data['studio_path'] ?? '') ?: Studio::path(),
            'roles' => collect($data['studio_roles'] ?? [])->reject(fn ($role) => $role === Role::SUPER_ADMIN)->sort()->values()->all(),
            'section' => $data['articles_section'],
            'folder' => $data['articles_folder'],
        ];

        $values = [
            'studio_mode' => $after['mode'], 'studio_path' => $after['path'], 'studio_roles' => json_encode($after['roles']),
            'articles_section' => $after['section'], 'articles_folder' => $after['folder'],
        ];
        // Keep old public addresses so they 301 and old internal links still resolve.
        if ($after['section'] !== $before['section'] || $after['folder'] !== $before['folder']) {
            $values['articles_url_history'] = json_encode(collect([['section' => $before['section'], 'folder' => $before['folder']], ...Studio::history()])
                ->reject(fn ($row) => $row['section'] === $after['section'] && $row['folder'] === $after['folder'])
                ->unique(fn ($row) => $row['section'].'/'.$row['folder'])->take(10)->values()->all());
        }

        Setting::put($values);
        Setting::applyToConfig();
        // Cached shortcode cards contain article links.
        Shortcodes::flush();

        // These addresses are baked in when routes load.
        if (app()->routesAreCached()) {
            Artisan::call('route:cache');
        }

        $changes = collect($after)->map(fn ($value, $key) => ['from' => $before[$key], 'to' => $value])->reject(fn ($change) => $change['from'] === $change['to']);
        if ($changes->isNotEmpty()) {
            ActivityLog::record('settings.studio', 'Changed where articles live: '.collect([
                $changes->has('mode') || $changes->has('path') ? ($after['mode'] === 'separate' ? "studio at /{$after['path']}" : 'studio in the main dashboard') : null,
                $changes->has('roles') ? 'who can open the studio' : null,
                $changes->has('section') || $changes->has('folder') ? "public articles at /{$after['section']}/{$after['folder']}/…" : null,
            ])->filter()->implode(', '), changes: $changes->all());
        }

        return redirect()->to(route('admin.settings').'#studio')->with('status', $changes->isEmpty() ? 'Nothing to change.' : collect([
            'Saved.',
            $changes->has('mode') || $changes->has('path') ? ($after['mode'] === 'separate' ? 'The article studio is now its own dashboard at '.url($after['path']).'.' : 'Articles are back in the main dashboard.') : null,
            $changes->has('section') || $changes->has('folder') ? 'Articles are now at '.url("{$after['section']}/{$after['folder']}").'/…, and the old addresses redirect there.' : null,
        ])->filter()->implode(' '));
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
            'logo_text' => ['nullable', 'string', 'max:60'],
            // A .ico is kept as it is; a picture is made into a 256px square PNG.
            'favicon' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp,ico', 'max:1024'],
            'remove_favicon' => ['boolean'],
        ], [
            'favicon.mimes' => 'The icon must be a PNG, JPG, WebP or ICO file.',
        ]);

        $before = $this->current();
        $values = collect($data)->except('logo', 'remove_logo', 'remove_keys', 'favicon', 'remove_favicon')->all();
        // Only the brand form sends the words (empty means none); other saves leave them alone.
        if ($request->has('logo_text')) {
            $values['logo_text'] = filled($data['logo_text'] ?? null) ? trim($data['logo_text']) : null;
        }

        // Leave AI settings alone when the form didn't include that section.
        if (! $request->has('ai_provider')) {
            $values = collect($values)->reject(fn ($value, $key) => str_starts_with($key, 'ai_'))->all();
        }

        // Keys never go back to the browser: blank keeps the saved one, the tick box removes it.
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

        // Same for the Google secret. Clearing the client ID turns Google sign-in off.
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

        if ($request->hasFile('favicon')) {
            try {
                $values['favicon'] = $this->storeFavicon($request->file('favicon'), $before['favicon']);
            } catch (RuntimeException $error) {
                return back()->withInput()->withErrors(['favicon' => $error->getMessage()]);
            }
        } elseif ($request->boolean('remove_favicon')) {
            $this->deleteLogo($before['favicon']);
            $values['favicon'] = null;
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
     * Where venue, club and coach pictures are saved. S3 is only switched on after a real upload,
     * web read and delete have worked with the settings as typed, so a wrong key never breaks uploads.
     */
    public function updateStorage(Request $request): RedirectResponse
    {
        $request->merge(['media_folder' => Str::lower(trim((string) $request->input('media_folder'), '/ '))]);
        // Not sent means unchanged.
        $request->mergeIfMissing(['media_compression' => ListingPhotos::compression()]);
        $savedSecret = filled(config('media.s3.secret'));
        $s3 = fn () => $request->input('media_driver') === 's3';

        $data = $request->validate([
            'media_driver' => ['required', Rule::in(['public', 's3'])],
            'media_folder' => ['required', 'string', 'max:60', 'regex:'.MediaStorage::FOLDER_PATTERN,
                // In the public folder these names already hold the site's own files.
                function ($attribute, $value, $fail) use ($s3) {
                    if (! $s3() && in_array(Str::before($value, '/'), MediaStorage::TAKEN_FOLDERS, true)) {
                        $fail('The site keeps its own files in that folder. Pick another name.');
                    }
                }],
            's3_key' => ['nullable', Rule::requiredIf($s3), 'string', 'max:128'],
            // Blank keeps the saved secret.
            's3_secret' => ['nullable', Rule::requiredIf(fn () => $s3() && ! $savedSecret), 'string', 'max:128'],
            's3_region' => ['nullable', Rule::requiredIf($s3), 'string', 'max:40', 'regex:/^[a-z0-9-]+$/'],
            's3_bucket' => ['nullable', Rule::requiredIf($s3), 'string', 'max:63', 'regex:/^[a-z0-9][a-z0-9.-]*[a-z0-9]$/'],
            's3_endpoint' => ['nullable', 'url:https,http', 'max:255'],
            's3_url' => ['nullable', 'url:https,http', 'max:255'],
            'forget_s3' => ['boolean'],
            'media_compression' => ['required', 'integer', 'min:0', 'max:'.ListingPhotos::MAX_COMPRESSION],
        ], [
            'media_folder.regex' => 'Use lower-case letters, numbers, - and _, with / between folders.',
            's3_region.regex' => 'A region looks like ap-southeast-2.',
            's3_bucket.regex' => 'Bucket names use lower-case letters, numbers, dots and hyphens.',
            '*.required' => 'Fill this in to use S3.',
        ], [
            'media_folder' => 'folder', 's3_key' => 'access key ID', 's3_secret' => 'secret access key',
            's3_region' => 'region', 's3_bucket' => 'bucket', 's3_endpoint' => 'endpoint', 's3_url' => 'public address',
        ]);

        $before = collect(Setting::CONFIG)->only(self::STORAGE)->map(fn (string $config) => filled(config($config)) ? (string) config($config) : null)->all();
        $values = collect(array_fill_keys(self::STORAGE, null))->merge(collect($data)->only(self::STORAGE))->map(fn ($value) => filled($value) ? trim((string) $value) : null)->all();
        foreach (['s3_endpoint', 's3_url'] as $address) {
            $values[$address] = $values[$address] ? rtrim($values[$address], '/') : null;
        }
        if (blank($values['s3_secret'])) {
            $values['s3_secret'] = $before['s3_secret'];
        }
        if ($data['media_driver'] === 'public' && $request->boolean('forget_s3')) {
            $values = array_merge($values, array_fill_keys(['s3_key', 's3_secret', 's3_bucket', 's3_endpoint', 's3_url'], null));
        }

        // Only check S3 again when something about it changed (not for a new compression level, say).
        $sameS3 = MediaStorage::usesS3() && collect(self::STORAGE)->diff(['media_driver', 'media_compression'])->every(fn ($key) => $values[$key] === $before[$key]);
        $checked = $data['media_driver'] === 's3' && ! $sameS3;

        if ($checked) {
            $problem = (new S3Client([
                'key' => $values['s3_key'], 'secret' => $values['s3_secret'], 'region' => $values['s3_region'],
                'bucket' => $values['s3_bucket'], 'endpoint' => $values['s3_endpoint'], 'url' => $values['s3_url'],
            ]))->check($values['media_folder']);
            if ($problem) {
                return redirect()->to(route('admin.settings').'#storage')->withInput($request->except('s3_secret'))
                    ->withErrors(['s3' => $problem.' Nothing was changed; pictures still go where they did.']);
            }
        } elseif ($data['media_driver'] === 'public') {
            // Make the folder now, so a folder the server can't write to shows up here and not on an upload.
            $path = public_path($values['media_folder']);
            $made = rescue(function () use ($path) {
                File::ensureDirectoryExists($path);

                return is_writable($path);
            }, false, report: false);
            if (! $made) {
                return redirect()->to(route('admin.settings').'#storage')->withInput()
                    ->withErrors(['media_folder' => 'The website can’t save files in that folder. Check its permissions on the server, or pick another.']);
            }
        }

        Setting::put($values);
        Setting::applyToConfig();

        $changes = collect($values)
            ->map(fn ($value, $key) => ['from' => $before[$key] ?? null, 'to' => $value])
            ->reject(fn ($change) => $change['from'] === $change['to'])
            ->map(fn ($change, $key) => $key === 's3_secret'
                ? ['from' => $change['from'] ? 'hidden' : null, 'to' => $change['to'] ? 'hidden (changed)' : null]
                : $change);
        $where = $data['media_driver'] === 's3' ? "S3 bucket {$values['s3_bucket']}, folder {$values['media_folder']}" : "the website’s {$values['media_folder']} folder";
        $squeeze = (int) $values['media_compression'] === 0 ? 'keep full quality (no compression)' : "be compressed by {$values['media_compression']}%";
        $moved = $changes->keys()->diff(['media_compression'])->isNotEmpty();
        if ($changes->isNotEmpty()) {
            ActivityLog::record('settings.storage', collect([
                $moved ? "Pictures now save to {$where}" : null,
                $changes->has('media_compression') ? "New pictures will {$squeeze}" : null,
            ])->filter()->implode('; '), changes: $changes->all());
        }

        return redirect()->to(route('admin.settings').'#storage')->with('status', $changes->isEmpty() ? 'Nothing to change.' : collect([
            $checked ? 'Connected to S3.' : null,
            $moved ? "New pictures will be saved to {$where}." : null,
            $changes->has('media_compression') ? "New pictures will {$squeeze}." : null,
            'Pictures already saved stay as they are.',
        ])->filter()->implode(' '));
    }

    /** A blank key means test the saved one. */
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
     * Saved settings, falling back to .env.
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

    /**
     * Browsers show the tab icon at 16 to 32px and phones at up to 180px, so a picture becomes a
     * 256px square PNG, centred on a clear background. A .ico already holds its own sizes.
     */
    private function storeFavicon(UploadedFile $file, ?string $old): string
    {
        $extension = strtolower($file->getClientOriginalExtension());
        if ($extension === 'ico') {
            $name = 'favicon-'.Str::random(10).'.ico';
            $file->move(public_path('uploads'), $name);
        } else {
            $image = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
            if (! $image) {
                throw new RuntimeException('That file couldn’t be read as a picture.');
            }
            [$width, $height] = [imagesx($image), imagesy($image)];
            $scale = 256 / max($width, $height);
            [$w, $h] = [max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale))];

            $icon = imagecreatetruecolor(256, 256);
            imagealphablending($icon, false);
            imagesavealpha($icon, true);
            imagefill($icon, 0, 0, imagecolorallocatealpha($icon, 0, 0, 0, 127));
            imagealphablending($icon, true);
            imagecopyresampled($icon, $image, intdiv(256 - $w, 2), intdiv(256 - $h, 2), 0, 0, $w, $h, $width, $height);

            $name = 'favicon-'.Str::random(10).'.png';
            File::ensureDirectoryExists(public_path('uploads'));
            imagepng($icon, public_path('uploads/'.$name), 9);
            imagedestroy($image);
            imagedestroy($icon);
        }
        $this->deleteLogo($old);

        return "uploads/{$name}";
    }

    private function deleteLogo(?string $path): void
    {
        // Only ever delete our own uploads: logos and tab icons.
        if ($path && (Str::startsWith($path, 'uploads/logo-') || Str::startsWith($path, 'uploads/favicon-'))) {
            File::delete(public_path($path));
        }
    }
}
