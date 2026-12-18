<?php

namespace AbaAbdellah\TranslationManager\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Translation extends Model
{
    /**
     * Key groups that belong to the 'system' scope.
     * These are Laravel framework keys (validation rules, auth messages, etc.)
     * managed via PHP lang files — hidden from translators by default.
     *
     * Add new groups here when introducing new system-level PHP lang files.
     */
    public const SYSTEM_GROUPS = ['validation', 'auth', 'passwords', 'pagination'];

    protected $fillable = [
        'key',
        'key_group',
        'scope',
        'text',
    ];

    protected $casts = [
        'text' => 'array', // {"en": "Home", "fr": "Accueil", "ar": "الرئيسية"}
    ];

    protected $attributes = [
        'scope' => 'user',
        'text' => '{}',
    ];

    // ─── Scope helpers ──────────────────────────────────────────

    /**
     * Determine the scope for a translation key based on its group.
     */
    public static function detectScope(string $key): string
    {
        $group = explode('.', $key)[0] ?? '';

        return in_array($group, self::SYSTEM_GROUPS) ? 'system' : 'user';
    }

    // ─── Per-locale accessors ───────────────────────────────────

    /**
     * Get the translation value for a specific locale.
     */
    public function getTranslation(string $locale): string
    {
        return $this->text[$locale] ?? '';
    }

    /**
     * Set the translation value for a specific locale.
     */
    public function setTranslation(string $locale, string $value): self
    {
        $text = $this->text ?? [];
        $text[$locale] = $value;
        $this->text = $text;

        return $this;
    }

    // Merge only the locales changed by this editor into the latest row.
    public function save(array $options = [])
    {
        if (! $this->exists || ! $this->isDirty('text')) {
            return parent::save($options);
        }

        return $this->getConnection()->transaction(function () use ($options) {
            $latest = $this->newQuery()->lockForUpdate()->findOrFail($this->getKey());
            $original = $this->getOriginal('text') ?? [];
            $merged = array_replace($latest->text ?? [], array_diff_assoc($this->text, $original));
            $merged = array_diff_key($merged, array_diff_key($original, $this->text));
            $this->text = $latest->text;
            $this->syncOriginalAttribute('text');
            $this->text = $merged;

            return parent::save($options);
        });
    }

    public function scopeMissingFor(Builder $query, string $locale): Builder
    {
        $path = "text->{$locale}";

        return $query->where(fn (Builder $query) => $query->whereNull($path)->orWhere($path, ''));
    }

    public function saveMissingTranslation(string $locale, string $value, ?string $sourceLocale = null): bool
    {
        return $this->getConnection()->transaction(function () use ($locale, $value, $sourceLocale) {
            $current = $this->newQuery()->whereKey($this->getKey())->lockForUpdate()->first();

            if (! $current || $current->getTranslation($locale) !== ''
                || ($sourceLocale !== null && $current->getTranslation($sourceLocale) !== $this->getTranslation($sourceLocale))) {
                return false;
            }

            return $current->setTranslation($locale, $value)->save();
        });
    }

    // ─── Static helpers for updating translations ───────────────

    /**
     * Get translation value for a key + locale.
     */
    public static function getTranslationFor(string $key, string $locale): ?string
    {
        $row = self::where('key', $key)->first();

        return $row?->getTranslation($locale);
    }

    /**
     * Update or create a translation for a key + locale.
     */
    public static function updateTranslationFor(string $key, string $locale, ?string $value): void
    {
        $group = explode('.', $key)[0] ?? 'general';

        $row = self::firstOrCreate(
            ['key' => $key],
            ['key_group' => $group, 'scope' => self::detectScope($key), 'text' => []]
        );

        $text = $row->text ?? [];
        $text[$locale] = $value ?? '';
        $row->update(['text' => $text]);
    }

    // ─── Human-readable label ───────────────────────────────────

    /**
     * Get a human-readable label for a dot-notation key.
     * e.g. 'frontend.about.bio_short' → 'About › Bio short'
     */
    public function getReadableLabel(): string
    {
        $key = $this->key;

        // Natural language keys (contain spaces) are already readable
        if (str_contains($key, ' ')) {
            return $key;
        }

        // Remove the group prefix for display (frontend.about.bio → about.bio)
        $parts = explode('.', $key);
        if (count($parts) > 1) {
            array_shift($parts); // Remove group (frontend, admin, etc.)
        }

        // Convert each part: snake_case → Title Case, join with ›
        return collect($parts)
            ->map(fn ($p) => ucfirst(str_replace('_', ' ', $p)))
            ->implode(' › ');
    }

    // ─── Translation completeness checks ────────────────────────

    /**
     * Check if this key is fully translated for all active languages.
     */
    public function isFullyTranslated(): bool
    {
        $activeCodes = Language::where('is_active', true)->pluck('code')->toArray();
        $text = $this->text ?? [];

        foreach ($activeCodes as $code) {
            if ((($text[$code] ?? '') === '')) {
                return false;
            }
        }

        return true;
    }

    /**
     * Check if this key has at least one (but not all) translations.
     */
    public function isPartiallyTranslated(): bool
    {
        $activeCodes = Language::where('is_active', true)->pluck('code')->toArray();
        $text = $this->text ?? [];

        $hasAny = false;
        $hasAll = true;

        foreach ($activeCodes as $code) {
            if (! (($text[$code] ?? '') === '')) {
                $hasAny = true;
            } else {
                $hasAll = false;
            }
        }

        return $hasAny && ! $hasAll;
    }

    // ─── Cached stats for widgets ───────────────────────────────

    /**
     * Get translation stats per language (cached for 30 seconds).
     * Uses aggregate queries instead of loading all rows into memory.
     */
    public static function statsCacheKey(): string
    {
        $id = function_exists('tenant') ? tenant()?->getTenantKey() : null;

        return $id === null ? 'translation_stats' : 'translation_stats:tenant_'.$id;
    }

    public static function getCachedStats(): array
    {
        return Cache::remember(self::statsCacheKey(), 30, function () {
            $languages = Language::where('is_active', true)->get();

            if ($languages->isEmpty()) {
                return [];
            }

            $totalKeys = self::count();
            $userKeys = self::where('scope', 'user')->count();
            $systemKeys = self::where('scope', 'system')->count();

            $stats = [];

            foreach ($languages as $lang) {
                $code = $lang->code;

                $translated = self::whereNotNull("text->{$code}")
                    ->where("text->{$code}", '!=', '')
                    ->count();

                $userTranslated = self::where('scope', 'user')
                    ->whereNotNull("text->{$code}")
                    ->where("text->{$code}", '!=', '')
                    ->count();

                $pct = $totalKeys > 0 ? round(($translated / $totalKeys) * 100) : 0;

                $stats[$lang->id] = [
                    'name' => $lang->name,
                    'code' => $code,
                    'translated' => $translated,
                    'total' => $totalKeys,
                    'pct' => $pct,
                    'is_default' => $lang->is_default,
                    'user_total' => $userKeys,
                    'user_translated' => $userTranslated,
                    'system_total' => $systemKeys,
                ];
            }

            return $stats;
        });
    }
}
