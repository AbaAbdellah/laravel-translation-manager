<?php

namespace AbaAbdellah\TranslationManager\Services;

use OpenAI\Laravel\Facades\OpenAI;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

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
        return !empty(config('openai.api_key'));
    }

    // ─── Rate Limiting with Exponential Backoff ──────────────────

    public function isRateLimited(): bool
    {
        $until = Cache::get('openai_rate_limit_until');

        return is_int($until) && $until > time();
    }

    /**
     * Returns seconds remaining on the cooldown (0 if none).
     */
    public function cooldownRemaining(): int
    {
        $until = Cache::get('openai_rate_limit_until');
        if (!is_int($until)) {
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
        $consecutiveHits = (int) Cache::get('openai_rate_limit_hits', 0) + 1;
        Cache::put('openai_rate_limit_hits', $consecutiveHits, 3600);

        $cooldown = min(
            $this->baseCooldownSeconds * (2 ** ($consecutiveHits - 1)),
            $this->maxCooldownSeconds
        );

        $until = time() + (int) $cooldown;
        Cache::put('openai_rate_limit_until', $until, (int) $cooldown + 10);

        Log::warning("OpenAI rate limit hit (#{$consecutiveHits}). Cooldown: {$cooldown}s.");
    }

    /**
     * Call after a SUCCESSFUL API request to gradually reset backoff.
     */
    protected function markSuccess(): void
    {
        $hits = (int) Cache::get('openai_rate_limit_hits', 0);
        if ($hits > 0) {
            Cache::put('openai_rate_limit_hits', max(0, $hits - 1), 3600);
        }
    }

    /**
     * Completely reset the rate-limit state (e.g. from an admin button).
     */
    public function resetRateLimit(): void
    {
        Cache::forget('openai_rate_limit_until');
        Cache::forget('openai_rate_limit_hits');
        Cache::forget('openai_rate_limit_logged');
    }

    // ─── Single Translation ─────────────────────────────────────

    /**
     * Translate a single text using OpenAI with automatic retry.
     */
    public function translate(string $text, string $targetLanguage, string $context = ''): ?string
    {
        if (empty($text) || !$this->hasApiKey() || $this->isRateLimited()) {
            return null;
        }

        $contextPrompt = $context ? " Using context: '{$context}', " : ' ';

        return $this->callWithRetry(function () use ($text, $targetLanguage, $contextPrompt) {
            $result = OpenAI::chat()->create([
                'model' => config('openai.model', 'gpt-4o-mini'),
                'temperature' => 0.3,
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => "You are a professional translator.{$contextPrompt}Translate the given text to {$targetLanguage}. Maintain the exact tone and preserve Laravel placeholders (e.g., :name, :count, :value, :amount). Return ONLY the translated text, no quotes or explanations.",
                    ],
                    ['role' => 'user', 'content' => $text],
                ],
            ]);

            return trim($result->choices[0]->message->content, '"');
        }, 'Translation');
    }

    // ─── Key Guessing ───────────────────────────────────────────

    /**
     * Guess a human-readable label from a technical key.
     */
    public function guessFromKey(string $key, string $context = ''): ?string
    {
        if (!$this->hasApiKey() || $this->isRateLimited()) {
            return null;
        }

        $contextPrompt = $context ? " (Context: {$context})" : '';

        return $this->callWithRetry(function () use ($key, $contextPrompt) {
            $result = OpenAI::chat()->create([
                'model' => config('openai.model', 'gpt-4o-mini'),
                'temperature' => 0.2,
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => "You are a linguist. Convert the given technical translation key into a natural, human-readable English label{$contextPrompt}. E.g. 'nav.contact_us' -> 'Contact Us', 'auth.login' -> 'Login'. Return ONLY the label, no explanations.",
                    ],
                    ['role' => 'user', 'content' => $key],
                ],
            ]);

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
        if (empty($items) || !$this->hasApiKey() || $this->isRateLimited()) {
            return [];
        }

        // Split into sub-batches to stay within token limits
        $chunks = array_chunk($items, $this->maxBatchSize, true);
        $allTranslated = [];

        foreach ($chunks as $chunk) {
            if ($this->isRateLimited()) {
                break;
            }

            $translated = $this->translateBatchChunk($chunk, $targetLanguage, $context);
            $allTranslated = array_merge($allTranslated, $translated);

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
                'model' => config('openai.model', 'gpt-4o-mini'),
                'temperature' => 0.3,
                'response_format' => ['type' => 'json_object'],
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => "You are a professional translator.{$contextPrompt}Translate the JSON object values to {$targetLanguage}. Preserve Laravel placeholders (e.g., :name, :count). Return ONLY a valid JSON object with the same keys. Include every key. If a value cannot be translated, return the original value unchanged.",
                    ],
                    ['role' => 'user', 'content' => $json],
                ],
            ]);

            return trim($response->choices[0]->message->content ?? '');
        }, 'BatchTranslation');

        if (!is_string($result) || $result === '') {
            return [];
        }

        $decoded = json_decode($result, true);

        if (!is_array($decoded)) {
            $decoded = $this->extractJsonObject($result);
        }

        if (!is_array($decoded)) {
            return [];
        }

        // Retry individual missing keys (max 3 individual fallbacks per chunk)
        $missingKeys = array_diff_key($items, $decoded);
        $fallbackCount = 0;

        foreach ($missingKeys as $key => $source) {
            if ($fallbackCount >= 3 || $this->isRateLimited()) {
                break;
            }

            $fallback = $this->translate($source, $targetLanguage, $context . " (key: {$key})");
            if (is_string($fallback) && $fallback !== '') {
                $decoded[$key] = $fallback;
            }
            $fallbackCount++;
        }

        return $decoded;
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
        $end   = strrpos($trimmed, '}');

        if ($start === false || $end === false || $end <= $start) {
            return null;
        }

        $json    = substr($trimmed, $start, $end - $start + 1);
        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : null;
    }
}
