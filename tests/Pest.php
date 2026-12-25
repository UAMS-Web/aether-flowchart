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

use Statamic\Facades\Fieldset;
use Statamic\Fields\Field;
use Statamic\Fields\Fields;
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

/**
 * A fixture's stored steps with the first step's title replaced, as an editor would type it.
 *
 * @param  string  $name  The fixture's name.
 * @param  string  $title  The new title.
 * @return list<mixed> The steps.
 */
function flowchartRetitledSteps(string $name, string $title): array
{
    $steps = flowchartFixture($name)['steps'];
    $steps = is_array($steps) ? array_values($steps) : [];
    $steps[0] = [...(is_array($steps[0] ?? null) ? $steps[0] : []), 'title' => $title];

    return $steps;
}

/**
 * The Flowchart block fieldset's fields, as Statamic resolves them. Integration tests only.
 *
 * @return Fields The fields.
 */
function flowchartBlockFields(): Fields
{
    // Find the fieldset by its namespaced handle
    $fieldset = Fieldset::find('aether-flowchart::uamsweb_block_flowchart');
    if (! $fieldset instanceof Statamic\Fields\Fieldset) {
        throw new RuntimeException('The Flowchart block fieldset did not resolve.');
    }

    return $fieldset->fields();
}

/**
 * One field of the Flowchart block fieldset. Integration tests only.
 *
 * @param  string  $handle  The field's handle.
 * @return Field The field.
 */
function flowchartBlockField(string $handle): Field
{
    $field = flowchartBlockFields()->get($handle);
    if (! $field instanceof Field) {
        throw new RuntimeException("The Flowchart block fieldset has no {$handle} field.");
    }

    return $field;
}
