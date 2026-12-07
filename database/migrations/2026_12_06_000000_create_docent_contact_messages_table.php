<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use STS\Docent\Database\DocentMigrations;

return new class extends Migration
{
    public function up(): void
    {
        foreach (app(DocentMigrations::class)->connections('docent_contact_messages') as $connection) {
            Schema::connection($connection)->create('docent_contact_messages', function (Blueprint $table): void {
                $table->id();
                $table->string('site')->default('docs')->index();
                $table->uuid('message_id')->unique();
                $table->string('name');
                $table->string('email');
                $table->string('subject');
                $table->text('message');
                $table->json('fields')->nullable();
                $table->string('page_slug')->nullable()->index();
                $table->string('page_url', 2048)->nullable();
                $table->string('host_url', 2048)->nullable();
                $table->string('surface', 16);
                $table->string('user_type')->nullable();
                $table->string('user_id')->nullable();
                $table->string('user_agent', 512)->nullable();
                $table->timestamp('handled_at')->nullable()->index();
                $table->timestamp('created_at')->useCurrent()->index();
            });
        }
    }

    public function down(): void
    {
        foreach (app(DocentMigrations::class)->connections('docent_contact_messages') as $connection) {
            Schema::connection($connection)->dropIfExists('docent_contact_messages');
        }
    }
};
