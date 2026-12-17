<?php

namespace AbaAbdellah\TranslationManager\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use OpenAI\Laravel\Facades\OpenAI;

class TranslationAiService
{
    /**
     * Base cooldown in seconds (doubles with each consecutive hit).
     */
    protected int $baseCooldownSeconds = 300; // 5 minutes

    /**
     * Maximum cooldown cap in seconds (10 minutes).
     */
    protected int $maxCooldownSeconds = 600;

    /**
     * Maximum items per batch request to avoid token limits.
     */
    protected int $maxBatchSize = 15;

    protected function hasApiKey(): bool
    {
        return ! empty(config('openai.api_key'));
    }

    // ─── Tenant Context ──────────────────────────────────────────

    protected function tenantId(): ?string
    {
        return function_exists('tenant') ? (tenant()?->getTenantKey() ? (string) tenant()->getTenantKey() : null) : null;
    }

    protected function rateLimitKey(string $suffix): string
    {
        $id = $this->tenantId();

        return $id ? "openai_rate_limit_{$suffix}:tenant_{$id}" : "openai_rate_limit_{$suffix}";
    }

    // ─── Per-Tenant Monthly Usage Cap ────────────────────────────

    public function isTenantLimitExceeded(): bool
    {
        $id = $this->tenantId();
        if (! $id) {
            return false;
        }

        $limit = $this->tenantMonthlyLimit();
        if ($limit !== null && $limit !== -1) {
            $used = (int) Cache::get($this->tenantMonthlyKey(), 0);
            if ($used >= $limit) {
                return true;
            }
        }

        $tokenLimit = $this->tenantMonthlyTokenLimit();
        if ($tokenLimit !== null && $tokenLimit !== -1) {
            $usedTokens = $this->tenantMonthlyTokensUsed();
            if ($usedTokens >= $tokenLimit) {
                return true;
            }
        }

        return false;
    }

    public function tenantMonthlyUsed(): int
    {
        return (int) Cache::get($this->tenantMonthlyKey(), 0);
    }

    public function tenantMonthlyTokensUsed(): int
    {
        $id = $this->tenantId();
        if (! $id) {
            return 0;
        }

        $key = $this->tenantTokenKey($id);

        return (int) $this->runInCentralCache(fn () => Cache::get($key, 0));
    }

    protected function tenantMonthlyTokenLimit(): ?int
    {
        $tenant = function_exists('tenant') ? tenant() : null;
        if (! $tenant) {
            return null;
        }

        $plan = method_exists($tenant, 'getRelationValue') ? $tenant->plan : null;
        if (! $plan) {
            return null;
        }

        $configured = config("services.openai.token_limits.{$plan->slug}");

        return $configured !== null ? (int) $configured : null;
    }

    protected function recordTenantTokens(int $tokens): void
    {
        if ($tokens <= 0) {
            return;
        }

        $id = $this->tenantId();
        if (! $id) {
            return;
        }

        $key = $this->tenantTokenKey($id);

        $this->runInCentralCache(function () use ($key, $tokens): void {
            Cache::increment($key, $tokens);
            Cache::put($key, Cache::get($key, 0), now()->addDays(35));
        });
    }

    protected function tenantTokenKey(string $tenantId): string
    {
        return "openai_tokens:{$tenantId}:".now()->format('Y-m');
    }

    protected function runInCentralCache(callable $callback): mixed
    {
        if (function_exists('tenancy') && tenancy()->initialized) {
            return tenancy()->central($callback);
        }

        return $callback();
    }

    protected function tenantMonthlyLimit(): ?int
    {
        $tenant = function_exists('tenant') ? tenant() : null;
        if (! $tenant) {
            return null;
        }

        $plan = method_exists($tenant, 'getRelationValue') ? $tenant->plan : null;
        if (! $plan) {
            return null;
        }

        // Plan seeder stores this as 'ai_translations' (-1 = unlimited)
        $limit = $plan->features['max_ai_translations_monthly']
            ?? $plan->features['ai_translations']
            ?? null;

        return $limit !== null ? (int) $limit : null;
    }

    protected function incrementTenantUsage(): void
    {
        $id = $this->tenantId();
        if (! $id) {
            return;
        }

        $key = $this->tenantMonthlyKey();
        $ttl = now()->endOfMonth()->addDays(5);

        if (Cache::has($key)) {
            Cache::increment($key);
        } else {
            Cache::put($key, 1, $ttl);
        }
    }

    protected function tenantMonthlyKey(): string
    {
        return 'tenant_ai_usage:'.($this->tenantId() ?? 'global').':'.now()->format('Y-m');
    }

    // ─── Rate Limiting with Exponential Backoff ──────────────────

    public function isRateLimited(): bool
    {
        $until = Cache::get($this->rateLimitKey('until'));

        return is_int($until) && $until > time();
    }

