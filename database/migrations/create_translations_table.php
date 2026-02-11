<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('translations', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique(); // e.g., 'home.welcome', 'nav.about'
            $table->json('value'); // JSON object: {"en": "Welcome", "fr": "Bienvenue", "ar": "مرحبا"}
            $table->string('scope', 50)->default('global'); // 'global', 'admin', 'auth', 'validation', etc.
            $table->timestamps();
            
            $table->index('scope');
            $table->unique(['key', 'scope']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('translations');
    }
};
