<?php

namespace UniversalTrackManager\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as Testbench;
use UniversalTrackManager\Database\SchemaInstaller;
use UniversalTrackManager\Laravel\UniversalTrackManagerServiceProvider;
use UniversalTrackManager\Settings;

/**
 * Runs on in-memory SQLite by default. To use a server database, which the
 * tests wipe, set UTM_TEST_DRIVER (mysql or pgsql), UTM_TEST_DATABASE, and as
 * needed UTM_TEST_HOST, UTM_TEST_PORT, UTM_TEST_SOCKET, UTM_TEST_USERNAME and
 * UTM_TEST_PASSWORD.
 */
abstract class TestCase extends Testbench
{
    private const TABLES = ['browsers', 'campaigns', 'visits', 'utm_browsers', 'utm_campaigns', 'utm_visits'];

    protected function getPackageProviders($app): array
    {
        return [UniversalTrackManagerServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $driver = getenv('UTM_TEST_DRIVER') ?: 'sqlite';
        $base = $app['config']->get("database.connections.{$driver}");

        $overrides = ['database' => getenv('UTM_TEST_DATABASE') ?: ':memory:', 'url' => null];
        foreach (['host', 'port', 'username', 'password'] as $key) {
            if (($value = getenv('UTM_TEST_' . strtoupper($key))) !== false) {
                $overrides[$key] = $value;
            }
        }
        if ($socket = getenv('UTM_TEST_SOCKET')) {
            $overrides['unix_socket'] = $socket;
        }

        $app['config']->set('database.connections.testing', [...$base, ...$overrides]);
        $app['config']->set('database.default', 'testing');
        $app['config']->set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));
        $app['config']->set('session.driver', 'array');
    }

    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }

    /** @param array<string, mixed> $config */
    protected function configure(array $config): void
    {
        foreach ($config as $key => $value) {
            config()->set("universal-track-manager.{$key}", $value);
        }
    }

    protected function install(): void
    {
        $this->app->make(SchemaInstaller::class)->install();
    }

    protected function settings(): Settings
    {
        return $this->app->make(Settings::class);
    }

    /** The tables as the gem's generator and the helios-tracker gem leave them. */
    protected function createRailsTables(): void
    {
        $timestamps = static function (Blueprint $table): void {
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
        };

        Schema::create('browsers', function (Blueprint $table) use ($timestamps): void {
            $table->id();
            $table->string('name', 255)->nullable()->index('index_browsers_on_name');
            $timestamps($table);
        });

        Schema::create('campaigns', function (Blueprint $table) use ($timestamps): void {
            $table->id();
            foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'] as $column) {
                $table->string($column, 256)->nullable();
            }
            $table->string('sha1', 40)->nullable()->index('index_campaigns_on_sha1');
            $table->boolean('gclid_present')->nullable();
            $timestamps($table);
        });

        Schema::create('visits', function (Blueprint $table) use ($timestamps): void {
            $table->id();
            $table->dateTime('first_pageload', 6)->nullable();
            $table->dateTime('last_pageload', 6)->nullable();
            $table->integer('original_visit_id')->nullable();
            $table->integer('campaign_id')->nullable();
            $table->integer('browser_id')->nullable();
            $table->string('ip_v4_address', 15)->nullable();
            $table->integer('viewport_width')->nullable();
            $table->integer('viewport_height')->nullable();
            $table->integer('count')->nullable()->default(1);
            $table->string('hmid')->nullable()->index('index_visits_on_hmid');
            $timestamps($table);
        });
    }
}
