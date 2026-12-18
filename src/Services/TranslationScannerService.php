<?php

namespace AbaAbdellah\TranslationManager\Services;

use AbaAbdellah\TranslationManager\Jobs\BatchTranslateMissingKeys;
use AbaAbdellah\TranslationManager\Models\Language;
use AbaAbdellah\TranslationManager\Models\Translation;
use Illuminate\Support\Facades\Cache;
use LogicException;
use Symfony\Component\Finder\Finder;

class TranslationScannerService
{
    public function scanAndSync(bool $clean = false, bool $autoTranslate = false, bool $mergeLangFiles = true): int
    {
        $default = Language::where('is_default', true)->where('is_active', true)->first();
        if ($clean && ($autoTranslate || ! $default)) {
            throw new LogicException('Clean scan requires an active default and no AI.');
        }

        if ($autoTranslate && ! config('openai.api_key')) {
            throw new LogicException('Configure OPENAI_API_KEY before translating.');
        }

        $entries = $mergeLangFiles ? $this->entries(Language::all()) : [];
        $keys = $default ? $this->findKeysInCode() : [];
        foreach ($keys as $key) {
            $entries[$key][$default->code] ??= $key;
        }
        if ($clean && ! $entries) {
            throw new LogicException('Refusing to rebuild an empty catalog.');
        }

        $count = $this->merge($entries, clean: $clean, keys: $keys);
        if ($autoTranslate && $default) {
            foreach (Language::where('is_active', true)->where('is_default', false)->get() as $target) {
                BatchTranslateMissingKeys::dispatch($target->code, $target->name);
            }
        }

        return $count;
    }

    public function hydrate(bool $force = false, ?Language $language = null, bool $all = false): void
    {
        $languages = $language ? [$language] : ($all ? Language::all() : Language::where('is_active', true)->get());
        $this->merge($this->entries($languages), $force, existingOnly: $language !== null);
    }

    private function entries(iterable $languages): array
    {
        $entries = [];
        foreach ($languages as $language) {
            foreach (app(TranslationFileService::class)->read($language->code) as $key => $value) {
                $entries[$key][$language->code] = $value;
            }
        }

        return $entries;
    }

    private function merge(array $entries, bool $force = false, bool $clean = false, array $keys = [], bool $existingOnly = false): int
    {
        $connection = (new Translation)->getConnection();
        $count = $connection->transaction(function () use ($entries, $force, $clean, $keys, $existingOnly) {
            if ($clean) {
                Translation::query()->delete();
            }
            $source = array_flip($keys);
            $created = 0;
            foreach (array_chunk($entries, 100, true) as $batch) {
                $rows = Translation::whereIn('key', array_map('strval', array_keys($batch)))->orderBy('id')->lockForUpdate()->get()->keyBy('key');
                $new = [];
                foreach ($batch as $key => $values) {
                    $key = (string) $key;
                    if ($row = $rows->get($key)) {
                        foreach ($values as $code => $value) {
                            if ($force || $row->getTranslation($code) === '') {
                                $row->setTranslation($code, $value);
                            }
                        }
                        if ($row->isDirty('text')) {
                            $row->saveQuietly();
                        }
                    } elseif (! $existingOnly) {
                        $new[] = [
                            'key' => $key,
                            'key_group' => explode('.', $key, 2)[0],
                            'scope' => Translation::detectScope($key),
                            'text' => json_encode($values, JSON_THROW_ON_ERROR),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ];
                        $created += (int) isset($source[$key]);
                    }
                }
                if ($new) {
                    Translation::insert($new);
                }
            }

            return $created;
        });
        Cache::forget(Translation::statsCacheKey());
        foreach (Language::where('is_active', true)->pluck('code') as $code) {
            Cache::forget('translations_'.$code);
        }

        return $count;
    }

    protected function findKeysInCode(): array
    {
        $paths = [];
        $root = realpath(base_path()).DIRECTORY_SEPARATOR;
        foreach (config('translation-manager.scanner.paths', []) as $dir) {
            $path = realpath(base_path($dir));
            if ($path && is_dir($path) && str_starts_with($path.DIRECTORY_SEPARATOR, $root)) {
                $paths[] = $path;
            }
        }
        if (! $paths) {
            return [];
        }

        $patterns = config('translation-manager.scanner.patterns', []);
        $patterns[] = <<<'REGEX'
~(?:\b(?:__|trans|trans_choice|Lang::get)|@(?:lang|choice)|\$t)\s*\(\s*(?|'( (?:\\.|[^'\\\r\n])+ )'|"( (?:\\.|[^"\\\r\n])+ )")\s*[,)]~ux
REGEX;
        $finder = (new Finder)->in($paths)->files()->name('*.{php,vue,ts,js}')
            ->exclude(['node_modules', 'vendor', 'public', 'storage', 'build']);
        $keys = [];
        foreach ($finder as $file) {
            if ($file->isLink()) {
                continue;
            }
            $content = $file->getContents();
            if ($file->getExtension() === 'php') {
                $content = implode('', array_map(static function ($token) {
                    if (! is_array($token)) {
                        return $token;
                    }

                    return in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? ' ' : $token[1];
                }, token_get_all($content)));
                $content = preg_replace('/\{\{--.*?--\}\}/s', '', $content);
            }
            foreach ($patterns as $pattern) {
                if (preg_match_all($pattern, $content, $matches) === false) {
                    throw new LogicException('Failed to scan '.$file->getPathname());
                }
                foreach ($matches[1] ?? [] as $key) {
                    $key = str_replace(["\\'", '\\"'], ["'", '"'], $key);
                    if ($key !== '' && mb_strlen($key) <= 255 && ! str_contains($key, '$')
                        && ! in_array(explode('.', $key)[0], ['config', 'layouts'], true)) {
                        $keys[$key] = $key;
                    }
                }
            }
        }

        return array_values($keys);
    }
}
