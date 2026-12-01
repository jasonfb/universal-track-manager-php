<?php

declare(strict_types=1);

namespace UniversalTrackManager\Laravel;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use UniversalTrackManager\Tracker;

/**
 * Tracks the visitor before the request is handled. Add it to the web group,
 * which starts the session first. In bootstrap/app.php:
 *
 *   $middleware->web(append: [TrackVisitor::class]);
 *
 * A tracking error is reported and the page is served anyway.
 */
final class TrackVisitor
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession()) {
            try {
                // Resolved here so that configuration errors are caught too.
                app(Tracker::class)->track($request);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $next($request);
    }
}
