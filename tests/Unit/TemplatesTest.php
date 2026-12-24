<?php

declare(strict_types=1);

use UAMSWeb\Aether\Flowchart\Rules\FlowchartSteps;

/**
 * The server's side of the editor's starter templates.
 *
 * The editor inserts the steps in `resources/js/flowchart/templates.json` (with new ids), and
 * this test runs the `FlowchartSteps` rule on that same file, so a template the save would refuse
 * cannot ship. `resources/js/flowchart/templates.test.js` pins their shapes and ids.
 *
 * @command  vendor/bin/pest tests/Unit/TemplatesTest.php
 */

/**
 * The templates the editor offers, decoded.
 *
 * @return list<array{name: string, title: string, description: string, steps: list<array{id: string, title: string, details: string, type: string, next: string, choices: list<array{label: string, target: string}>}>}> The templates.
 */
function editorTemplates(): array
{
    /** @var list<array{name: string, title: string, description: string, steps: list<array{id: string, title: string, details: string, type: string, next: string, choices: list<array{label: string, target: string}>}>}> */
    return json_decode((string) file_get_contents(__DIR__.'/../../resources/js/flowchart/templates.json'), true, flags: JSON_THROW_ON_ERROR);
}

it('offers three templates', function (): void {
    expect(array_column(editorTemplates(), 'name'))->toBe(['simple-process', 'yes-or-no-decision', 'referral-path']);
});

it('passes the server checks with each template as inserted', function (string $name): void {
    // Run the rule on the template's steps, collecting every message
    $template = array_values(array_filter(editorTemplates(), fn (array $template): bool => $template['name'] === $name))[0];
    $messages = [];
    (new FlowchartSteps)->validate('steps', $template['steps'], function (string $message) use (&$messages): void {
        $messages[] = $message;
    });

    // Expect steps, and no message
    expect($template['steps'])->not->toBeEmpty()
        ->and($messages)->toBe([]);
})->with(['simple-process', 'yes-or-no-decision', 'referral-path']);

it('fails the rule when a template breaks a check, so the test can tell', function (): void {
    // Point the referral template's "no" choice nowhere
    $steps = editorTemplates()[2]['steps'];
    $steps[1]['choices'][1]['target'] = '';
    $messages = [];
    (new FlowchartSteps)->validate('steps', $steps, function (string $message) use (&$messages): void {
        $messages[] = $message;
    });

    expect($messages)->toContain("Choice 2 of step 2, 'Do you have a referral?', does not go to a step. Choose one.");
});
