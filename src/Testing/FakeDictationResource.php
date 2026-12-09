<?php

declare(strict_types=1);

namespace AssemblyAI\Laravel\Testing;

use AssemblyAI\Parameters\DictationParams;
use AssemblyAI\ValueObjects\DictationResponse;
use Psr\Http\Message\StreamInterface;

/**
 * Fake Dictation API resource for testing.
 */
class FakeDictationResource
{
    public function __construct(
        protected readonly AssemblyAIFake $fake,
    ) {
    }

    /**
     * Transcribe and clean up a finished recording up to 20 minutes (mocked).
     *
     * @param string|resource|StreamInterface $audio
     * @param DictationParams|array<string, mixed>|null $params
     */
    public function transcribe(
        mixed $audio,
        DictationParams|array|null $params = null,
        ?string $filename = null,
    ): DictationResponse {
        return $this->fake->recordDictation(
            audio: $audio,
            params: $params,
            filename: $filename,
            live: false,
        );
    }

    /**
     * Transcribe and clean up live spoken audio up to 120 seconds (mocked).
     *
     * @param string|resource|StreamInterface $audio
     * @param DictationParams|array<string, mixed>|null $params
     */
    public function transcribeLive(
        mixed $audio,
        DictationParams|array|null $params = null,
        ?string $filename = null,
    ): DictationResponse {
        return $this->fake->recordDictation(
            audio: $audio,
            params: $params,
            filename: $filename,
            live: true,
        );
    }
}
