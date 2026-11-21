<?php

namespace App\Support\Articles;

use Anthropic\Beta\Messages\BetaRawContentBlockDeltaEvent;
use Anthropic\Beta\Messages\BetaRawMessageDeltaEvent;
use Anthropic\Beta\Messages\BetaTextDelta;
use Anthropic\Client;
use Generator;

/** Drafts written by Claude, through the official Anthropic SDK. */
class ClaudeStream extends AiStream
{
    public function isConfigured(): bool
    {
        return filled(Ai::key('anthropic'));
    }

    public function stream(string $system, string $prompt): Generator
    {
        if (! class_exists(Client::class)) {
            throw new DraftFailed('The Claude library isn’t installed on the server yet. Whoever deploys the site needs to run “composer install”.');
        }

        $client = new Client(apiKey: Ai::key('anthropic'));

        // Streaming, because a full article takes a couple of minutes and a plain
        // request that long gets cut off by timeouts along the way.
        $stream = $client->beta->messages->createStream(
            maxTokens: 32000,
            messages: [['role' => 'user', 'content' => $prompt]],
            model: Ai::model(),
            system: $system,
            thinking: ['type' => 'adaptive'],
            outputConfig: ['effort' => 'high'],
            // If the model declines a request, Anthropic retries it once on a fallback model.
            fallbacks: 'default',
            betas: ['server-side-fallback-2026-07-01'],
        );

        foreach ($stream as $event) {
            if ($event instanceof BetaRawContentBlockDeltaEvent && $event->delta instanceof BetaTextDelta) {
                yield $event->delta->text;
            } elseif ($event instanceof BetaRawMessageDeltaEvent) {
                $this->stopReason = $event->delta->stopReason;
            }
        }
    }
}
