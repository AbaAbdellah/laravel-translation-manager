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
use Throwable;

class BatchTranslateMissingKeys implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 10;

    public int $timeout = 300;

    public int $backoff = 30;

    public int $lastProcessedId;

    public int $chunkSize;

    public function __construct(
        public string $localeCode,
        public string $languageName,
        ?int $chunkSize = null,
        public int $delaySeconds = 1,
        int $lastProcessedId = 0,
    ) {
        $this->chunkSize = max(1, $chunkSize ?? (int) config('translation-manager.queue.batch_size', 15));
        $this->lastProcessedId = $lastProcessedId;
        $this->onConnection(config('translation-manager.queue.connection'));
        $this->onQueue(config('translation-manager.queue.queue'));
        $this->afterCommit();
    }

    public function handle(TranslationAiService $ai): void
    {
        $default = Language::where('is_default', true)->where('is_active', true)->first();
        $target = Language::where('code', $this->localeCode)->where('is_active', true)->where('is_default', false)->first();

        if (! $default || ! $target) {
            $this->recordProgress('failed', 0, Translation::missingFor($this->localeCode)->count());

            return;
        }

        $translated = 0;
        $this->recordProgress('running', 0, Translation::missingFor($this->localeCode)->count());

        // Each attempt finds the remaining work in the database, including earlier partial batches.
        Translation::missingFor($this->localeCode)->chunkById($this->chunkSize, function ($records) use ($ai, $default, $target, &$translated) {
            if ($ai->isRateLimited()) {
                return false;
            }

            $payload = [];
            foreach ($records as $record) {
                $source = $record->getTranslation($default->code);
                $payload[$record->key] = $source === '' ? $record->key : $source;
            }

            $results = $ai->translateBatch($payload, $target->name, "Batch translate for {$target->name}");
            foreach ($records as $record) {
                $value = $results[$record->key] ?? null;
                if (is_string($value) && trim($value) !== '' && $record->saveMissingTranslation($this->localeCode, $value)) {
                    $translated++;
                    $this->lastProcessedId = $record->id;
                }
            }

            if ($ai->isRateLimited() || $ai->isTenantLimitExceeded()) {
                return false;
            }

            if ($this->delaySeconds > 0) {
                sleep($this->delaySeconds);
            }

            return true;
        });

        $remaining = Translation::missingFor($this->localeCode)->count();

        if ($remaining > 0 && $ai->isRateLimited()) {
            $this->recordProgress('waiting', $translated, $remaining);
            $this->release(max(1, $ai->cooldownRemaining()));

            return;
        }

        $status = match (true) {
            $remaining === 0 => 'done',
            $translated > 0 => 'partial',
            default => 'failed',
        };
        $this->recordProgress($status, $translated, $remaining);
    }

    protected function progressCacheKey(): string
    {
        $tenantId = function_exists('tenant') ? tenant()?->getTenantKey() : null;

        return $tenantId
            ? "batch_translate_progress:tenant_{$tenantId}:{$this->localeCode}"
            : "batch_translate_progress:{$this->localeCode}";
    }

    private function recordProgress(string $status, int $translated, int $remaining): void
    {
        Cache::put($this->progressCacheKey(), [
            'language' => $this->languageName,
            'translated' => $translated,
            'remaining' => $remaining,
            'last_id' => $this->lastProcessedId,
            'updated_at' => now()->toDateTimeString(),
            'status' => $status,
        ], 3600);
    }

    public function failed(Throwable $exception): void
    {
        $this->recordProgress('failed', 0, Translation::missingFor($this->localeCode)->count());
    }
}
