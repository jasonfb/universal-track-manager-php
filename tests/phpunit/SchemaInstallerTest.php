<?php

namespace UniversalTrackManager\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use UniversalTrackManager\Models\Visit;

class SchemaInstallerTest extends TestCase
{
    public function test_creates_the_tables(): void
    {
        $this->configure(['visit_columns' => ['hmid'], 'campaign_columns' => ['utm_source', 'fbclid', 'gclid']]);

        $this->install();

        $this->assertTrue(Schema::hasColumns('campaigns', ['utm_source', 'fbclid', 'sha1', 'gclid_present']));
        $this->assertFalse(Schema::hasColumn('campaigns', 'gclid'));
        $this->assertTrue(Schema::hasColumns('visits', ['referer', 'hmid', 'ip_v4_address', 'count']));
        $this->assertTrue(Schema::hasIndex('campaigns', ['sha1']));
        $this->assertTrue(Schema::hasIndex('browsers', ['name']));
        $this->assertTrue(Schema::hasIndex('visits', ['hmid']));
    }

    public function test_new_tables_can_hold_the_longest_gem_values(): void
    {
        $this->install();
        $value = str_repeat('é', 256);

        DB::table('campaigns')->insert(['utm_source' => $value]);

        $this->assertSame($value, DB::table('campaigns')->value('utm_source'));
    }

    public function test_can_run_again_and_picks_up_new_columns(): void
    {
        $this->install();
        $this->configure(['visit_columns' => ['hmid']]);
        $this->install();
        $this->install();

        $this->assertTrue(Schema::hasColumn('visits', 'hmid'));
    }

    public function test_uses_the_table_prefix(): void
    {
        $this->configure(['table_prefix' => 'utm']);

        $this->install();

        $this->assertTrue(Schema::hasTable('utm_visits'));
        $this->assertFalse(Schema::hasTable('visits'));
    }

    public function test_adopts_rails_tables_without_losing_rows(): void
    {
        $this->createRailsTables();
        $now = '2026-05-08 12:00:00.123456';
        DB::table('visits')->insert([
            'ip_v4_address' => '203.0.113.200', 'hmid' => 'abc', 'count' => 3,
            'first_pageload' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->configure(['visit_columns' => ['hmid']]);

        $this->install();

        $this->assertTrue(Schema::hasColumn('visits', 'referer'));
        $visit = Visit::query()->sole();
        $this->assertSame('203.0.113.200', $visit->ip_v4_address);
        $this->assertSame('abc', $visit->getAttribute('hmid'));
        $this->assertSame(3, $visit->count);
        $this->assertSame('2026-05-08T12:00:00+00:00', $visit->first_pageload->toIso8601String());

        $ipv6 = '2001:0db8:85a3:0000:0000:8a2e:0370:7334';
        $visit->update(['ip_v4_address' => $ipv6]);
        $this->assertSame($ipv6, $visit->fresh()->ip_v4_address);

        if (DB::connection()->getDriverName() !== 'sqlite') {
            $ip = collect(Schema::getColumns('visits'))->firstWhere('name', 'ip_v4_address');
            $this->assertStringContainsString('(45)', $ip['type']);
            $this->assertTrue($ip['nullable']);
        }
    }

    public function test_refuses_an_unrelated_table_before_changing_anything(): void
    {
        Schema::create('campaigns', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
        });

        try {
            $this->install();
            $this->fail('Expected the installer to refuse');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('table_prefix', $e->getMessage());
        }

        $this->assertSame(['id', 'title'], Schema::getColumnListing('campaigns'));
        $this->assertFalse(Schema::hasTable('browsers'));
    }

    public function test_published_migration_installs_and_keeps_data_on_rollback(): void
    {
        $migration = require __DIR__ . '/../../database/migrations/0001_01_01_000000_create_universal_track_manager_tables.php';

        $migration->up();
        $migration->down();

        $this->assertTrue(Schema::hasTable('visits'));
    }
}
