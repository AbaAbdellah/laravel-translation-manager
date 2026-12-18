<?php

namespace AbaAbdellah\TranslationManager\Jobs;

use AbaAbdellah\TranslationManager\Models\Language;
use AbaAbdellah\TranslationManager\Models\Translation;
use AbaAbdellah\TranslationManager\Services\TranslationAiService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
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

    public ?array $recordIds = null;

    public ?string $tenantKey = null;

    public int $lastProcessedId;

    public int $chunkSize;

    public function __construct(
        public string $localeCode,
        public string $languageName,
        ?int $chunkSize = null,
        public int $delaySeconds = 1,
        int $lastProcessedId = 0,
        ?array $recordIds = null,
    ) {
        $this->recordIds = $recordIds;
        $this->tenantKey = $this->currentTenant();
        $this->chunkSize = min(15, max(1, $chunkSize ?? (int) config('translation-manager.queue.batch_size', 15)));
        $this->lastProcessedId = $lastProcessedId;
        $this->onConnection(config('translation-manager.queue.connection'));
        $this->onQueue(config('translation-manager.queue.queue'));
        $this->afterCommit();
    }

    private function currentTenant(): ?string
    {
        $id = function_exists('tenant') ? tenant()?->getTenantKey() : null;

        return $id === null ? null : (string) $id;
    }

    private function missing(): Builder
    {
        $query = Translation::missingFor($this->localeCode);

        return $this->recordIds === null ? $query : $query->whereKey($this->recordIds);
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping($this->progressCacheKey()))->releaseAfter(45)->expireAfter(330)];
    }

    public function handle(TranslationAiService $ai): void
    {
        Language::validateCode($this->localeCode);
        if ($this->currentTenant() !== $this->tenantKey) {
            $this->fail(new \RuntimeException('Translation worker tenant mismatch.'));

            return;
        }

        if (! config('openai.api_key')) {
            $this->recordProgress('failed', 0, $this->missing()->count());
            $this->fail(new \RuntimeException('Missing OpenAI credentials.'));

            return;
        }

        $default = Language::where('is_default', true)->where('is_active', true)->first();
        $target = Language::where('code', $this->localeCode)->where('is_active', true)->where('is_default', false)->first();

        if (! $default || ! $target) {
            $this->recordProgress('failed', 0, $this->missing()->count());

            return;
        }

        $async = config('queue.connections.'.($this->connection ?: config('queue.default')).'.driver') !== 'sync';
        $deadline = $async ? microtime(true) + 150 : INF;
        $paused = false;
        $translated = 0;
        $this->recordProgress('running', 0, $this->missing()->count());

        // Each attempt finds the remaining work in the database, including earlier partial batches.
        $this->missing()->chunkById($this->chunkSize, function ($records) use ($ai, $default, $target, &$translated, $deadline, &$paused) {
            if ($ai->isRateLimited()) {
                return false;
            }
            if (microtime(true) > $deadline) {
                $paused = true;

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
                if (is_string($value) && trim($value) !== '' && $record->saveMissingTranslation($this->localeCode, $value, $default->code)) {
                    $translated++;
                    $this->lastProcessedId = $record->id;
                }
            }

            if ($ai->isRateLimited() || $ai->isTenantLimitExceeded()) {
                return false;
            }

            if ($this->delaySeconds > 0 && config('translation-manager.rate_limit.enabled', true)) {
                $delay = $this->delaySeconds === 1
                    ? (int) config('translation-manager.rate_limit.delay_between_requests', 1000)
                    : $this->delaySeconds * 1000;
                usleep(min(30000, max(0, $delay)) * 1000);
            }

            return true;
        });

        $remaining = $this->missing()->count();

        if ($remaining > 0 && $ai->isRateLimited()) {
            $this->recordProgress('waiting', $translated, $remaining);
            $this->release(max(1, $ai->cooldownRemaining()));

            return;
        }

        if ($remaining && $paused && $translated) {
            $this->recordProgress('waiting', $translated, $remaining);
            self::dispatch($this->localeCode, $target->name, $this->chunkSize, $this->delaySeconds, 0, $this->recordIds)
                ->onConnection($this->connection)->onQueue($this->queue)->delay(2);

            return;
        }

        $status = match (true) {
            $remaining === 0 => 'done',
            $translated > 0 => 'partial',
            default => 'failed',
        };
        $this->recordProgress($status, $translated, $remaining);
        if ($status === 'failed' && $this->job && ! $ai->isTenantLimitExceeded()) {
            $this->fail(new \RuntimeException('No usable translations returned.'));
        }
    }

    protected function progressCacheKey(): string
    {
        $tenantId = $this->tenantKey;

        return $tenantId !== null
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
        if ($this->currentTenant() !== $this->tenantKey) {
            return;
        }

        $this->recordProgress('failed', 0, $this->missing()->count());
    }
}
