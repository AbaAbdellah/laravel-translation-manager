<?php

namespace AbaAbdellah\TranslationManager\Services;

use AbaAbdellah\TranslationManager\Models\Language;
use AbaAbdellah\TranslationManager\Models\Translation;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

class TranslationFileService
{
    public function read(string $code): array
    {
        Language::validateCode($code);
        $values = [];
        foreach (File::glob(lang_path("$code/*.php")) as $file) {
            $group = (static fn ($path) => require $path)($file);
            if (! is_array($group)) {
                throw new RuntimeException("Invalid language group: $file");
            }
            $values = array_replace($values, Arr::dot($group, pathinfo($file, PATHINFO_FILENAME).'.'));
        }

        $path = lang_path("$code.json");
        if (File::exists($path)) {
            $values = array_replace($values, $this->json($path));
        }

        return array_filter($values, fn ($value) => is_string($value) && $value !== '');
    }

    private function json(string $path): array
    {
        try {
            $object = json_decode(File::get($path), flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new \JsonException("Invalid JSON in $path: ".$error->getMessage(), $error->getCode(), $error);
        }
        if (! is_object($object)) {
            throw new RuntimeException("Expected a JSON object in $path.");
        }
        foreach ($object as $value) {
            if (! is_string($value)) {
                throw new RuntimeException("Expected flat JSON strings in $path.");
            }
        }

        return (array) $object;
    }

    public function publish(): int
    {
        File::ensureDirectoryExists(lang_path());
        $dir = storage_path('app/translation-backups');
        File::ensureDirectoryExists($dir, 0700);
        $lock = fopen(lang_path('.translation-manager.lock'), 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Cannot acquire publication lock.');
        }

        $outputs = $written = [];
        try {
            foreach (Language::where('is_active', true)->get() as $language) {
                $code = $language->code;
                $path = lang_path("$code.json");
                $values = File::exists($path) ? $this->json($path) : [];
                $changed = false;
                foreach (Translation::query()->lazyById() as $row) {
                    $value = $row->getTranslation($code);
                    if ($value !== '') {
                        $values[$row->key] = $value;
                        $changed = true;
                    }
                }
                if ($changed) {
                    ksort($values);
                    $outputs[$path] = json_encode((object) $values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
                }
            }

            foreach ($outputs as $path => $json) {
                $backup = null;
                if (File::exists($path)) {
                    $backup = $dir.'/'.pathinfo($path, PATHINFO_FILENAME).'_'.now()->format('Y-m-d_His').'_'.Str::uuid().'.json';
                    if (! File::copy($path, $backup)) {
                        throw new RuntimeException("Could not back up $path.");
                    }
                }
                $written[$path] = $backup;
                File::replace($path, $json, 0644);
            }

            return count($written);
        } catch (\Throwable $error) {
            foreach ($written as $path => $backup) {
                if ($backup) {
                    File::replace($path, File::get($backup), 0644);
                } else {
                    File::delete($path);
                }
            }
            throw $error;
        } finally {
            fclose($lock);
        }
    }
}
