<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use STS\Docent\Database\DocentMigrations;

return new class extends Migration
{
    public function up(): void
    {
        app(DocentMigrations::class)->create('docent_ai_questions', function (Blueprint $table): void {
            $table->id();
            $table->string('site')->default('docs')->index();
            $table->string('question', 500);
            $table->string('status', 20);
            $table->string('thumbs', 4)->nullable();
            $table->string('viewer_class', 32);
            $table->char('answer_hash', 64)->nullable()->index();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        app(DocentMigrations::class)->drop('docent_ai_questions');
    }
};
