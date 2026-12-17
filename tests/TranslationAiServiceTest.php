<?php

namespace AbaAbdellah\TranslationManager\Tests;

use AbaAbdellah\TranslationManager\Services\TranslationAiService;

final class TranslationAiServiceTest extends TestCase
{
    public function test_batch_ignores_extra_keys_and_checks_placeholders(): void
    {
        config(['openai.api_key' => 'test-key']);
        $service = new class extends TranslationAiService
        {
            protected function callWithRetry(callable $fn, string $label, int $maxRetries = 2): mixed
            {
                return '{"greeting":"Bonjour :name","total":"Total","added":"Ignore me","plain":"0"}';
            }
        };

        self::assertSame(
            ['greeting' => 'Bonjour :name', 'plain' => '0'],
            $service->translateBatch(['greeting' => 'Hello :name', 'total' => 'Total: :count', 'plain' => 'Zero'], 'French'),
        );
    }
}
