<?php

namespace UniversalTrackManager\Tests;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use UniversalTrackManager\Browsers;
use UniversalTrackManager\Campaigns;
use UniversalTrackManager\Models\Visit;

class VisitTest extends TestCase
{
    private const LANDING = 'utm_campaign=abc&utm_source=def&utm_term=ghi&utm_content=jkl&utm_medium=mno';

    private function visit(?string $query = self::LANDING): Visit
    {
        $campaign = $query === null
            ? null
            : $this->app->make(Campaigns::class)->findOrCreate($this->settings()->parameters($query));

        return Visit::query()->create(['campaign_id' => $campaign?->id, 'ip_v4_address' => '1.2.3.4']);
    }

    private function stillMatches(Visit $visit, string $query): bool
    {
        return $visit->fresh()->matchesCampaign($this->settings()->parameters($query));
    }

    public function test_relations_name_and_default_count(): void
    {
        $this->install();
        $browser = $this->app->make(Browsers::class)->findOrCreate('fake');
        $first = $this->visit();
        $second = Visit::query()->create([
            'ip_v4_address' => '1.2.3.4', 'browser_id' => $browser->id, 'original_visit_id' => $first->id,
        ]);

        $this->assertSame('1.2.3.4 fake', $second->displayName());
        $this->assertSame($first->id, $second->originalVisit->id);
        $this->assertSame('abc', $first->campaign->utm_campaign);
        $this->assertSame(1, $first->fresh()->count);
    }

    public function test_custom_visit_column_is_fillable(): void
    {
        $this->configure(['visit_columns' => ['hmid']]);
        $this->install();

        $visit = Visit::query()->create(['hmid' => 'h1']);

        $this->assertSame('h1', $visit->fresh()->getAttribute('hmid'));
    }

    public function test_matches_the_same_parameters(): void
    {
        $this->install();

        $this->assertTrue($this->stillMatches($this->visit(), self::LANDING));
    }

    #[DataProvider('differences')]
    public function test_does_not_match_different_parameters(string $query): void
    {
        $this->install();

        $this->assertFalse($this->stillMatches($this->visit(), $query));
    }

    public static function differences(): array
    {
        $cases = ['missing some' => ['utm_campaign=abc&utm_source=def']];
        foreach (['abc', 'def', 'ghi', 'jkl', 'mno'] as $value) {
            $cases["changed {$value}"] = [str_replace("={$value}", '=XXX', self::LANDING)];
        }

        return $cases;
    }

    public function test_does_not_match_additional_parameters(): void
    {
        $this->install();

        $this->assertFalse($this->stillMatches($this->visit('utm_source=def'), self::LANDING));
    }

    public function test_visit_without_a_campaign(): void
    {
        $this->install();
        $visit = $this->visit(null);

        $this->assertTrue($this->stillMatches($visit, ''));
        $this->assertFalse($this->stillMatches($visit, 'utm_term=x'));
    }

    public function test_reloading_a_gclid_landing_page_still_matches(): void
    {
        foreach ([false, true] as $tracked) {
            $this->configure(['track_gclid_present' => $tracked, 'campaign_columns' => ['utm_source', 'gclid']]);
            $this->install();

            $visit = $this->visit('utm_source=x&gclid=abc');

            $this->assertTrue($this->stillMatches($visit, 'utm_source=x&gclid=abc'));
        }
    }

    public function test_a_new_click_does_not_match_when_clicks_are_tracked(): void
    {
        $this->configure(['track_gclid_present' => true, 'campaign_columns' => ['utm_source', 'gclid']]);
        $this->install();

        $this->assertFalse($this->stillMatches($this->visit('utm_source=x'), 'utm_source=x&gclid=abc'));
    }

    public function test_long_values_still_match(): void
    {
        $this->install();
        $query = 'utm_source=' . str_repeat('a', 400);

        $this->assertTrue($this->stillMatches($this->visit($query), $query));
    }

    public function test_times_are_stored_in_utc_in_any_app_timezone(): void
    {
        $previous = date_default_timezone_get();
        config()->set('app.timezone', 'America/New_York');
        date_default_timezone_set('America/New_York');

        try {
            $this->install();
            Carbon::setTestNow(Carbon::parse('2026-12-01 09:30:00.250000', 'America/New_York'));

            $visit = Visit::query()->create(['first_pageload' => now()])->fresh();

            $row = DB::table('visits')->first();
            $this->assertStringStartsWith('2026-12-01 14:30:00', $row->first_pageload);
            $this->assertStringStartsWith('2026-12-01 14:30:00', $row->created_at);
            $this->assertTrue($visit->first_pageload->equalTo(now()));
            $this->assertTrue($visit->created_at->equalTo(now()));
            $this->assertSame('2026-12-01T14:30:00.250000Z', $visit->toArray()['first_pageload']);
            $this->assertSame('2026-12-01T14:30:00.250000Z', $visit->toArray()['created_at']);
        } finally {
            Carbon::setTestNow();
            date_default_timezone_set($previous);
        }
    }
}
