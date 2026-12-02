<?php

namespace App\Support\Articles;

use Generator;

/** DraftWriter only talks to this, so the provider can be switched and tests can fake it. */
abstract class AiStream
{
    /** end_turn, max_tokens, refusal, etc. Only set once the stream has been read to the end. */
    public ?string $stopReason = null;

    abstract public function isConfigured(): bool;

    /**
     * Throws DraftFailed with an editor-facing message when the service refuses.
     *
     * @return Generator<int, string>
     */
    abstract public function stream(string $system, string $prompt): Generator;

    /** Stored with each draft. */
    public function describe(): string
    {
        return Ai::name().' · '.Ai::model();
    }
}
