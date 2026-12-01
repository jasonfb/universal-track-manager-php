<?php

namespace UniversalTrackManager\Tests;

use UniversalTrackManager\Browsers;
use UniversalTrackManager\Models\Browser;

class BrowsersTest extends TestCase
{
    private function browser(?string $agent): ?Browser
    {
        return $this->app->make(Browsers::class)->findOrCreate($agent);
    }

    public function test_creates_once_and_reuses(): void
    {
        $this->install();

        $this->assertSame($this->browser('Agent/1')->id, $this->browser('Agent/1')->id);
        $this->assertNotSame($this->browser('Agent/1')->id, $this->browser('agent/1')->id);
    }

    public function test_cuts_long_and_cleans_invalid_input(): void
    {
        $this->install();

        $long = str_repeat('a', 300);
        $this->assertSame(255, strlen($this->browser($long)->fresh()->name));
        $this->assertSame($this->browser($long)->id, $this->browser($long . 'b')->id);
        $this->assertTrue(mb_check_encoding($this->browser("bad\xFF\0agent")->fresh()->name, 'UTF-8'));
    }

    public function test_nothing_without_a_user_agent_or_when_off(): void
    {
        $this->install();
        $this->assertNull($this->browser(null));

        $this->configure(['track_user_agent' => false]);
        $this->assertNull($this->browser('Agent/1'));
        $this->assertSame(0, Browser::query()->count());
    }
}
