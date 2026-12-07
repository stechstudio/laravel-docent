<?php

declare(strict_types=1);

namespace STS\Docent\Database;

use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use LogicException;
use STS\Docent\Sites\SiteConfig;

/**
 * Decides which of Docent's tables an app needs and where they live.
 *
 * `php artisan migrate` runs a package migration only while some site uses
 * its table, so an app that never turns a feature on never gets the table,
 * and turning it on later takes one more `migrate`. A copy the app published
 * itself wins over the package's, so earlier installs keep their own files.
 */
final class DocentMigrations
{
    public function __construct(
        private readonly Repository $config,
    ) {}

    /**
     * The package migrations to hand Laravel's migrator.
     *
     * @param  list<string>  $paths  Other migration paths the app registered.
     * @return list<string>
     */
    public function files(array $paths = []): array
    {
        if (! $this->config->get('docent.database.migrations', true)) {
            return [];
        }

        return array_values(array_filter(
            glob(self::directory().'/*.php') ?: [],
            fn (string $file): bool => $this->connectionsUsing(self::table($file)) !== []
                && ! $this->published($file, $paths),
        ));
    }

    /**
     * Creates a table on each connection that needs it. A connection that
     * already has the table is left alone, so tables made some other way
     * (squashed, hand-made, or published under another name) don't stop
     * `migrate`.
     *
     * @param  Closure(Blueprint): void  $blueprint
     */
    public function create(string $table, Closure $blueprint): void
    {
        foreach ($this->connections($table) as $connection) {
            if (! Schema::connection($connection)->hasTable($table)) {
                Schema::connection($connection)->create($table, $blueprint);
            }
        }
    }

    public function drop(string $table): void
    {
        foreach ($this->connections($table) as $connection) {
            Schema::connection($connection)->dropIfExists($table);
        }
    }

    /**
     * The connections a table belongs on: every connection a site using the
     * table reads from. A published copy run while no site uses the table
     * falls back to the shared connection. Null means the default.
     *
     * @return list<string|null>
     */
    public function connections(string $table): array
    {
        return $this->connectionsUsing($table) ?: [$this->normalize($this->config->get('docent.database.connection'))];
    }

    /** @return list<string|null> */
    private function connectionsUsing(string $table): array
    {
        $connections = [];

        // Read the sites straight from config: a malformed site key breaks its
        // routes, not its tables, so it shouldn't block a migration.
        $docent = (array) $this->config->get('docent', []);

        foreach (array_keys((array) ($docent['sites'] ?? [])) as $key) {
            $site = new SiteConfig((string) $key, $docent);

            if ($this->uses($site, $table)) {
                $connection = $this->normalize($site->get('database.connection'));
                $connections[$connection ?? ''] = $connection;
            }
        }

        return array_values($connections);
    }

    /** Mirrors the check each table's writer makes before it stores a row. */
    private function uses(SiteConfig $site, string $table): bool
    {
        $database = (bool) $site->get('database.enabled', false);

        return match ($table) {
            'docent_pages', 'docent_page_revisions' => $database,
            'docent_ai_questions' => $database || ($site->get('ai.enabled', false) && $site->get('ai.log_questions', true)),
            'docent_insight_events' => $database || (bool) $site->get('insights.enabled', false),
            'docent_contact_messages' => $database && $site->get('contact.inbox.enabled', false),
            default => throw new LogicException("Docent has no rule for when a site uses the [{$table}] table."),
        };
    }

    /**
     * Whether the app already has its own copy of a package migration.
     *
     * @param  list<string>  $paths
     */
    private function published(string $file, array $paths): bool
    {
        $suffix = '_'.preg_replace('/^\d{4}_\d{2}_\d{2}_\d{6}_/', '', basename($file));
        $ours = realpath(self::directory());

        foreach ([$this->appMigrationPath(), ...$paths] as $path) {
            if (is_dir($path) && realpath($path) !== $ours && (glob($path.'/*'.$suffix) ?: []) !== []) {
                return true;
            }

            if (is_file($path) && str_ends_with($path, $suffix) && realpath($path) !== realpath($file)) {
                return true;
            }
        }

        return false;
    }

    /** Treats the default connection, named or not, as one place. */
    private function normalize(mixed $connection): ?string
    {
        return is_string($connection) && $connection !== '' && $connection !== $this->config->get('database.default')
            ? $connection
            : null;
    }

    private function appMigrationPath(): string
    {
        return database_path('migrations');
    }

    private static function table(string $file): string
    {
        return preg_match('/_create_(\w+)_table\.php$/', basename($file), $match) === 1 ? $match[1] : basename($file);
    }

    private static function directory(): string
    {
        return dirname(__DIR__, 2).'/database/migrations';
    }
}
