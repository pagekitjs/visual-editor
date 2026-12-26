<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('studio_documents', function (Blueprint $table): void {
            $table->string('id', 64)->primary();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('kind', 32)->default('page');
            $table->string('channel', 32)->default('web');
            $table->string('layout', 64)->default('page');
            $table->string('status', 32)->default('draft');
            $table->unsignedInteger('version')->default(1);
            $table->json('draft_content');
            $table->json('published_content')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('studio_theme_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('tenant_id', 64)->unique();
            $table->string('theme_id', 64)->default('default');
            $table->string('theme_version', 32)->default('2.0.0');
            $table->json('settings');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('studio_theme_settings');
        Schema::dropIfExists('studio_documents');
    }
};
