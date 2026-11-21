<?php

namespace App\Support\Articles;

use Anthropic\Client;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Which AI writes the article drafts. Picked in System Settings: Claude, or
 * any service with the common OpenAI-style API (Gemini, OpenRouter, Groq,
 * DeepSeek, or another). Each provider keeps its own key, so switching back
 * and forth doesn't lose any.
 */
class Ai
{
    /**
     * Provider => what the settings screen shows. "model" is a starting
     * suggestion only: providers rename models often, so the screen can list
     * what the key actually has access to.
     */
    public const PROVIDERS = [
        'anthropic' => [
            'label' => 'Claude (Anthropic)', 'name' => 'Claude', 'base' => null, 'model' => 'claude-opus-5-5',
            'keys' => 'https://console.anthropic.com/settings/keys', 'key_hint' => 'sk-ant-…',
            'cost' => 'Paid. Roughly $0.30 to $0.50 a full draft on Opus, about half on Sonnet. Best writing of the options.',
        ],
        'gemini' => [
            'label' => 'Google Gemini', 'name' => 'Gemini', 'base' => 'https://generativelanguage.googleapis.com/v1beta/openai', 'model' => 'gemini-2.5-flash',
            'keys' => 'https://aistudio.google.com/apikey', 'key_hint' => 'AIza…',
            'cost' => 'Free tier with daily limits. On the free tier Google may use what you send to improve its products.',
        ],
        'openrouter' => [
            'label' => 'OpenRouter', 'name' => 'OpenRouter', 'base' => 'https://openrouter.ai/api/v1', 'model' => '',
            'keys' => 'https://openrouter.ai/keys', 'key_hint' => 'sk-or-…',
            'cost' => 'Many models in one place. Models whose name ends in “:free” cost nothing, with daily limits; the rest are paid.',
        ],
        'groq' => [
            'label' => 'Groq', 'name' => 'Groq', 'base' => 'https://api.groq.com/openai/v1', 'model' => 'llama-3.3-70b-versatile',
            'keys' => 'https://console.groq.com/keys', 'key_hint' => 'gsk_…',
            'cost' => 'Free tier with rate limits. Very fast, but open models write weaker long articles.',
        ],
        'deepseek' => [
            'label' => 'DeepSeek', 'name' => 'DeepSeek', 'base' => 'https://api.deepseek.com', 'model' => 'deepseek-chat',
            'keys' => 'https://platform.deepseek.com/api_keys', 'key_hint' => 'sk-…',
            'cost' => 'Paid, at a low price per word. The service is run from China.',
        ],
        'custom' => [
            'label' => 'Other (OpenAI-compatible)', 'name' => 'the AI', 'base' => null, 'model' => '',
            'keys' => null, 'key_hint' => 'The service’s API key',
            'cost' => 'Any service with an OpenAI-style /chat/completions endpoint, including one you run yourself.',
        ],
    ];

    /**
     * Shown when PHP can't check a service's HTTPS certificate (cURL error 60).
     * It's the server's PHP set-up, not the key: common on Windows PHP and some hosts.
     */
    public const CERTIFICATE_HELP = 'This server can’t check the service’s security certificate (cURL error 60), so it won’t connect. Its PHP needs a certificate list: set curl.cainfo and openssl.cafile in php.ini to a cacert.pem file (from curl.se/ca/cacert.pem), then restart PHP. Your host can do this.';

    public static function isCertificateProblem(Throwable $error): bool
    {
        return Str::contains($error->getMessage(), ['cURL error 60', 'SSL certificate', 'unable to get local issuer certificate']);
    }

    /** The setting that holds each provider's key. */
    public static function keySetting(string $provider): string
    {
        return $provider === 'anthropic' ? 'anthropic_api_key' : "ai_key_{$provider}";
    }

    public static function provider(): string
    {
        $provider = (string) config('services.ai.provider');

        return array_key_exists($provider, self::PROVIDERS) ? $provider : 'anthropic';
    }

