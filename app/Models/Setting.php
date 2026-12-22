<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/** Admin-edited settings that override config at boot. Anything not saved falls back to .env. */
class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    /** Setting key => the config value it overrides. */
    public const CONFIG = [
        'app_name' => 'app.name',
        'app_url' => 'app.url',
        'timezone' => 'app.timezone',
        'logo' => 'app.logo',
        // The words after the logo (blank: the logo alone) and the browser-tab icon.
        'logo_text' => 'app.logo_text',
        'favicon' => 'app.favicon',
        'google_client_id' => 'services.google.client_id',
        'google_client_secret' => 'services.google.client_secret',
        'google_redirect' => 'services.google.redirect',
        'anthropic_api_key' => 'services.anthropic.key',
        'ai_provider' => 'services.ai.provider',
        'ai_model' => 'services.ai.model',
        'ai_base_url' => 'services.ai.base_url',
        'ai_max_tokens' => 'services.ai.max_tokens',
        'ai_key_gemini' => 'services.ai.keys.gemini',
        'ai_key_openrouter' => 'services.ai.keys.openrouter',
        'ai_key_groq' => 'services.ai.keys.groq',
        'ai_key_deepseek' => 'services.ai.keys.deepseek',
        'ai_key_custom' => 'services.ai.keys.custom',
        // Where the article studio lives (Studio::separate()).
        'studio_mode' => 'studio.mode',
        'studio_path' => 'studio.path',
        'studio_roles' => 'studio.roles',
        // The public article pages' addresses (Studio::section(), Studio::folder()).
        'articles_section' => 'studio.public.section',
        'articles_folder' => 'studio.public.folder',
        'articles_url_history' => 'studio.public.history',
        // Sending email (Contact > Email provider). Not saved means the .env MAIL_* values.
        'mail_mailer' => 'mail.default',
        'mail_host' => 'mail.mailers.smtp.host',
        'mail_port' => 'mail.mailers.smtp.port',
        'mail_scheme' => 'mail.mailers.smtp.scheme',
        'mail_username' => 'mail.mailers.smtp.username',
        'mail_password' => 'mail.mailers.smtp.password',
        'mail_from_address' => 'mail.from.address',
        'mail_from_name' => 'mail.from.name',
        // Where venue, club and coach pictures are kept (System Settings > Image storage).
        'media_driver' => 'media.driver',
        'media_folder' => 'media.folder',
        'media_compression' => 'media.compression',
        's3_key' => 'media.s3.key',
        's3_secret' => 'media.s3.secret',
        's3_region' => 'media.s3.region',
        's3_bucket' => 'media.s3.bucket',
        's3_endpoint' => 'media.s3.endpoint',
        's3_url' => 'media.s3.url',
    ];

    /** Stored encrypted with APP_KEY. */
    public const SECRET = ['mail_password', 'google_client_secret', 'anthropic_api_key', 'ai_key_gemini', 'ai_key_openrouter', 'ai_key_groq', 'ai_key_deepseek', 'ai_key_custom', 's3_secret'];

    /**
     * Saved settings, secrets decrypted.
     *
     * @return array<string, string|null>
     */
    public static function values(): array
    {
        return static::pluck('value', 'key')
            ->map(fn ($value, $key) => in_array($key, self::SECRET) && $value !== null
                // A secret saved under an old APP_KEY can't be read; treat it as unset.
                ? rescue(fn () => Crypt::decryptString($value), null, report: false)
                : $value)
            ->all();
    }

    /**
     * Nulls are saved too, so a field cleared in the admin doesn't fall back to .env.
     *
     * @param  array<string, string|null>  $values
     */
    public static function put(array $values): void
    {
        foreach ($values as $key => $value) {
            static::updateOrCreate(['key' => $key], [
                'value' => in_array($key, self::SECRET) && filled($value) ? Crypt::encryptString($value) : $value,
            ]);
        }
    }

    public static function applyToConfig(): void
    {
        foreach (static::values() as $key => $value) {
            if (isset(self::CONFIG[$key])) {
                config([self::CONFIG[$key] => $value]);
            }
        }

        date_default_timezone_set(config('app.timezone'));
    }
}
