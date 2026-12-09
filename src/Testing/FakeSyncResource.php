<?php

declare(strict_types=1);

namespace AssemblyAI\Laravel\Testing;

use AssemblyAI\Enums\SpeechModel;
use AssemblyAI\ValueObjects\SyncTranscript;
use Psr\Http\Message\StreamInterface;

/**
 * Fake Sync Speech-to-Text resource for testing.
 */
class FakeSyncResource
{
    public function __construct(
        protected readonly AssemblyAIFake $fake,
    ) {
    }

    /**
     * Transcribe a finished recording up to 20 minutes / 256 MB (mocked).
     *
     * @param string|resource|StreamInterface $audio
     * @param array<string, mixed>|null $config
     */
    public function transcribe(
        mixed $audio,
        ?array $config = null,
        SpeechModel|string|null $model = null,
        ?string $filename = null,
    ): SyncTranscript {
        return $this->fake->recordSyncTranscription(
            audio: $audio,
            config: $config,
            model: $model,
            filename: $filename,
            live: false,
        );
    }

    /**
     * Transcribe short live audio up to 120 seconds (mocked).
     *
     * @param string|resource|StreamInterface $audio
     * @param array<string, mixed>|null $config
     */
    public function transcribeLive(
        mixed $audio,
        ?array $config = null,
        SpeechModel|string|null $model = null,
        ?string $filename = null,
    ): SyncTranscript {
        return $this->fake->recordSyncTranscription(
            audio: $audio,
            config: $config,
            model: $model,
            filename: $filename,
            live: true,
        );
    }

    /**
     * Pre-warm the HTTP connection (no-op in fake).
     */
    public function warm(): void
    {
        $this->fake->recordSyncWarm();
    }
}
