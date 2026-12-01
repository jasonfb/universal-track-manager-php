<?php

namespace UniversalTrackManager\Tests;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use UniversalTrackManager\Laravel\TrackVisitor;
use UniversalTrackManager\Models\Browser;
use UniversalTrackManager\Models\Campaign;
use UniversalTrackManager\Models\Visit;
use UniversalTrackManager\Tracker;
use UniversalTrackManager\VisitColumns;

class TrackVisitorTest extends TestCase
{
    private const LANDING = 'utm_campaign=abc&utm_source=ghi&utm_medium=def&utm_term=jkl&utm_content=mno';

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(['web', TrackVisitor::class])->any('/page', fn (Request $request) => response()->json([
            'visit' => $request->currentTrack()?->id,
            'source' => $request->currentTrack()?->campaign?->utm_source,
        ]));
    }

    /** @param array<string, ?string> $headers */
    private function load(
        string $query = '',
        string $ip = '1.2.3.4',
        ?string $agent = 'Fake Browser',
        array $headers = [],
    ): TestResponse {
        // Set the raw query string directly: the test client re-encodes the one in a URL.
        $server = ['QUERY_STRING' => $query, 'REMOTE_ADDR' => $ip, 'HTTP_USER_AGENT' => $agent];
        foreach ($headers as $name => $value) {
            $server['HTTP_' . strtoupper($name)] = $value;
        }

        $this->app['events']->listen(
            \Illuminate\Routing\Events\Routing::class,
            static function (\Illuminate\Routing\Events\Routing $event) use ($server): void {
                foreach ($server as $key => $value) {
                    $value === null ? $event->request->server->remove($key) : $event->request->server->set($key, $value);
                }
                $event->request->headers->replace($event->request->server->getHeaders());
            },
        );

        try {
            return $this->get('/page')->assertOk();
        } finally {
            $this->app['events']->forget(\Illuminate\Routing\Events\Routing::class);
        }
    }

    private function last(): Visit
    {
        return Visit::query()->orderByDesc('id')->firstOrFail();
    }

    public function test_first_load_creates_a_visit(): void
    {
        $this->install();
        Carbon::setTestNow('2026-12-01 10:00:00');

        $response = $this->load(self::LANDING);

        $visit = $this->last();
        $response->assertJson(['visit' => $visit->id, 'source' => 'ghi']);
        $this->assertSame($visit->id, session(Tracker::SESSION_KEY));
        $this->assertSame('1.2.3.4', $visit->ip_v4_address);
        $this->assertSame('Fake Browser', $visit->browser->name);
        $this->assertSame('abc', $visit->campaign->utm_campaign);
        $this->assertSame(1, $visit->count);
        $this->assertNull($visit->original_visit_id);
        $this->assertTrue($visit->first_pageload->equalTo($visit->last_pageload));
    }

    public function test_next_load_keeps_the_visit_and_moves_only_last_pageload(): void
    {
        $this->install();
        Carbon::setTestNow('2026-12-01 10:00:00');
        $this->load(self::LANDING);
        Carbon::setTestNow('2026-12-01 10:05:00');

        $this->load()->assertJson(['source' => 'ghi']);

        $this->assertSame(1, Visit::query()->count());
        $visit = $this->last();
        $this->assertSame('10:00:00', $visit->first_pageload->format('H:i:s'));
        $this->assertSame('10:05:00', $visit->last_pageload->format('H:i:s'));
        $this->assertSame('10:00:00', $visit->updated_at->format('H:i:s'));
    }

    public function test_reloading_the_landing_page_keeps_the_visit(): void
    {
        $this->install();

        $this->load(self::LANDING);
        $this->load(self::LANDING);

        $this->assertSame(1, Visit::query()->count());
    }

    public function test_new_parameters_replace_the_visit(): void
    {
        $this->install();

        $this->load(self::LANDING);
        $this->load('utm_source=other');

        $this->assertSame(2, Visit::query()->count());
        $this->assertSame('other', $this->last()->campaign->utm_source);
    }

    public function test_a_chain_links_to_the_first_visit_and_counts_up(): void
    {
        $this->install();

        $this->load(ip: '1.1.1.1');
        $first = $this->last();
        $this->load(ip: '2.2.2.2');
        $this->load(ip: '3.3.3.3');
        $this->load(ip: '3.3.3.3');

        $visits = Visit::query()->orderBy('id')->get();
        $this->assertSame([1, 2, 3], $visits->pluck('count')->all());
        $this->assertSame([null, $first->id, $first->id], $visits->pluck('original_visit_id')->all());
    }

    public function test_several_changes_at_once_create_one_visit(): void
    {
        $this->configure(['track_http_referrer' => true]);
        $this->install();

        $this->load(self::LANDING);
        $this->load('utm_source=x', '5.6.7.8', 'Other', ['referer' => 'https://elsewhere.test/a']);

        $this->assertSame(2, Visit::query()->count());
    }

    public function test_a_replacement_without_parameters_keeps_the_campaign(): void
    {
        $this->configure(['track_http_referrer' => true]);
        $this->install();

        $this->load(self::LANDING);
        $campaign = $this->last()->campaign_id;
        $this->load(ip: '5.6.7.8')->assertJson(['source' => 'ghi']);
        $this->load(ip: '5.6.7.8', agent: 'Other');
        $this->load('utm_source=', '5.6.7.8', 'Other', ['referer' => 'https://pay.test/return']);

        $this->assertSame(array_fill(0, 4, $campaign), Visit::query()->orderBy('id')->pluck('campaign_id')->all());
        $this->assertSame(1, Campaign::query()->count());
    }

    public function test_a_replacement_with_parameters_takes_the_new_campaign(): void
    {
        $this->install();

        $this->load(self::LANDING);
        $this->load('utm_source=new', '5.6.7.8');
        $this->load(ip: '9.9.9.9')->assertJson(['source' => 'new']);
    }

    public function test_a_new_session_does_not_inherit_a_campaign(): void
    {
        $this->install();

        $this->load(self::LANDING);
        $this->flushSession();
        $this->load()->assertJson(['source' => null]);
    }

    public function test_a_different_browser_replaces_the_visit(): void
    {
        $this->install();

        $this->load(agent: 'One');
        $this->load(agent: 'Two');

        $this->assertSame(2, Visit::query()->count());
        $this->assertSame(2, Browser::query()->count());
    }

    public function test_long_user_agents_and_ipv6_stay_stable(): void
    {
        $this->install();
        $ip = '2001:0db8:85a3:0000:0000:8a2e:0370:7334';

        $this->load(ip: $ip, agent: str_repeat('a', 600));
        $this->load(ip: $ip, agent: str_repeat('a', 600));

        $this->assertSame(1, Visit::query()->count());
        $this->assertSame($ip, $this->last()->ip_v4_address);
    }

    public function test_gclid_landing_page_reload_keeps_the_visit(): void
    {
        $this->configure(['track_gclid_present' => true, 'campaign_columns' => ['utm_source', 'gclid']]);
        $this->install();

        $this->load('utm_source=x&gclid=abc');
        $this->load('utm_source=x&gclid=abc');

        $this->assertSame(1, Visit::query()->count());
    }

    public function test_reads_the_raw_query_string(): void
    {
        $this->install();

        $this->load('utm_source=&utm_medium&utm.campaign=x');

        $campaign = $this->last()->campaign;
        $this->assertSame('', $campaign->utm_source);
        $this->assertNull($campaign->utm_medium);
        $this->assertNull($campaign->utm_campaign);
        $this->assertSame(sha1('[{utm_medium: nil}, {utm_source: ""}]'), $campaign->sha1);
    }

    public function test_reads_a_urlencoded_form_body(): void
    {
        $this->install();

        $this->call('POST', '/page', server: ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'],
            content: 'utm_source=posted')->assertOk();

        $this->assertSame('posted', $this->last()->campaign->utm_source);
    }

    public function test_disabled_tracking_stores_nothing_extra(): void
    {
        $this->configure(['track_ips' => false, 'track_utms' => false, 'track_user_agent' => false]);
        $this->install();

        $this->load(self::LANDING);
        $this->load('utm_source=changed', '9.9.9.9', 'Changed');

        $visit = Visit::query()->sole();
        $this->assertNull($visit->ip_v4_address);
        $this->assertNull($visit->campaign_id);
        $this->assertNull($visit->browser_id);
        $this->assertSame(0, Campaign::query()->count());
    }

    public function test_a_request_without_a_user_agent(): void
    {
        $this->install();

        $this->load(agent: null);
        $this->load(agent: null);

        $this->assertNull(Visit::query()->sole()->browser_id);
    }

    public function test_a_new_session_or_a_deleted_visit_starts_over(): void
    {
        $this->install();
        $this->load();
        $this->flushSession();
        $this->load();
        Visit::query()->delete();
        $this->load();

        $visit = Visit::query()->sole();
        $this->assertNull($visit->original_visit_id);
        $this->assertSame(1, $visit->count);
    }

    public function test_external_referrers(): void
    {
        $this->configure(['track_http_referrer' => true]);
        $this->install();
        $from = fn (string $url) => $this->load(headers: ['referer' => $url]);

        $from('https://search.test/?q=a');
        $this->assertSame('https://search.test/?q=a', $this->last()->referer);

        $from('https://search.test/?q=a');          // same referrer again
        $from('http://localhost/other');            // internal
        $this->load();                              // none
        $this->assertSame(1, Visit::query()->count());

        $from('https://other.test/?u=localhost');   // our host only in the query
        $from('https://other.test/?u=localhost');
        $this->assertSame(2, Visit::query()->count());
        $this->assertSame('https://other.test/?u=localhost', $this->last()->referer);

        $from('https://localhost.evil.test/');      // our host only as a prefix
        $this->assertSame(3, Visit::query()->count());
    }

    public function test_referrer_is_ignored_unless_tracked(): void
    {
        $this->install();

        $this->load(headers: ['referer' => 'https://a.test/']);
        $this->load(headers: ['referer' => 'https://b.test/']);

        $this->assertNull(Visit::query()->sole()->referer);
    }

    public function test_fills_custom_visit_columns(): void
    {
        $this->configure(['visit_columns' => ['hmid']]);
        $this->install();
        $this->app->make(VisitColumns::class)->fillUsing(
            fn (Request $request) => ['hmid' => $request->query('hmid'), 'count' => 99],
        );

        $this->load();
        $this->assertNull($this->last()->getAttribute('hmid'));

        $this->call('GET', '/page?hmid=h1', server: ['REMOTE_ADDR' => '1.2.3.4', 'HTTP_USER_AGENT' => 'Fake Browser']);
        $this->load();

        $visit = Visit::query()->sole();
        $this->assertSame('h1', $visit->getAttribute('hmid'));
        $this->assertSame(1, $visit->count);
    }

    public function test_a_tracking_error_does_not_break_the_page(): void
    {
        Exceptions::fake();
        $this->install();
        Schema::drop('visits');

        $this->load()->assertJson(['visit' => null]);

        Exceptions::assertReportedCount(1);
    }

    public function test_requests_without_a_session_are_not_tracked(): void
    {
        $this->install();
        Route::middleware('track-visitor')->get('/stateless', fn () => 'ok');

        $this->get('/stateless')->assertOk();

        $this->assertSame(0, Visit::query()->count());
    }
}
