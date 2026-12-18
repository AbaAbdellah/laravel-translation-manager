<?php

namespace AbaAbdellah\TranslationManager\Models;

use Illuminate\Database\Eloquent\Model;

class Language extends Model
{
    public static function validateCode(string $code): string
    {
        if (! preg_match('/\A[a-zA-Z]{2,8}(?:[-_][a-zA-Z0-9]{1,8})*\z/', $code) || strlen($code) > 10) {
            throw new \InvalidArgumentException('Invalid language code.');
        }

        return $code;
    }

    protected static function booted(): void
    {
        static::saving(fn (self $language) => self::validateCode($language->code));
        static::retrieved(fn (self $language) => isset($language->code) ? self::validateCode($language->code) : null);
    }

    protected $fillable = [
        'name',
        'code',
        'flag',
        'is_active',
        'is_default',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_default' => 'boolean',
    ];
}