    /** "Claude", "Gemini"…, for "Claude is writing the draft" and the like. */
    public static function name(): string
    {
        return self::PROVIDERS[static::provider()]['name'];
    }

    public static function key(?string $provider = null): ?string
    {
        $provider ??= static::provider();

        return ($provider === 'anthropic' ? config('services.anthropic.key') : config("services.ai.keys.{$provider}")) ?: null;
    }

    public static function model(): string
    {
        $provider = static::provider();
        $saved = (string) config('services.ai.model');

        // A model saved for one provider means nothing to another, so a Claude model name is only used with Claude.
        if ($provider === 'anthropic') {
            return Str::startsWith($saved, 'claude-') ? $saved : (string) config('services.anthropic.model');
        }

        return $saved !== '' && ! Str::startsWith($saved, 'claude-') ? $saved : self::PROVIDERS[$provider]['model'];
    }

    public static function baseUrl(?string $provider = null): ?string
    {
        $provider ??= static::provider();

        return rtrim((string) ($provider === 'custom' ? config('services.ai.base_url') : self::PROVIDERS[$provider]['base']), '/') ?: null;
    }

    /** Ready to write: a key, a model, and (for "Other") an address. */
    public static function ready(): bool
    {
        return filled(static::key()) && filled(static::model()) && (static::provider() === 'anthropic' || filled(static::baseUrl()));
    }

    /** The writer for the provider picked in System Settings. */
    public static function stream(): AiStream
    {
        return static::provider() === 'anthropic' ? new ClaudeStream : new OpenAiStream;
    }

    /**
     * Checks a key by asking the provider which models it can use.
     *
     * @return array{ok: bool, message: string, models: array<int, string>}
     */
    public static function test(string $provider, ?string $key, ?string $baseUrl = null): array
    {
        if (blank($key)) {
            return ['ok' => false, 'message' => 'Add the API key first.', 'models' => []];
        }

        try {
            if ($provider === 'anthropic') {
                $models = collect((new Client(apiKey: $key))->models->list(limit: 100)->getItems())->map(fn ($model) => $model->id);
            } else {
                $base = rtrim((string) ($provider === 'custom' ? $baseUrl : self::PROVIDERS[$provider]['base']), '/');
                if ($base === '') {
                    return ['ok' => false, 'message' => 'Add the API address first.', 'models' => []];
                }
                $response = Http::withToken($key)->acceptJson()->timeout(20)->get("{$base}/models");
                if ($response->status() === 401 || $response->status() === 403) {
                    return ['ok' => false, 'message' => 'The service rejected that key.', 'models' => []];
                }
                if (! $response->successful()) {
                    // Gemini answers a bad key with 400 "Please pass a valid API key"; pass the service's own words on.
                    $said = $response->json('error.message') ?? $response->json('0.error.message');

                    return ['ok' => false, 'message' => "The service said: ".($said ? Str::limit((string) $said, 200) : "error {$response->status()}").'.', 'models' => []];
                }
                $models = collect($response->json('data') ?? [])->pluck('id')
                    // Gemini lists its models as "models/gemini-…"; the chat endpoint wants the short name.
                    ->map(fn ($id) => Str::after((string) $id, 'models/'));
            }
        } catch (Throwable $error) {
            return ['ok' => false, 'message' => match (true) {
                Str::contains($error::class, 'Authentication') => 'The service rejected that key.',
                static::isCertificateProblem($error) => static::CERTIFICATE_HELP,
                default => 'We couldn’t reach the service. Check the key and the address.',
            }, 'models' => []];
        }

        $models = $models->filter()->unique()->sort()->values();
        // On OpenRouter the free models are the point; list them first.
        $models = $models->sortBy(fn (string $id) => Str::endsWith($id, ':free') ? 0 : 1)->values();

        return ['ok' => true, 'message' => 'Connected. '.$models->count().' '.Str::plural('model', $models->count()).' available.', 'models' => $models->take(400)->all()];
    }
}
