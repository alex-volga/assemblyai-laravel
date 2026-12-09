<?php

declare(strict_types=1);

namespace AssemblyAI\Laravel\Testing;

use AssemblyAI\Enums\SpeechModel;
use AssemblyAI\Enums\TranscriptStatus;
use AssemblyAI\Parameters\DictationParams;
use AssemblyAI\Parameters\TranscriptParams;
use AssemblyAI\ValueObjects\DictationResponse;
use AssemblyAI\ValueObjects\SyncTranscript;
use AssemblyAI\ValueObjects\Transcript;
use Closure;
use PHPUnit\Framework\Assert as PHPUnit;

/**
 * Test double for AssemblyAI client in Laravel tests.
 */
class AssemblyAIFake
{
    /**
     * @var list<array{
     *     audio: mixed,
     *     params: TranscriptParams|array<string, mixed>|null,
     *     pollInterval: ?int,
     *     timeout: ?int,
     *     result: Transcript
     * }>
     */
    protected array $transcriptions = [];

    /**
     * @var list<array{file: mixed, result: string}>
     */
    protected array $uploads = [];

    /**
     * @var list<array{
     *     audio: mixed,
     *     config: array<string, mixed>|null,
     *     model: SpeechModel|string|null,
     *     filename: ?string,
     *     live: bool,
     *     result: SyncTranscript
     * }>
     */
    protected array $syncTranscriptions = [];

    protected int $syncWarmCount = 0;

    /**
     * @var list<array{
     *     audio: mixed,
     *     params: DictationParams|array<string, mixed>|null,
     *     filename: ?string,
     *     live: bool,
     *     result: DictationResponse
     * }>
     */
    protected array $dictations = [];

    /**
     * Pre-configured queue of transcripts or callbacks to return.
     *
     * @var array<int, Transcript|Closure>
     */
    protected array $transcriptQueue = [];

    /**
     * Pre-configured queue of upload URLs or callbacks to return.
     *
     * @var array<int, string|Closure>
     */
    protected array $uploadQueue = [];

    /**
     * Pre-configured queue of SyncTranscript instances or callbacks to return.
     *
     * @var array<int, SyncTranscript|Closure>
     */
    protected array $syncQueue = [];

    /**
     * Pre-configured queue of DictationResponse instances or callbacks to return.
     *
     * @var array<int, DictationResponse|Closure>
     */
    protected array $dictationQueue = [];

    /**
     * @param array<int, Transcript|SyncTranscript|DictationResponse|Closure|string> $queue
     */
    public function __construct(array $queue = [])
    {
        foreach ($queue as $item) {
            if ($item instanceof Transcript || $item instanceof Closure) {
                $this->transcriptQueue[] = $item;
            } elseif ($item instanceof SyncTranscript) {
                $this->syncQueue[] = $item;
            } elseif ($item instanceof DictationResponse) {
                $this->dictationQueue[] = $item;
            } elseif (is_string($item)) {
                $this->uploadQueue[] = $item;
            }
        }
    }

    /**
     * Queue a mock Transcript to be returned by transcribe().
     */
    public function queueTranscript(Transcript|Closure $transcript): self
    {
        $this->transcriptQueue[] = $transcript;

        return $this;
    }

    /**
     * Queue a mock upload URL to be returned by upload().
     */
    public function queueUpload(string|Closure $url): self
    {
        $this->uploadQueue[] = $url;

        return $this;
    }

    /**
     * Queue a mock SyncTranscript to be returned by sync()->transcribe() / transcribeLive().
     */
    public function queueSyncTranscript(SyncTranscript|Closure $transcript): self
    {
        $this->syncQueue[] = $transcript;

        return $this;
    }

    /**
     * Queue a mock DictationResponse to be returned by dictation()->transcribe() / transcribeLive().
     */
    public function queueDictationResponse(DictationResponse|Closure $response): self
    {
        $this->dictationQueue[] = $response;

        return $this;
    }

    /**
     * Access the fake Sync Speech-to-Text resource.
     */
    public function sync(): FakeSyncResource
    {
        return new FakeSyncResource($this);
    }

    /**
     * Access the fake Dictation API resource.
     */
    public function dictation(): FakeDictationResource
    {
        return new FakeDictationResource($this);
    }

