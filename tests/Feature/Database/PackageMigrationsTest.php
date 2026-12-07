<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use STS\Docent\Database\DocentMigrations;

/** @return list<string> The table names behind the package migrations the app would run. */
function docentTablesToMigrate(): array
{
    return array_map(
        static fn (string $file): string => (string) preg_replace('/^.*_create_(\w+)_table\.php$/', '$1', $file),
        app(DocentMigrations::class)->files(),
    );
}

/** A migrator resolved after the config changed, as `php artisan migrate` would see it. */
function freshMigrator(): Migrator
{
    app()->forgetInstance('migrator');

    return app('migrator');
}

it('runs no Docent migrations for an app that uses none of its tables', function () {
    expect(docentTablesToMigrate())->toBe([])
        ->and(freshMigrator()->paths())->toBe([]);
});

it('runs each table’s migration once a site turns on the feature that uses it', function () {
    config(['docent.insights.enabled' => true]);
    expect(docentTablesToMigrate())->toBe(['docent_insight_events']);

    config(['docent.ai.enabled' => true]);
    expect(docentTablesToMigrate())->toBe(['docent_ai_questions', 'docent_insight_events']);

    config(['docent.ai.log_questions' => false, 'docent.insights.enabled' => false, 'docent.database.enabled' => true]);
    expect(docentTablesToMigrate())->toBe(['docent_pages', 'docent_page_revisions', 'docent_ai_questions', 'docent_insight_events']);

    config(['docent.contact.inbox.enabled' => true]);
    expect(docentTablesToMigrate())->toContain('docent_contact_messages')->toHaveCount(5);
});

it('counts a feature turned on for one site only', function () {
    config(['docent.sites.help' => ['filesystem' => ['path' => __DIR__], 'insights' => ['enabled' => true]]]);

    expect(docentTablesToMigrate())->toBe(['docent_insight_events']);
});

it('skips the inbox table until the inbox is on, even with the database on', function () {
    config(['docent.database.enabled' => true]);

    expect(docentTablesToMigrate())->not->toContain('docent_contact_messages');
});

it('runs nothing when the app manages the tables itself', function () {
    config(['docent.database.enabled' => true, 'docent.database.migrations' => false]);

    expect(docentTablesToMigrate())->toBe([])
        ->and(freshMigrator()->paths())->toBe([]);
});

it('lets a published copy replace the package’s migration', function () {
    config(['docent.database.enabled' => true, 'docent.contact.inbox.enabled' => true]);
    $published = database_path('migrations/2025_03_04_101010_create_docent_pages_table.php');
    File::ensureDirectoryExists(dirname($published));
    File::put($published, '<?php');

    try {
        expect(docentTablesToMigrate())->not->toContain('docent_pages')->toContain('docent_page_revisions', 'docent_contact_messages');
    } finally {
        File::delete($published);
    }
});

it('runs nothing again for an app that published every migration earlier', function () {
    config(['docent.database.enabled' => true, 'docent.contact.inbox.enabled' => true]);
    $published = [];

    foreach (File::glob(dirname(__DIR__, 3).'/database/migrations/*.php') as $file) {
        $published[] = $copy = database_path('migrations/2025_03_04_101010_'.preg_replace('/^\d{4}_\d{2}_\d{2}_\d{6}_/', '', basename($file)));
        File::ensureDirectoryExists(dirname($copy));
        File::copy($file, $copy);
    }

    try {
        expect(freshMigrator()->paths())->toBe([]);
    } finally {
        File::delete($published);
    }
});

it('hands the migrator the tables a site needs', function () {
    config(['docent.database.enabled' => true]);

    expect(array_map('basename', freshMigrator()->paths()))->toBe([
        '2026_01_01_000000_create_docent_pages_table.php',
        '2026_01_01_000001_create_docent_page_revisions_table.php',
        '2026_01_01_000002_create_docent_ai_questions_table.php',
        '2026_01_01_000003_create_docent_insight_events_table.php',
    ]);
});

it('creates the inbox table on the next migrate after the inbox is turned on', function () {
    Schema::drop('docent_contact_messages');
    DB::table('migrations')->where('migration', '2026_12_06_000000_create_docent_contact_messages_table')->delete();
    config(['docent.database.enabled' => true]);

    $migrator = freshMigrator();
    $migrator->run($migrator->paths());
    expect(Schema::hasTable('docent_contact_messages'))->toBeFalse();

    config(['docent.contact.inbox.enabled' => true]);

    $migrator = freshMigrator();
    $migrator->run($migrator->paths());
    expect(Schema::hasTable('docent_contact_messages'))->toBeTrue();
});

it('creates a table on every connection a site using it reads from', function () {
    config([
        'database.connections.docent_alt' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        'docent.database.enabled' => true,
        'docent.sites.help' => ['filesystem' => ['path' => __DIR__], 'database' => ['connection' => 'docent_alt']],
        'docent.sites.team' => ['filesystem' => ['path' => __DIR__], 'database' => ['connection' => config('database.default')]],
    ]);

    expect(app(DocentMigrations::class)->connections('docent_pages'))->toBe([null, 'docent_alt']);
});

it('falls back to the shared connection for a published copy no site needs', function () {
    config([
        'database.connections.docent_alt' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        'docent.database.connection' => 'docent_alt',
    ]);

    expect(app(DocentMigrations::class)->connections('docent_pages'))->toBe(['docent_alt']);
});

it('leaves tables alone that exist without a migration record, keeping their rows', function () {
    config(['docent.database.enabled' => true, 'docent.contact.inbox.enabled' => true]);
    DB::table('docent_insight_events')->insert(['event_id' => 'e1', 'category' => 'pages', 'event' => 'viewed', 'surface' => 'reader']);
    DB::table('migrations')->where('migration', 'like', '%_create_docent_%')->delete();

    $migrator = freshMigrator();
    $migrator->run($migrator->paths());

    expect(DB::table('docent_insight_events')->count())->toBe(1)
        ->and(DB::table('migrations')->where('migration', 'like', '%_create_docent_%')->count())->toBe(5);
});

it('finds a published copy in another migration folder or file the app registered', function () {
    config(['docent.database.enabled' => true]);
    $directory = sys_get_temp_dir().'/docent-published-'.uniqid();
    File::ensureDirectoryExists($directory);
    File::put($file = $directory.'/2025_03_04_101010_create_docent_pages_table.php', '<?php');

    try {
        $tables = static fn (array $paths): array => array_map(
            static fn (string $path): string => (string) preg_replace('/^.*_create_(\w+)_table\.php$/', '$1', $path),
            app(DocentMigrations::class)->files($paths),
        );

        expect($tables([$directory]))->not->toContain('docent_pages')->toContain('docent_page_revisions')
            ->and($tables([$file]))->not->toContain('docent_pages')->toContain('docent_page_revisions');
    } finally {
        File::deleteDirectory($directory);
    }
});

it('creates every table on a connection a site moved to, as the README shows', function () {
    config([
        'database.connections.docent_alt' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        'docent.database.enabled' => true,
        'docent.sites.docs.database.connection' => 'docent_alt',
    ]);

    $this->artisan('migrate', [
        '--database' => 'docent_alt',
        '--path' => dirname(__DIR__, 3).'/database/migrations',
        '--realpath' => true,
    ])->assertSuccessful();

    foreach (['docent_pages', 'docent_page_revisions', 'docent_ai_questions', 'docent_insight_events', 'docent_contact_messages'] as $table) {
        expect(Schema::connection('docent_alt')->hasTable($table))->toBeTrue();
    }
});
