<?php

declare(strict_types=1);

use UAMSWeb\Aether\Flowchart\Checker;
use UAMSWeb\Aether\Flowchart\Model\Problem;
use UAMSWeb\Aether\Flowchart\Sanitizer;

/**
 * The Checker reports each problem of a sanitized flowchart once, naming its step.
 *
 * Ported from `tests/Unit/CheckerTest.php` in `UAMS-Web/uamswp-flowchart`.
 *
 * @command  vendor/bin/pest tests/Unit/CheckerTest.php
 */

/**
 * The problems the Checker reports for stored block data, as code, step, title and choice.
 *
 * @param  array<string, mixed>  $data  The block's values by field handle.
 * @return list<array{string, int, string, int}> The problems.
 */
function problemsFor(array $data): array
{
    $problems = Checker::check(Sanitizer::sanitize($data)['flowchart']);

    return array_map(static fn (Problem $problem): array => [$problem->code, $problem->step, $problem->title, $problem->choice], $problems);
}

/**
 * A flowchart of the given steps, with a title.
 *
 * @param  list<array<string, mixed>>  $steps  The stored steps.
 * @return array<string, mixed> The block's values.
 */
function titled(array $steps): array
{
    return ['block_heading' => 'A flowchart', 'steps' => $steps];
}

/**
 * A step with every field set.
 *
 * @param  list<array{label: string, target: string}>  $choices  The stored choices.
 * @return array<string, mixed> The stored step.
 */
function checkStep(string $id, string $title = 'Step', string $type = 'next', string $next = '', array $choices = []): array
{
    return ['id' => $id, 'title' => $title, 'details' => '', 'type' => $type, 'next' => $next, 'choices' => $choices];
}

it('reports each problem in invalid.json once, naming the step', function (): void {
    expect(problemsFor(flowchartFixture('invalid')))->toBe([
        [Problem::CHOICE_NO_TARGET, 2, 'Choose a path', 2],
        [Problem::TOO_FEW_CHOICES, 3, 'One choice only', 0],
        [Problem::STEP_NO_TITLE, 4, '', 0],
        [Problem::UNREACHABLE, 5, 'Nobody points here', 0],
    ]);
});

it('reports a flowchart that only loops once', function (): void {
    expect(problemsFor(flowchartFixture('only-loop')))->toBe([[Problem::NO_END, 0, '', 0]]);
});

it('reports nothing for a valid fixture', function (string $name): void {
    expect(problemsFor(flowchartFixture($name)))->toBe([]);
})->with(['simple', 'decision', 'referral', 'loop', 'long-text', 'hostile', 'limits']);

it('reports a missing title and no steps, and stops there', function (): void {
    expect(problemsFor([]))->toBe([[Problem::NO_TITLE, 0, '', 0], [Problem::NO_STEPS, 0, '', 0]])
        ->and(problemsFor(['block_heading' => 'x']))->toBe([[Problem::NO_STEPS, 0, '', 0]])
        ->and(problemsFor(['steps' => [checkStep('a')]]))->toBe([[Problem::NO_TITLE, 0, '', 0]]);
});

it('reports a choice with no label, and one whose target is not a step', function (): void {
    expect(problemsFor(titled([
        checkStep('a', 'Pick', 'decision', '', [['label' => '', 'target' => 'b'], ['label' => 'Other', 'target' => 'gone']]),
        checkStep('b', 'Done', 'next', 'end'),
    ])))->toBe([
        [Problem::CHOICE_NO_LABEL, 1, 'Pick', 1],
        [Problem::CHOICE_NO_TARGET, 1, 'Pick', 2],
    ]);
});

it('treats a choice pointing at end as a choice with no step', function (): void {
    expect(problemsFor(titled([
        checkStep('a', 'Pick', 'decision', '', [['label' => 'Yes', 'target' => 'end'], ['label' => 'No', 'target' => 'b']]),
        checkStep('b', 'Done'),
    ])))->toBe([[Problem::CHOICE_NO_TARGET, 1, 'Pick', 1]]);
});

it('reports a next target that is not a step, and leaves the step after it unreached', function (): void {
    expect(problemsFor(titled([
        checkStep('a', 'First', 'next', 'gone'),
        checkStep('b', 'Second'),
    ])))->toBe([
        [Problem::NEXT_NO_TARGET, 1, 'First', 0],
        [Problem::UNREACHABLE, 2, 'Second', 0],
        [Problem::NO_END, 0, '', 0],
    ]);
});

it('reports targets that name a removed step', function (): void {
    // Remove the step that a next step and a choice point to
    $data = flowchartFixture('referral');
    /** @var list<array{id: string, type: string, next: string, choices: list<array{target: string}>}> $steps */
    $steps = $data['steps'];
    $targets = array_merge(...array_map(static fn (array $step): array => $step['type'] === 'decision' ? array_column($step['choices'], 'target') : [$step['next']], $steps));
    $removed = null;
    foreach ($steps as $index => $step) {
        if ($index > 0 && in_array($step['id'], $targets, true)) {
            $removed = $step['id'];
            unset($steps[$index]);

            break;
        }
    }

    $problems = problemsFor([...$data, 'steps' => array_values($steps)]);

    // Expect a missing-target problem for each arrow that pointed at it
    expect($removed)->not->toBeNull()
        ->and(array_values(array_filter(array_column($problems, 0), static fn (string $code): bool => in_array($code, [Problem::CHOICE_NO_TARGET, Problem::NEXT_NO_TARGET], true))))
        ->toHaveCount(count(array_keys($targets, $removed, true)));
});

it('counts a decision with no choices as too few', function (): void {
    expect(problemsFor(titled([checkStep('a', 'Pick', 'decision'), checkStep('b', 'Done')])))->toBe([
        [Problem::TOO_FEW_CHOICES, 1, 'Pick', 0],
        [Problem::UNREACHABLE, 2, 'Done', 0],
        [Problem::NO_END, 0, '', 0],
    ]);
});

