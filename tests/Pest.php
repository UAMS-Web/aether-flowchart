<?php

/**
 * Pest configuration for the add-on.
 *
 * Integration tests boot a minimal Statamic through Orchestra Testbench via
 * `Tests\TestCase`; Unit tests stay on PHPUnit's own base class and boot
 * nothing. Shared helpers and custom expectations go here when the suite
 * grows them.
 */

declare(strict_types=1);

use UAMSWeb\Aether\Flowchart\Tests\TestCase;

pest()->extend(TestCase::class)->in('Integration');

/**
 * A flowchart fixture's stored block data, from `tests/Fixtures/flowcharts/`.
 *
 * @param  string  $name  The fixture's file name without `.json`.
 * @return array<string, mixed> The block's values by field handle.
 */
function flowchartFixture(string $name): array
{
    /** @var array<string, mixed> */
    return json_decode((string) file_get_contents(__DIR__.'/Fixtures/flowcharts/'.$name.'.json'), true, flags: JSON_THROW_ON_ERROR);
}
