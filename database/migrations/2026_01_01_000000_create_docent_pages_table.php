<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use STS\Docent\Database\DocentMigrations;

/**
 * The database store for Docent pages. `php artisan migrate` creates it once
 * a site turns on `docent.database.enabled`. Author columns carry no foreign
 * keys — Docent stays host-agnostic about the users table.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (app(DocentMigrations::class)->connections('docent_pages') as $connection) {
            Schema::connection($connection)->create('docent_pages', function (Blueprint $table): void {
                $table->id();
                $table->string('site')->default('docs');
                $table->string('slug');
                $table->string('title');
                $table->longText('content');
                $table->string('format')->default('markdown');
                $table->json('front_matter')->nullable();
                $table->unsignedBigInteger('published_revision_id')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->unique(['site', 'slug']);
            });
        }
    }

    public function down(): void
    {
        foreach (app(DocentMigrations::class)->connections('docent_pages') as $connection) {
            Schema::connection($connection)->dropIfExists('docent_pages');
        }
    }
};
