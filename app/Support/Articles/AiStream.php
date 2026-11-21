<?php

namespace App\Support\Articles;

use Generator;

/**
 * One streamed request to the AI that writes drafts. DraftWriter only knows
 * this, so the provider can change in System Settings, and tests can swap in
 * canned text and never call a real service.
 */
abstract class AiStream
{
    /** Why the reply ended: end_turn, max_tokens, refusal… Set once the stream is read to the end. */
    public ?string $stopReason = null;

    abstract public function isConfigured(): bool;

    /**
     * Send the prompt and yield the reply as it is written, a few words at a time.
     * Throws DraftFailed with a message for the editor when the service says no.
     *
     * @return Generator<int, string>
     */
    abstract public function stream(string $system, string $prompt): Generator;

    /** "Gemini · gemini-2.5-flash", kept with each draft. */
    public function describe(): string
    {
        return Ai::name().' · '.Ai::model();
    }
}