it('reaches a step only through a jump, a choice, or the step above', function (): void {
    expect(problemsFor(titled([
        checkStep('a', 'Start', 'next', 'c'),
        checkStep('b', 'Skipped'),
        checkStep('c', 'Pick', 'decision', '', [['label' => 'Yes', 'target' => 'd'], ['label' => 'No', 'target' => 'a']]),
        checkStep('d', 'Done', 'next', 'end'),
    ])))->toBe([[Problem::UNREACHABLE, 2, 'Skipped', 0]]);
});

it('accepts a decision whose other branch rejoins the main path', function (): void {
    expect(problemsFor(titled([
        checkStep('a', 'Pick', 'decision', '', [['label' => 'Yes', 'target' => 'b'], ['label' => 'No', 'target' => 'c']]),
        checkStep('b', 'Side step'),
        checkStep('c', 'Main path'),
        checkStep('d', 'Done'),
    ])))->toBe([]);
});

it('accepts a decision that loops back with one way out', function (): void {
    expect(problemsFor(titled([
        checkStep('a', 'Try'),
        checkStep('b', 'Did it work?', 'decision', '', [['label' => 'No', 'target' => 'a'], ['label' => 'Yes', 'target' => 'c']]),
        checkStep('c', 'Done', 'next', 'end'),
    ])))->toBe([])
        ->and(problemsFor(flowchartFixture('loop')))->toBe([]);
});

it('reaches steps found late in the walk, after a jump back', function (): void {
    // The first step jumps to the last, which jumps back to the middle
    expect(problemsFor(titled([
        checkStep('a', 'Start', 'next', 'd'),
        checkStep('b', 'Middle', 'next', 'end'),
        checkStep('c', 'Unused'),
        checkStep('d', 'Last', 'next', 'b'),
    ])))->toBe([[Problem::UNREACHABLE, 3, 'Unused', 0]]);
});

it('reads the first of two steps that share an id, and none with an empty id', function (): void {
    $steps = Sanitizer::sanitize(titled([checkStep(''), checkStep('a'), checkStep('a'), checkStep('b')]))['flowchart']->steps;

    expect(Checker::positions($steps))->toBe(['a' => 1, 'b' => 3]);
});

it('works out where a next step goes', function (string $next, int $index, int|string|null $expected): void {
    $steps = Sanitizer::sanitize(titled([checkStep('a'), checkStep('b', 'Step', 'next', $next), checkStep('c')]))['flowchart']->steps;

    expect(Checker::nextOf($steps, $index, Checker::positions($steps)))->toBe($expected);
})->with([
    'the step below' => ['', 1, 2],
    // Literals, not Step::END: a class named in a dataset loads before coverage starts.
    'the end, named' => ['end', 1, 'end'],
    'the end, from the last step' => ['', 2, 'end'],
    'a step above' => ['a', 1, 0],
    'a step that is not there' => ['gone', 1, null],
]);

it('names no step, title or choice unless given one', function (): void {
    $problem = new Problem(Problem::NO_END);

    expect([$problem->step, $problem->title, $problem->choice])->toBe([0, '', 0]);
});

it('says what is wrong and what to do, naming the step', function (string $code, int $step, string $title, int $choice, string $message): void {
    expect(new Problem($code, $step, $title, $choice)->message())->toBe($message);
})->with([
    // Literals, not Problem objects or constants: a class named in a dataset loads when the tests are collected.
    'no title' => ['no_title', 0, '', 0, 'Add a title. Screen reader users find the flowchart by it.'],
    'no steps' => ['no_steps', 0, '', 0, 'Add a step.'],
    'step with no title' => ['step_no_title', 4, '', 0, 'Step 4 has no title. Add one.'],
    'choice with no label' => ['choice_no_label', 2, 'Pick', 3, "Choice 3 of step 2, 'Pick', has no label. Add one."],
    'choice with no target' => ['choice_no_target', 2, 'Pick', 1, "Choice 1 of step 2, 'Pick', does not go to a step. Choose one."],
    'choice of an untitled step' => ['choice_no_target', 2, '', 1, 'Choice 1 of step 2 does not go to a step. Choose one.'],
    'next with no target' => ['next_no_target', 1, 'First', 0, "Step 1, 'First', goes to a step that is not in this flowchart. Choose another."],
    'too few choices' => ['too_few_choices', 3, 'Ask', 0, "Step 3, 'Ask', is a decision with fewer than two choices. Add a choice, or make it a step."],
    'unreachable' => ['unreachable', 4, 'Call the clinic', 0, "Step 4, 'Call the clinic', cannot be reached from step 1. Point a choice or a next step to it, or remove it."],
    'unreachable, untitled' => ['unreachable', 4, '', 0, 'Step 4 cannot be reached from step 1. Point a choice or a next step to it, or remove it.'],
    'no end' => ['no_end', 0, '', 0, 'No path from step 1 ends. Make at least one step the last step.'],
    'an unknown code' => ['something_else', 0, '', 0, 'something_else'],
]);

it('gives every problem in the fixtures a message that names its step', function (): void {
    // Check both fixtures with problems
    $problems = [
        ...Checker::check(Sanitizer::sanitize(flowchartFixture('invalid'))['flowchart']),
        ...Checker::check(Sanitizer::sanitize(flowchartFixture('only-loop'))['flowchart']),
    ];

    // Expect each message to name the step by number when the problem has one
    expect($problems)->toHaveCount(5);
    foreach ($problems as $problem) {
        expect($problem->message())->toContain($problem->step > 0 ? 'tep '.$problem->step : 'step 1');
    }
});
