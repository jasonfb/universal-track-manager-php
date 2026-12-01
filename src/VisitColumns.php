<?php

declare(strict_types=1);

namespace UniversalTrackManager;

use Closure;
use Illuminate\Http\Request;

/**
 * Callbacks that fill your own visit columns from a request. Register them in a
 * service provider:
 *
 *   app(VisitColumns::class)->fillUsing(
 *       fn (Request $request) => ['hmid' => $request->query('hmid')],
 *   );
 *
 * Only columns listed in the visit_columns config are written. A value that is
 * missing, empty or not a string leaves the stored one alone.
 */
final class VisitColumns
{
    /** @var list<Closure(Request): array<string, mixed>> */
    private array $callbacks = [];

    /** @param Closure(Request): array<string, mixed> $callback */
    public function fillUsing(Closure $callback): void
    {
        $this->callbacks[] = $callback;
    }

    /**
     * @param  list<string> $allowed
     * @return array<string, string>
     */
    public function valuesFor(Request $request, array $allowed): array
    {
        $values = [];

        foreach ($this->callbacks as $callback) {
            foreach (array_intersect_key($callback($request), array_flip($allowed)) as $column => $value) {
                if (is_scalar($value) && (string) $value !== '') {
                    $values[$column] = Text::clean((string) $value, 255);
                }
            }
        }

        return $values;
    }
}
