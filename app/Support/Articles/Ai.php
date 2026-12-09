<?php

namespace App\Support\Articles;

use Anthropic\Client;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/** The AI that writes drafts. Each provider keeps its own key, so switching doesn't lose any. */
class Ai
{
    /** "model" is only a starting suggestion; providers rename models often. */
    public const PROVIDERS = [
        'anthropic' => [
            'label' => 'Claude (Anthropic)', 'name' => 'Claude', 'base' => null, 'model' => 'claude-opus-5-5',
            'keys' => 'https://console.anthropic.com/settings/keys', 'key_hint' => 'sk-ant-…',
            'cost' => 'Paid. Roughly $0.30 to $0.50 a full draft on Opus, about half on Sonnet. Best writing of the options.',
        ],
        'gemini' => [
            'label' => 'Google Gemini', 'name' => 'Gemini', 'base' => 'https://generativelanguage.googleapis.com/v1beta/openai', 'model' => 'gemini-3.5-flash-lite',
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
     * Models a provider has switched off but that may still be saved in System Settings
     * (gemini-2.5-flash was our old default). A saved one falls back to the provider's
     * current suggestion instead of failing every draft. Add to this when a provider retires one.
     */
    public const RETIRED = ['gemini-2.5-flash', 'gemini-2.5-flash-lite', 'gemini-2.5-pro', 'gemini-2.0-flash'];

    /** cURL error 60 is the server's PHP setup, not the key. Common on Windows PHP. */
    public const CERTIFICATE_HELP = 'This server can’t check the service’s security certificate (cURL error 60), so it won’t connect. Its PHP needs a certificate list: set curl.cainfo and openssl.cafile in php.ini to a cacert.pem file (from curl.se/ca/cacert.pem), then restart PHP. Your host can do this.';

    public static function isCertificateProblem(Throwable $error): bool
    {
        return Str::contains($error->getMessage(), ['cURL error 60', 'SSL certificate', 'unable to get local issuer certificate']);
    }

    public static function keySetting(string $provider): string
    {
        return $provider === 'anthropic' ? 'anthropic_api_key' : "ai_key_{$provider}";
    }

    public static function provider(): string
    {
        $provider = (string) config('services.ai.provider');

        return array_key_exists($provider, self::PROVIDERS) ? $provider : 'anthropic';
    }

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

        // A saved model name only makes sense for the provider it was saved for.
        if ($provider === 'anthropic') {
            return Str::startsWith($saved, 'claude-') ? $saved : (string) config('services.anthropic.model');
        }

        return $saved !== '' && ! Str::startsWith($saved, 'claude-') && ! in_array($saved, self::RETIRED, true)
            ? $saved
            : self::PROVIDERS[$provider]['model'];
    }

    public static function baseUrl(?string $provider = null): ?string
    {
        $provider ??= static::provider();

        return rtrim((string) ($provider === 'custom' ? config('services.ai.base_url') : self::PROVIDERS[$provider]['base']), '/') ?: null;
    }

    public static function ready(): bool
    {
        return filled(static::key()) && filled(static::model()) && (static::provider() === 'anthropic' || filled(static::baseUrl()));
    }

    public static function stream(): AiStream
    {
        return static::provider() === 'anthropic' ? new ClaudeStream : new OpenAiStream;
    }

    /**
     * Checks a key by listing the models it can use.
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
                    // Gemini answers a bad key with a 400, so pass on the service's own message.
                    $said = $response->json('error.message') ?? $response->json('0.error.message');

                    return ['ok' => false, 'message' => "The service said: ".($said ? Str::limit((string) $said, 200) : "error {$response->status()}").'.', 'models' => []];
                }
                $models = collect($response->json('data') ?? [])->pluck('id')
                    // Gemini lists "models/gemini-x" but the chat endpoint wants the short name.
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
        // Free OpenRouter models first.
        $models = $models->sortBy(fn (string $id) => Str::endsWith($id, ':free') ? 0 : 1)->values();

        return ['ok' => true, 'message' => 'Connected. '.$models->count().' '.Str::plural('model', $models->count()).' available.', 'models' => $models->take(400)->all()];
    }
}
