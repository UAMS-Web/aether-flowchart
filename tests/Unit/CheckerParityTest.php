<?php

declare(strict_types=1);

use UAMSWeb\Aether\Flowchart\Rules\FlowchartSteps;

/**
 * The server's side of the editor's parity check.
 *
 * `tests/Fixtures/parity/problems.json` records the messages a save fails with for every
 * flowchart fixture and every case in `tests/Fixtures/parity/cases.json`. This test holds the
 * record to the `FlowchartSteps` rule, and `resources/js/flowchart/checker.test.js` holds the
 * editor's live checks to the same record, so the two lists cannot drift apart unnoticed.
 *
 * @command  vendor/bin/pest tests/Unit/CheckerParityTest.php
 */

/**
 * A JSON file under `tests/Fixtures/`, decoded.
 *
 * @param  string  $path  The path under `tests/Fixtures/`.
 * @return array<string, mixed> The decoded file.
 */
function parityFile(string $path): array
{
    /** @var array<string, mixed> */
    return json_decode((string) file_get_contents(__DIR__.'/../Fixtures/'.$path), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * The messages the `FlowchartSteps` rule fails a step list with.
 *
 * @param  mixed  $steps  The step list as the field stores it.
 * @return list<string> The messages, in order.
 */
function parityMessages(mixed $steps): array
{
    $messages = [];
    (new FlowchartSteps)->validate('steps', $steps, function (string $message) use (&$messages): void {
        $messages[] = $message;
    });

    return $messages;
}

it('records what the rule fails each flowchart fixture and parity case with', function (): void {
    // Collect what the rule says now for every fixture and every case
    $actual = [];
    foreach (glob(__DIR__.'/../Fixtures/flowcharts/*.json') ?: [] as $file) {
        $actual['flowcharts/'.basename($file)] = parityMessages(parityFile('flowcharts/'.basename($file))['steps'] ?? null);
    }

    foreach (parityFile('parity/cases.json') as $name => $steps) {
        $actual['cases/'.$name] = parityMessages($steps);
    }

    expect(parityFile('parity/problems.json'))->toBe($actual)
        ->and($actual)->toHaveKey('flowcharts/invalid.json')
        ->and($actual['flowcharts/invalid.json'])->toHaveCount(4)
        ->and($actual['flowcharts/only-loop.json'])->toBe(['No path from step 1 ends. Make at least one step the last step.']);
});
