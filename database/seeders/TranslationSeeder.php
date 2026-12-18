<?php

namespace AbaAbdellah\TranslationManager\Database\Seeders;

use AbaAbdellah\TranslationManager\Services\TranslationScannerService;
use Illuminate\Database\Seeder;

class TranslationSeeder extends Seeder
{
    public function run(): void
    {
        app(TranslationScannerService::class)->hydrate(all: true);
    }
}
