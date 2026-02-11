<?php

namespace AbaAbdellah\TranslationManager\Models;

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
        'text'  => '{}',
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
            if (empty($text[$code] ?? '')) {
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
            if (!empty($text[$code] ?? '')) {
                $hasAny = true;
            } else {
                $hasAll = false;
            }
        }

        return $hasAny && !$hasAll;
    }

    // ─── Cached stats for widgets ───────────────────────────────

    /**
     * Get translation stats per language (cached for 30 seconds).
     */
    public static function getCachedStats(): array
    {
        return Cache::remember('translation_stats', 30, function () {
            $languages = Language::where('is_active', true)->get();

            if ($languages->isEmpty()) {
                return [];
            }

            $translations = self::all(['text', 'scope']);
            $totalKeys = $translations->count();
            $userKeys = $translations->where('scope', 'user')->count();
            $systemKeys = $translations->where('scope', 'system')->count();

            $stats = [];

            foreach ($languages as $lang) {
                $translated = $translations->filter(
                    fn ($t) => !empty($t->text[$lang->code] ?? '')
                )->count();

                $userTranslated = $translations
                    ->where('scope', 'user')
                    ->filter(fn ($t) => !empty($t->text[$lang->code] ?? ''))
                    ->count();

                $pct = $totalKeys > 0 ? round(($translated / $totalKeys) * 100) : 0;

                $stats[$lang->id] = [
                    'name'             => $lang->name,
                    'code'             => $lang->code,
                    'translated'       => $translated,
                    'total'            => $totalKeys,
                    'pct'              => $pct,
                    'is_default'       => $lang->is_default,
                    'user_total'       => $userKeys,
                    'user_translated'  => $userTranslated,
                    'system_total'     => $systemKeys,
                ];
            }

            return $stats;
        });
    }
}
