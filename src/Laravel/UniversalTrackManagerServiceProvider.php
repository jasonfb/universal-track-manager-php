<?php

declare(strict_types=1);

namespace UniversalTrackManager\Laravel;

use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;
use UniversalTrackManager\Models\Visit;
use UniversalTrackManager\Settings;
use UniversalTrackManager\Tracker;
use UniversalTrackManager\VisitColumns;

final class UniversalTrackManagerServiceProvider extends ServiceProvider
{
    private const CONFIG = __DIR__ . '/../../config/universal-track-manager.php';

    public function register(): void
    {
        $this->mergeConfigFrom(self::CONFIG, 'universal-track-manager');

        $this->app->bind(Settings::class, static fn ($app): Settings => Settings::fromArray(
            $app['config']->get('universal-track-manager', []),
        ));

        $this->app->singleton(VisitColumns::class);
    }

    public function boot(): void
    {
        $this->app['router']->aliasMiddleware('track-visitor', TrackVisitor::class);

        // $request->currentTrack()?->campaign, as current_track in the gem's docs.
        Request::macro('currentTrack', function (): ?Visit {
            /** @var Request $this */
            return $this->attributes->get(Tracker::ATTRIBUTE);
        });

        if (!$this->app->runningInConsole()) {
            return;
        }

        $this->publishes(
            [self::CONFIG => $this->app->configPath('universal-track-manager.php')],
            'utm-config',
        );

        $this->publishesMigrations(
            [__DIR__ . '/../../database/migrations' => $this->app->databasePath('migrations')],
            'utm-migrations',
        );
    }
}
