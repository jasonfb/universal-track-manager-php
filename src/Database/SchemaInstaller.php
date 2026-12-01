<?php

declare(strict_types=1);

namespace UniversalTrackManager\Database;

use Closure;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;
use RuntimeException;
use UniversalTrackManager\Settings;

/**
 * Brings the three tracking tables up to date. It creates what is missing and
 * adopts tables made by the Ruby gem. It never drops or rewrites data, and it
 * is safe to run again, for example after adding a column to the config.
 */
final class SchemaInstaller
{
    /** Long enough for any IPv6 address. The gem created this column with 15. */
    private const IP_LENGTH = 45;

    public function __construct(
        private readonly ConnectionResolverInterface $database,
        private readonly Settings $settings,
    ) {
    }

    public function install(): void
    {
        // Check every table before changing any of them.
        $this->assertOurs('browsers', ['name']);
        $this->assertOurs('campaigns', ['sha1', ...$this->settings->storedCampaignColumns()]);
        $this->assertOurs('visits', ['first_pageload']);

        $this->sync('browsers', $this->browserColumns());
        $this->index('browsers', 'name');

        $this->sync('campaigns', $this->campaignColumns());
        $this->index('campaigns', 'sha1');

        $added = $this->sync('visits', $this->visitColumns());
        foreach (array_intersect($this->settings->visitColumns, $added) as $column) {
            $this->index('visits', $column);
        }
        $this->widenIpColumn();
    }

    private function schema(): Builder
    {
        return $this->database->connection($this->settings->connection)->getSchemaBuilder();
    }

    /** @param list<string> $signature A table of ours has at least one of these */
    private function assertOurs(string $name, array $signature): void
    {
        $table = $this->settings->table($name);

        if ($this->schema()->hasTable($table)
            && array_intersect($signature, $this->schema()->getColumnListing($table)) === []) {
            throw new RuntimeException(
                "The table \"{$table}\" exists but was not made by Universal Track Manager. "
                . 'Set table_prefix in config/universal-track-manager.php.'
            );
        }
    }

    /**
     * @param  array<string, Closure(Blueprint): mixed> $columns
     * @return list<string> Names of the columns that were added
     */
    private function sync(string $name, array $columns): array
    {
        $table = $this->settings->table($name);

        if (!$this->schema()->hasTable($table)) {
            $this->schema()->create($table, function (Blueprint $blueprint) use ($columns): void {
                $blueprint->id();
                foreach ($columns as $add) {
                    $add($blueprint);
                }
            });

            return array_keys($columns);
        }

        $missing = array_diff_key($columns, array_flip($this->schema()->getColumnListing($table)));

        if ($missing !== []) {
            $this->schema()->table($table, function (Blueprint $blueprint) use ($missing): void {
                foreach ($missing as $add) {
                    $add($blueprint);
                }
            });
        }

        return array_keys($missing);
    }

    private function index(string $name, string $column): void
    {
        $table = $this->settings->table($name);

        if (!$this->schema()->hasIndex($table, [$column])) {
            $this->schema()->table($table, static fn (Blueprint $blueprint) => $blueprint->index($column));
        }
    }

    private function widenIpColumn(): void
    {
        $table = $this->settings->table('visits');

        foreach ($this->schema()->getColumns($table) as $column) {
            // SQLite reports no length and does not enforce one.
            if ($column['name'] === 'ip_v4_address'
                && preg_match('/\((\d+)\)/', $column['type'], $match)
                && (int) $match[1] < self::IP_LENGTH) {
                $this->schema()->table($table, static function (Blueprint $blueprint): void {
                    $blueprint->string('ip_v4_address', self::IP_LENGTH)->nullable()->change();
                });
            }
        }
    }

    /** @return array<string, Closure(Blueprint): mixed> */
    private function browserColumns(): array
    {
        $driver = $this->database->connection($this->settings->connection)->getDriverName();

        return [
            'name' => static function (Blueprint $table) use ($driver): void {
                $column = $table->string('name', 255)->nullable();
                // MySQL ignores case by default; user agents are compared exactly.
                if ($driver === 'mysql' || $driver === 'mariadb') {
                    $column->collation('utf8mb4_bin');
                }
            },
            ...$this->timestamps(),
        ];
    }

    /** @return array<string, Closure(Blueprint): mixed> */
    private function campaignColumns(): array
    {
        $columns = [];
        foreach ($this->settings->storedCampaignColumns() as $name) {
            // 256 as the gem's generator makes them, so its rows can be copied in.
            $columns[$name] = static fn (Blueprint $table) => $table->string($name, 256)->nullable();
        }

        return [
            ...$columns,
            'sha1' => static fn (Blueprint $table) => $table->string('sha1', 40)->nullable(),
            'gclid_present' => static fn (Blueprint $table) => $table->boolean('gclid_present')->nullable(),
            ...$this->timestamps(),
        ];
    }

    /** @return array<string, Closure(Blueprint): mixed> */
    private function visitColumns(): array
    {
        $columns = [
            'first_pageload' => static fn (Blueprint $t) => $t->dateTime('first_pageload', 6)->nullable(),
            'last_pageload' => static fn (Blueprint $t) => $t->dateTime('last_pageload', 6)->nullable(),
            'original_visit_id' => static fn (Blueprint $t) => $t->unsignedBigInteger('original_visit_id')->nullable(),
            'campaign_id' => static fn (Blueprint $t) => $t->unsignedBigInteger('campaign_id')->nullable(),
            'browser_id' => static fn (Blueprint $t) => $t->unsignedBigInteger('browser_id')->nullable(),
            'ip_v4_address' => static fn (Blueprint $t) => $t->string('ip_v4_address', self::IP_LENGTH)->nullable(),
            'referer' => static fn (Blueprint $t) => $t->text('referer')->nullable(),
            'viewport_width' => static fn (Blueprint $t) => $t->integer('viewport_width')->nullable(),
            'viewport_height' => static fn (Blueprint $t) => $t->integer('viewport_height')->nullable(),
            'count' => static fn (Blueprint $t) => $t->integer('count')->nullable()->default(1),
        ];

        foreach ($this->settings->visitColumns as $name) {
            $columns[$name] = static fn (Blueprint $t) => $t->string($name, 255)->nullable();
        }

        return [...$columns, ...$this->timestamps()];
    }

    /** @return array<string, Closure(Blueprint): mixed> */
    private function timestamps(): array
    {
        return [
            'created_at' => static fn (Blueprint $t) => $t->dateTime('created_at', 6)->nullable(),
            'updated_at' => static fn (Blueprint $t) => $t->dateTime('updated_at', 6)->nullable(),
        ];
    }
}
