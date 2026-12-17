<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('languages', 'is_default')) {
            Schema::table('languages', function (Blueprint $table) {
                $table->boolean('is_default')->default(false);
            });
        }

        if (! Schema::hasColumn('translations', 'text')) {
            Schema::table('translations', function (Blueprint $table) {
                $table->renameColumn('value', 'text');
            });
        }

        if (! Schema::hasColumn('translations', 'key_group')) {
            Schema::table('translations', function (Blueprint $table) {
                $table->string('key_group')->nullable();
            });
        }

        DB::table('translations')
            ->where(fn ($query) => $query->whereNull('key_group')->orWhere('scope', 'global'))
            ->chunkById(200, function ($translations) {
                foreach ($translations as $translation) {
                    $group = explode('.', $translation->key, 2)[0];
                    $system = in_array($group, ['validation', 'auth', 'passwords', 'pagination'], true);

                    DB::table('translations')->where('id', $translation->id)->update([
                        'key_group' => $translation->key_group ?? $group,
                        'scope' => $translation->scope === 'global'
                            ? ($system ? 'system' : 'user')
                            : $translation->scope,
                    ]);
                }
            });
    }

    public function down(): void
    {
        // Keep the data and columns, which may predate this migration on existing installations.
    }
};