    /**
     * Returns seconds remaining on the cooldown (0 if none).
     */
    public function cooldownRemaining(): int
    {
        $until = Cache::get($this->rateLimitKey('until'));
        if (! is_int($until)) {
            return 0;
        }

        return max(0, $until - time());
    }

    /**
     * Mark as rate-limited with exponential backoff.
     * Each consecutive hit doubles the cooldown (30s → 60s → 120s → …).
     */
    protected function markRateLimited(): void
    {
        $hitsKey = $this->rateLimitKey('hits');
        $consecutiveHits = (int) Cache::get($hitsKey, 0) + 1;
        Cache::put($hitsKey, $consecutiveHits, 3600);

        $cooldown = min(
            $this->baseCooldownSeconds * (2 ** ($consecutiveHits - 1)),
            $this->maxCooldownSeconds
        );

        $until = time() + (int) $cooldown;
        Cache::put($this->rateLimitKey('until'), $until, (int) $cooldown + 10);

        Log::warning("OpenAI rate limit hit (#{$consecutiveHits}). Cooldown: {$cooldown}s.");
    }

    /**
     * Call after a SUCCESSFUL API request to gradually reset backoff.
     */
    protected function markSuccess(): void
    {
        $hitsKey = $this->rateLimitKey('hits');
        $hits = (int) Cache::get($hitsKey, 0);
        if ($hits > 0) {
            Cache::put($hitsKey, max(0, $hits - 1), 3600);
        }
    }

    /**
     * Completely reset the rate-limit state (e.g. from an admin button).
     */
    public function resetRateLimit(): void
    {
        Cache::forget($this->rateLimitKey('until'));
        Cache::forget($this->rateLimitKey('hits'));
        Cache::forget($this->rateLimitKey('logged'));
    }

    // ─── Single Translation ─────────────────────────────────────