    /**
     * Transcribe an audio source (mocked).
     *
     * @param mixed $audio
     * @param TranscriptParams|array<string, mixed>|null $params
     * @param (callable(Transcript): void)|null $onPoll
     */
    public function transcribe(
        mixed $audio,
        TranscriptParams|array|null $params = null,
        ?int $pollInterval = null,
        ?int $timeout = null,
        ?callable $onPoll = null,
    ): Transcript {
        $result = $this->resolveNextTranscript($audio, $params);

        if ($onPoll !== null) {
            $onPoll($result);
        }

        $this->transcriptions[] = [
            'audio' => $audio,
            'params' => $params,
            'pollInterval' => $pollInterval,
            'timeout' => $timeout,
            'result' => $result,
        ];

        return $result;
    }

    /**
     * Upload an audio file or stream (mocked).
     *
     * @param mixed $file
     */
    public function upload(mixed $file): string
    {
        $result = $this->resolveNextUpload($file);

        $this->uploads[] = [
            'file' => $file,
            'result' => $result,
        ];

        return $result;
    }

    /**
     * Resolve the next Transcript from the queue or create a default completed one.
     *
     * @param mixed $audio
     * @param TranscriptParams|array<string, mixed>|null $params
     */
    protected function resolveNextTranscript(mixed $audio, TranscriptParams|array|null $params): Transcript
    {
        if (!empty($this->transcriptQueue)) {
            $next = array_shift($this->transcriptQueue);

            if ($next instanceof Closure) {
                return $next($audio, $params);
            }

            return $next;
        }

        $audioUrl = is_string($audio) ? $audio : 'https://cdn.assemblyai.com/mock-audio.mp3';

        return Transcript::fromArray([
            'id' => 'mock_transcript_' . bin2hex(random_bytes(6)),
            'status' => TranscriptStatus::Completed->value,
            'audio_url' => $audioUrl,
            'text' => 'This is a mocked AssemblyAI transcription result.',
            'confidence' => 0.98,
            'audio_duration' => 12.5,
        ]);
    }

    /**
     * Resolve the next upload URL from the queue or return a generated mock URL.
     *
     * @param mixed $file
     */
    protected function resolveNextUpload(mixed $file): string
    {
        if (!empty($this->uploadQueue)) {
            $next = array_shift($this->uploadQueue);

            if ($next instanceof Closure) {
                return $next($file);
            }

            return $next;
        }

        return 'https://cdn.assemblyai.com/upload/mock_' . bin2hex(random_bytes(8));
    }

    /**
     * Assert that a transcription was requested.
     *
     * @param (callable(mixed, TranscriptParams|array<string, mixed>|null): bool)|string|null $callback
     */
    public function assertTranscribed(callable|string|null $callback = null, ?int $expectedCount = null): void
    {
        if (is_string($callback)) {
            $url = $callback;
            $callback = fn ($audio) => $audio === $url;
        }

        $matching = $this->filterTranscriptions($callback);

        if ($expectedCount !== null) {
            PHPUnit::assertCount(
                $expectedCount,
                $matching,
                sprintf('Expected %d transcriptions matching the filter, found %d.', $expectedCount, count($matching))
            );

            return;
        }

        PHPUnit::assertTrue(
            count($matching) > 0,
            'The expected transcription was not requested.'
        );
    }

    /**
     * Assert that a transcription was not requested.
     *
     * @param (callable(mixed, TranscriptParams|array<string, mixed>|null): bool)|string|null $callback
     */
    public function assertNotTranscribed(callable|string|null $callback = null): void
    {
        if (is_string($callback)) {
            $url = $callback;
            $callback = fn ($audio) => $audio === $url;
        }

        $matching = $this->filterTranscriptions($callback);

        PHPUnit::assertCount(
            0,
            $matching,
            sprintf('Expected 0 matching transcriptions, but found %d.', count($matching))
        );
    }

    /**
     * Assert that no transcriptions were requested.
     */
    public function assertNothingTranscribed(): void
    {
        PHPUnit::assertEmpty(
            $this->transcriptions,
            sprintf('Expected no transcriptions, but %d were recorded.', count($this->transcriptions))
        );
    }

    /**
     * Assert that a file was uploaded.
     *
     * @param (callable(mixed): bool)|mixed|null $callback
     */
    public function assertUploaded(mixed $callback = null, ?int $expectedCount = null): void
    {
        if ($callback !== null && !($callback instanceof Closure)) {
            $expectedFile = $callback;
            $callback = fn ($file) => $file === $expectedFile;
        }

        $matching = $this->filterUploads($callback);

        if ($expectedCount !== null) {
            PHPUnit::assertCount(
                $expectedCount,
                $matching,
                sprintf('Expected %d uploads matching the filter, found %d.', $expectedCount, count($matching))
            );

            return;
        }

        PHPUnit::assertTrue(
            count($matching) > 0,
            'The expected file upload was not performed.'
        );
    }

