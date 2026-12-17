<?php

namespace AbaAbdellah\TranslationManager\Jobs;

use AbaAbdellah\TranslationManager\Models\Language;
use AbaAbdellah\TranslationManager\Models\Translation;
use AbaAbdellah\TranslationManager\Services\TranslationAiService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class BatchTranslateMissingKeys implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * Generous retries — rate-limit releases don't count against this.
     */
    public int $tries = 10;

    /**
     * Allow up to 5 minutes per attempt (large batches + API latency).
     */
    public int $timeout = 300;

    /**
     * Back off between attempts: 30s, 60s, 120s, …
     */
    public int $backoff = 30;

    /**
     * Track the last processed translation ID so we can
     * resume where we left off (instead of re-processing everything).
     */
    public int $lastProcessedId = 0;

    public function __construct(
        public string $localeCode,
        public string $languageName,
        public int $chunkSize = 15,
        public int $delaySeconds = 1,
        int $lastProcessedId = 0,
    ) {
        $this->lastProcessedId = $lastProcessedId;
    }

    // ─── Cache key helpers for live progress tracking ───────────

    protected function progressCacheKey(): string
    {
        $tenantId = function_exists('tenant') ? tenant()?->getTenantKey() : null;

        return $tenantId
            ? "batch_translate_progress:tenant_{$tenantId}:{$this->localeCode}"
            : "batch_translate_progress:{$this->localeCode}";
    }

    protected function updateProgress(int $translated, int $remaining): void
    {
        Cache::put($this->progressCacheKey(), [
            'language' => $this->languageName,
            'translated' => $translated,
            'remaining' => $remaining,
            'last_id' => $this->lastProcessedId,
            'updated_at' => now()->toDateTimeString(),
            'status' => 'running',
        ], 3600);
    }

    protected function markProgressDone(int $totalTranslated): void
    {
        Cache::put($this->progressCacheKey(), [
            'language' => $this->languageName,
            'translated' => $totalTranslated,
            'remaining' => 0,
            'last_id' => $this->lastProcessedId,
            'updated_at' => now()->toDateTimeString(),
            'status' => 'done',
        ], 300);
    }

    // ─── Main handler ───────────────────────────────────────────

    public function handle(TranslationAiService $ai): void
    {
        $defaultLang = Language::where('is_default', true)->first();
        if (! $defaultLang || $this->localeCode === $defaultLang->code) {
            return;
        }

        // If rate-limited, release back to queue with cooldown delay
        if ($ai->isRateLimited()) {
            $delay = max($ai->cooldownRemaining(), 3000);
            $this->release($delay);

            return;
        }

        $totalTranslated = 0;

        // Find translations missing this locale
        $missingQuery = $this->missingTranslationsQuery();
        $totalRemaining = (clone $missingQuery)->count();

        if ($totalRemaining === 0) {
            $this->markProgressDone(0);
            Log::info("BatchTranslate [{$this->languageName}]: already complete.");

            return;
        }

        $this->updateProgress(0, $totalRemaining);
        $defaultCode = $defaultLang->code;

        $missingQuery->orderBy('id')
            ->chunk($this->chunkSize, function ($translations) use ($ai, $defaultCode, &$totalTranslated, &$totalRemaining) {
                // Check rate limit before each chunk
                if ($ai->isRateLimited()) {
                    $this->reDispatchFromCurrentPosition($ai);

                    return false; // stop chunking
                }

                $payload = [];
                foreach ($translations as $translation) {
                    $source = $translation->getTranslation($defaultCode);
                    if (empty($source)) {
                        $source = $translation->key;
                    }
                    $payload[$translation->key] = $source;
                    $this->lastProcessedId = $translation->id;
                }

                if (empty($payload)) {
                    return true; // continue to next chunk
                }

                $context = "Batch translate for {$this->languageName}";
                $translated = $ai->translateBatch($payload, $this->languageName, $context);

                if (empty($translated) && $ai->isRateLimited()) {
                    $this->reDispatchFromCurrentPosition($ai);

                    return false;
                }

                $savedCount = 0;
                foreach ($translated as $key => $value) {
                    if (! is_string($value) || $value === '') {
                        continue;
                    }

                    Translation::updateTranslationFor($key, $this->localeCode, $value);
                    $savedCount++;
                }

                $totalTranslated += $savedCount;
                $totalRemaining = max(0, $totalRemaining - $savedCount);
                $this->updateProgress($totalTranslated, $totalRemaining);

                // Polite delay between chunks
                if ($this->delaySeconds > 0) {
                    sleep($this->delaySeconds);
                }

                return true; // continue
            });

        // Mark done if we finished without rate limit
        if (! $ai->isRateLimited()) {
            $this->markProgressDone($totalTranslated);
            Log::info("BatchTranslate [{$this->languageName}]: completed — {$totalTranslated} keys translated.");
        }
    }

    /**
     * Re-dispatch continuation job from current position.
     */
    protected function reDispatchFromCurrentPosition(TranslationAiService $ai): void
    {
        $delay = max($ai->cooldownRemaining(), 30);

        dispatch(new self(
            localeCode: $this->localeCode,
            languageName: $this->languageName,
            chunkSize: $this->chunkSize,
            delaySeconds: $this->delaySeconds,
            lastProcessedId: $this->lastProcessedId,
        ))->delay(now()->addSeconds($delay));

        Log::info("BatchTranslate [{$this->languageName}]: rate-limited, re-dispatched after {$delay}s (resume from ID {$this->lastProcessedId}).");
    }

    // ─── Query ──────────────────────────────────────────────────

    /**
     * Find translation rows where text->{locale} is empty/null.
     * With JSON column, no self-join needed — simple single-table query.
     */
    protected function missingTranslationsQuery()
    {
        $query = Translation::where(function ($q) {
            $q->whereNull("text->{$this->localeCode}")
                ->orWhere("text->{$this->localeCode}", '=', '');
        });

        // Resume from last processed position
        if ($this->lastProcessedId > 0) {
            $query->where('id', '>', $this->lastProcessedId);
        }

        return $query;
    }

    /**
     * If the job truly fails (all retries exhausted), log it.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error("BatchTranslate [{$this->languageName}] FAILED permanently: {$exception->getMessage()}");

        Cache::put($this->progressCacheKey(), [
            'language' => $this->languageName,
            'translated' => 0,
            'remaining' => -1,
            'last_id' => $this->lastProcessedId,
            'updated_at' => now()->toDateTimeString(),
            'status' => 'failed',
        ], 3600);
    }
}