    /**
     * Translate a single text using OpenAI with automatic retry.
     */
    public function translate(string $text, string $targetLanguage, string $context = ''): ?string
    {
        if (empty($text) || ! $this->hasApiKey() || $this->isRateLimited() || $this->isTenantLimitExceeded()) {
            return null;
        }

        $contextPrompt = $context ? " Using context: '{$context}', " : ' ';

        return $this->callWithRetry(function () use ($text, $targetLanguage, $contextPrompt) {
            $result = OpenAI::chat()->create([
                'model' => config('openai.model') ?? config('translation-manager.openai.model', 'gpt-4o-mini'),
                'temperature' => (float) config('translation-manager.openai.temperature', 0.3),
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => "You are a professional translator.{$contextPrompt}Translate the given text to {$targetLanguage}. Maintain the exact tone and preserve Laravel placeholders (e.g., :name, :count, :value, :amount). Return ONLY the translated text, no quotes or explanations.",
                    ],
                    ['role' => 'user', 'content' => $text],
                ],
            ]);

            $this->recordTenantTokens((int) ($result->usage->totalTokens ?? 0));

            return trim($result->choices[0]->message->content, '"');
        }, 'Translation');
    }

    // ─── Key Guessing ───────────────────────────────────────────

    /**
     * Guess a human-readable label from a technical key.
     */
    public function guessFromKey(string $key, string $context = ''): ?string
    {
        if (! $this->hasApiKey() || $this->isRateLimited() || $this->isTenantLimitExceeded()) {
            return null;
        }

        $contextPrompt = $context ? " (Context: {$context})" : '';

        return $this->callWithRetry(function () use ($key, $contextPrompt) {
            $result = OpenAI::chat()->create([
                'model' => config('openai.model') ?? config('translation-manager.openai.model', 'gpt-4o-mini'),
                'temperature' => (float) config('translation-manager.openai.temperature', 0.2),
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => "You are a linguist. Convert the given technical translation key into a natural, human-readable English label{$contextPrompt}. E.g. 'nav.contact_us' -> 'Contact Us', 'auth.login' -> 'Login'. Return ONLY the label, no explanations.",
                    ],
                    ['role' => 'user', 'content' => $key],
                ],
            ]);

            $this->recordTenantTokens((int) ($result->usage->totalTokens ?? 0));

            return trim($result->choices[0]->message->content, '"');
        }, 'GuessKey');
    }

    // ─── Batch Translation (the power method) ───────────────────

    /**
     * Translate a batch of key => value pairs in a single API call.
     * Automatically splits large payloads into safe sub-batches.
     *
     * Returns translated array keyed by the same keys.
     */
    public function translateBatch(array $items, string $targetLanguage, string $context = ''): array
    {
        if (empty($items) || ! $this->hasApiKey() || $this->isRateLimited()) {
            return [];
        }

        if ($this->isTenantLimitExceeded()) {
            Log::warning('TranslationAiService: monthly tenant limit exceeded. Skipping batch.');

            return [];
        }

        // Split into sub-batches to stay within token limits
        $chunks = array_chunk($items, $this->maxBatchSize, true);
        $allTranslated = [];

        foreach ($chunks as $chunk) {
            if ($this->isRateLimited() || $this->isTenantLimitExceeded()) {
                break;
            }

            $translated = $this->translateBatchChunk($chunk, $targetLanguage, $context);
            $allTranslated = array_merge($allTranslated, $translated);

            if (! empty($translated)) {
                $this->incrementTenantUsage();
            }

            // Small delay between sub-batches to be polite to the API
            if (count($chunks) > 1) {
                usleep(500_000); // 0.5s
            }
        }

        return $allTranslated;
    }

    /**
     * Translate a single chunk (≤ maxBatchSize items).
     */
    protected function translateBatchChunk(array $items, string $targetLanguage, string $context): array
    {
        $contextPrompt = $context ? " Using context: '{$context}', " : ' ';
        $json = json_encode($items, JSON_UNESCAPED_UNICODE);

        if ($json === false) {
            return [];
        }

        $result = $this->callWithRetry(function () use ($json, $targetLanguage, $contextPrompt) {
            $response = OpenAI::chat()->create([
                'model' => config('openai.model') ?? config('translation-manager.openai.model', 'gpt-4o-mini'),
                'temperature' => (float) config('translation-manager.openai.temperature', 0.3),
                'response_format' => ['type' => 'json_object'],
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => "You are a professional translator.{$contextPrompt}Translate the JSON object values to {$targetLanguage}. Preserve Laravel placeholders (e.g., :name, :count). Return ONLY a valid JSON object with the same keys. Include every key. If a value cannot be translated, return the original value unchanged.",
                    ],
                    ['role' => 'user', 'content' => $json],
                ],
            ]);

            $this->recordTenantTokens((int) ($response->usage->totalTokens ?? 0));

            return trim($response->choices[0]->message->content ?? '');
        }, 'BatchTranslation');

        if (! is_string($result) || $result === '') {
            return [];
        }

        $decoded = json_decode($result, true);

        if (! is_array($decoded)) {
            $decoded = $this->extractJsonObject($result);
        }

        if (! is_array($decoded)) {
            return [];
        }

        // Retry individual missing keys (max 3 individual fallbacks per chunk)
        $missingKeys = array_diff_key($items, $decoded);
        $fallbackCount = 0;

        foreach ($missingKeys as $key => $source) {
            if ($fallbackCount >= 3 || $this->isRateLimited()) {
                break;
            }

            $fallback = $this->translate($source, $targetLanguage, $context." (key: {$key})");
            if (is_string($fallback) && $fallback !== '') {
                $decoded[$key] = $fallback;
            }
            $fallbackCount++;
        }

        return array_filter(
            array_intersect_key($decoded, $items),
            function ($value, $key) use ($items) {
                if (! is_string($value) || trim($value) === '') {
                    return false;
                }

                preg_match_all('/(?<![\pL\pN:]):[a-zA-Z_][a-zA-Z0-9_]*/u', $items[$key], $source);
                preg_match_all('/(?<![\pL\pN:]):[a-zA-Z_][a-zA-Z0-9_]*/u', $value, $target);
                sort($source[0]);
                sort($target[0]);

                return $source[0] === $target[0];
            },
            ARRAY_FILTER_USE_BOTH,
        );
    }

    // ─── Retry Wrapper ──────────────────────────────────────────

    /**
     * Call a closure with automatic retry on transient failures.
     * Returns null on permanent failure / rate-limit.
     */
    protected function callWithRetry(callable $fn, string $label, int $maxRetries = 2): mixed
    {
        $attempts = 0;

        while ($attempts <= $maxRetries) {
            try {
                $result = $fn();
                $this->markSuccess();

                return $result;
            } catch (\Exception $e) {
                $message = $e->getMessage();

                // Rate-limit → mark and bail immediately
                if (stripos($message, 'rate limit') !== false || stripos($message, '429') !== false) {
                    $this->markRateLimited();

                    return null;
                }

                // Transient server error → retry after short sleep
                if (stripos($message, '500') !== false || stripos($message, '503') !== false || stripos($message, 'timeout') !== false) {
                    $attempts++;
                    if ($attempts <= $maxRetries) {
                        sleep(2 ** $attempts); // 2s, 4s

                        continue;
                    }
                }

                Log::error("AI {$label} Error (attempt {$attempts}): {$message}");

                return null;
            }
        }

        return null;
    }

    // ─── Helpers ─────────────────────────────────────────────────

    /**
     * Extract a JSON object from a response that may include code fences or extra text.
     */
    protected function extractJsonObject(string $content): ?array
    {
        $trimmed = trim($content);

        if (str_starts_with($trimmed, '```')) {
            $trimmed = preg_replace('/^```(?:json)?\s*/i', '', $trimmed);
            $trimmed = preg_replace('/\s*```$/', '', $trimmed);
        }

        $start = strpos($trimmed, '{');
        $end = strrpos($trimmed, '}');

        if ($start === false || $end === false || $end <= $start) {
            return null;
        }

        $json = substr($trimmed, $start, $end - $start + 1);
        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : null;
    }
}