    /**
     * Assert that no files were uploaded.
     */
    public function assertNothingUploaded(): void
    {
        PHPUnit::assertEmpty(
            $this->uploads,
            sprintf('Expected no file uploads, but %d were recorded.', count($this->uploads))
        );
    }

    /**
     * Record a Sync Speech-to-Text call and return the mocked SyncTranscript.
     *
     * @param mixed $audio
     * @param array<string, mixed>|null $config
     */
    public function recordSyncTranscription(
        mixed $audio,
        ?array $config = null,
        SpeechModel|string|null $model = null,
        ?string $filename = null,
        bool $live = false,
    ): SyncTranscript {
        $result = $this->resolveNextSyncTranscript($audio, $config, $model, $live);

        $this->syncTranscriptions[] = [
            'audio' => $audio,
            'config' => $config,
            'model' => $model,
            'filename' => $filename,
            'live' => $live,
            'result' => $result,
        ];

        return $result;
    }

    /**
     * Record a Sync API warm() call.
     */
    public function recordSyncWarm(): void
    {
        $this->syncWarmCount++;
    }

    /**
     * Record a Dictation API call and return the mocked DictationResponse.
     *
     * @param mixed $audio
     * @param DictationParams|array<string, mixed>|null $params
     */
    public function recordDictation(
        mixed $audio,
        DictationParams|array|null $params = null,
        ?string $filename = null,
        bool $live = false,
    ): DictationResponse {
        $result = $this->resolveNextDictationResponse($audio, $params, $live);

        $this->dictations[] = [
            'audio' => $audio,
            'params' => $params,
            'filename' => $filename,
            'live' => $live,
            'result' => $result,
        ];

        return $result;
    }

    /**
     * Resolve the next SyncTranscript from the queue or create a default one.
     *
     * @param mixed $audio
     * @param array<string, mixed>|null $config
     */
    protected function resolveNextSyncTranscript(
        mixed $audio,
        ?array $config,
        SpeechModel|string|null $model,
        bool $live,
    ): SyncTranscript {
        if (!empty($this->syncQueue)) {
            $next = array_shift($this->syncQueue);

            if ($next instanceof Closure) {
                return $next($audio, $config, $model, $live);
            }

            return $next;
        }

        return SyncTranscript::fromArray([
            'text' => 'This is a mocked AssemblyAI sync transcription result.',
            'confidence' => 0.98,
            'audio_duration_ms' => 4500,
            'session_id' => 'mock_sync_' . bin2hex(random_bytes(6)),
            'request_time_ms' => 120.5,
        ]);
    }

    /**
     * Resolve the next DictationResponse from the queue or create a default one.
     *
     * @param mixed $audio
     * @param DictationParams|array<string, mixed>|null $params
     */
    protected function resolveNextDictationResponse(
        mixed $audio,
        DictationParams|array|null $params,
        bool $live,
    ): DictationResponse {
        if (!empty($this->dictationQueue)) {
            $next = array_shift($this->dictationQueue);

            if ($next instanceof Closure) {
                return $next($audio, $params, $live);
            }

            return $next;
        }

        return DictationResponse::fromArray([
            'text' => 'This is a mocked AssemblyAI dictation result.',
            'llm_response' => 'This is a mocked AssemblyAI dictation result.',
            'confidence' => 0.98,
            'audio_duration_ms' => 3200,
        ]);
    }

    /**
     * Assert that a Sync transcription was requested.
     *
     * @param (callable(mixed, array<string, mixed>|null, SpeechModel|string|null, bool): bool)|string|null $callback
     */
    public function assertSyncTranscribed(callable|string|null $callback = null, ?int $expectedCount = null): void
    {
        if (is_string($callback)) {
            $expectedAudio = $callback;
            $callback = fn ($audio) => $audio === $expectedAudio;
        }

        $matching = $this->filterSyncTranscriptions($callback);

        if ($expectedCount !== null) {
            PHPUnit::assertCount(
                $expectedCount,
                $matching,
                sprintf('Expected %d sync transcriptions matching the filter, found %d.', $expectedCount, count($matching))
            );

            return;
        }

        PHPUnit::assertTrue(
            count($matching) > 0,
            'The expected sync transcription was not requested.'
        );
    }

