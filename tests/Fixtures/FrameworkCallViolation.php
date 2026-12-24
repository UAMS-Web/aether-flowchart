<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Flowchart\Tests\Fixtures;

use Illuminate\Support\Str;
use Statamic\Facades\Entry;

/**
 * A class that makes the framework calls `tests/Unit/ArchitectureTest.php` forbids in the model and the sanitizer.
 *
 * It exists so the rule's control has known violations to see, and is never
 * loaded by the add-on.
 */
final class FrameworkCallViolation
{
    /**
     * Call a Laravel class, a Laravel helper function and a Statamic facade.
     *
     * @param  string  $value  Any text.
     */
    public function call(string $value): void
    {
        Str::upper($value);
        config('app.name');
        Entry::query();
    }
}
