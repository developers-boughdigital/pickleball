<?php

namespace App\Support\Articles;

use Generator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Any OpenAI-compatible chat API (Gemini, OpenRouter, Groq, DeepSeek, custom), read as server-sent events. */
class OpenAiStream extends AiStream
{
    public function isConfigured(): bool
    {
        return Ai::ready();
    }

    public function stream(string $system, string $prompt): Generator
    {
        $name = Ai::name();

        try {
            $response = Http::withToken((string) Ai::key())
                ->acceptJson()
                ->withHeaders(['X-Title' => config('app.name')])
                ->timeout(600)
                ->withOptions(['stream' => true])
                ->post(Ai::baseUrl().'/chat/completions', [
                    'model' => Ai::model(),
                    'stream' => true,
                    // Some services stop at a few thousand words unless told otherwise.
                    'max_tokens' => (int) (config('services.ai.max_tokens') ?: 8192),
                    'messages' => [
                        ['role' => 'system', 'content' => $system],
                        ['role' => 'user', 'content' => $prompt],
                    ],
                ]);
        } catch (ConnectionException $error) {
            throw new DraftFailed(Ai::isCertificateProblem($error)
                ? Ai::CERTIFICATE_HELP
                : "We couldn’t reach {$name}. Check the server’s internet connection and the API address in System Settings.");
        }

        if (! $response->successful()) {
            throw new DraftFailed($this->explain($response->status(), (string) $response->body()));
        }

        $body = $response->toPsrResponse()->getBody();
        $buffer = '';

        while (! $body->eof()) {
            $buffer .= $body->read(2048);

            while (($end = strpos($buffer, "\n")) !== false) {
                $line = trim(substr($buffer, 0, $end));
                $buffer = substr($buffer, $end + 1);

                if (! str_starts_with($line, 'data:')) {
                    continue;
                }
                $data = trim(substr($line, 5));
                if ($data === '[DONE]') {
                    return;
                }

                $event = json_decode($data, true);
                if (isset($event['error'])) {
                    throw new DraftFailed("{$name} stopped with an error: ".Str::limit((string) ($event['error']['message'] ?? 'unknown'), 200));
                }

                $choice = $event['choices'][0] ?? [];
                if (filled($text = $choice['delta']['content'] ?? null)) {
                    yield $text;
                }
                if ($finish = $choice['finish_reason'] ?? null) {
                    $this->stopReason = match ($finish) {
                        'length' => 'max_tokens',
                        'content_filter', 'safety' => 'refusal',
                        default => 'end_turn',
                    };
                }
            }
        }

        // The connection closed without [DONE] or a finish reason: the reply was cut off on the
        // way (Gemini does this now and then). Better to say so than keep half an answer.
        if ($this->stopReason === null) {
            throw new DraftFailed("{$name} stopped before finishing its reply. Try again.");
        }
    }

    private function explain(int $status, string $body): string
    {
        $name = Ai::name();
        $detail = Str::limit((string) (json_decode($body, true)['error']['message'] ?? json_decode($body, true)[0]['error']['message'] ?? ''), 200);

        return match (true) {
            in_array($status, [401, 403]) => "{$name} rejected the API key. Check it in System Settings.",
            $status === 402 => "{$name} says the account has no credit left.",
            // The service's own words often name the replacement model, so show them.
            $status === 404 => "{$name} doesn’t know the model “".Ai::model()."”. Pick another in System Settings."
                .($detail !== '' ? " {$name} said: {$detail}" : ''),
            $status === 429 => "{$name}’s limit is reached (free tiers allow only so many requests a day). Wait a while and try again, or switch provider in System Settings.",
            $status >= 500 => "{$name} is having trouble right now. Try again in a few minutes.",
            default => "{$name} turned the request down ({$status})".($detail !== '' ? ": {$detail}" : '.'),
        };
    }
}