    /**
     * Assert that no Sync transcriptions were requested.
     */
    public function assertNothingSyncTranscribed(): void
    {
        PHPUnit::assertEmpty(
            $this->syncTranscriptions,
            sprintf('Expected no sync transcriptions, but %d were recorded.', count($this->syncTranscriptions))
        );
    }

    /**
     * Assert that a Dictation request was performed.
     *
     * @param (callable(mixed, DictationParams|array<string, mixed>|null, bool): bool)|string|null $callback
     */
    public function assertDictated(callable|string|null $callback = null, ?int $expectedCount = null): void
    {
        if (is_string($callback)) {
            $expectedAudio = $callback;
            $callback = fn ($audio) => $audio === $expectedAudio;
        }

        $matching = $this->filterDictations($callback);

        if ($expectedCount !== null) {
            PHPUnit::assertCount(
                $expectedCount,
                $matching,
                sprintf('Expected %d dictations matching the filter, found %d.', $expectedCount, count($matching))
            );

            return;
        }

        PHPUnit::assertTrue(
            count($matching) > 0,
            'The expected dictation was not requested.'
        );
    }

    /**
     * Assert that no Dictation requests were performed.
     */
    public function assertNothingDictated(): void
    {
        PHPUnit::assertEmpty(
            $this->dictations,
            sprintf('Expected no dictations, but %d were recorded.', count($this->dictations))
        );
    }

    /**
     * Total number of recorded transcriptions.
     */
    public function recordedTranscriptionsCount(): int
    {
        return count($this->transcriptions);
    }

    /**
     * Total number of recorded uploads.
     */
    public function recordedUploadsCount(): int
    {
        return count($this->uploads);
    }

    /**
     * Total number of recorded Sync transcriptions.
     */
    public function recordedSyncTranscriptionsCount(): int
    {
        return count($this->syncTranscriptions);
    }

    /**
     * Total number of recorded Sync warm() calls.
     */
    public function recordedSyncWarmCount(): int
    {
        return $this->syncWarmCount;
    }

    /**
     * Total number of recorded Dictation requests.
     */
    public function recordedDictationsCount(): int
    {
        return count($this->dictations);
    }

    /**
     * Filter recorded Sync transcriptions by a callback.
     *
     * @param (callable(mixed, array<string, mixed>|null, SpeechModel|string|null, bool): bool)|null $callback
     * @return list<array{audio: mixed, config: array<string, mixed>|null, model: SpeechModel|string|null, filename: ?string, live: bool, result: SyncTranscript}>
     */
    protected function filterSyncTranscriptions(?callable $callback = null): array
    {
        if ($callback === null) {
            return $this->syncTranscriptions;
        }

        return array_values(array_filter(
            $this->syncTranscriptions,
            fn (array $record) => $callback($record['audio'], $record['config'], $record['model'], $record['live'])
        ));
    }

    /**
     * Filter recorded Dictation requests by a callback.
     *
     * @param (callable(mixed, DictationParams|array<string, mixed>|null, bool): bool)|null $callback
     * @return list<array{audio: mixed, params: DictationParams|array<string, mixed>|null, filename: ?string, live: bool, result: DictationResponse}>
     */
    protected function filterDictations(?callable $callback = null): array
    {
        if ($callback === null) {
            return $this->dictations;
        }

        return array_values(array_filter(
            $this->dictations,
            fn (array $record) => $callback($record['audio'], $record['params'], $record['live'])
        ));
    }

    /**
     * Filter recorded transcriptions by a callback.
     *
     * @param (callable(mixed, TranscriptParams|array<string, mixed>|null): bool)|null $callback
     * @return list<array{audio: mixed, params: mixed, pollInterval: ?int, timeout: ?int, result: Transcript}>
     */
    protected function filterTranscriptions(?callable $callback = null): array
    {
        if ($callback === null) {
            return $this->transcriptions;
        }

        return array_values(array_filter(
            $this->transcriptions,
            fn (array $record) => $callback($record['audio'], $record['params'])
        ));
    }

    /**
     * Filter recorded uploads by a callback.
     *
     * @param (callable(mixed): bool)|null $callback
     * @return list<array{file: mixed, result: string}>
     */
    protected function filterUploads(?callable $callback = null): array
    {
        if ($callback === null) {
            return $this->uploads;
        }

        return array_values(array_filter(
            $this->uploads,
            fn (array $record) => $callback($record['file'])
        ));
    }
}
