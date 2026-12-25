<?php

declare(strict_types=1);

use UAMSWeb\Aether\Flowchart\Fingerprint;

/**
 * The fingerprint of the steps a chart is drawn from.
 *
 * The pinned hashes are what `blocks/flowchart/fingerprint.js` in
 * `UAMS-Web/uamswp-flowchart` (at `44c1bdc`) returns for each fixture's steps,
 * so the PHP port and the WordPress block agree on every fixture.
 *
 * @command  vendor/bin/pest tests/Unit/FingerprintTest.php
 */

/**
 * A fixture's stored steps.
 *
 * @param  string  $name  The fixture's file name without `.json`.
 * @return list<array{id: string, title: string, type: string, next: string, details: string, choices: list<array{label: string, target: string}>}> The steps.
 */
function fingerprintSteps(string $name): array
{
    /** @var list<array{id: string, title: string, type: string, next: string, details: string, choices: list<array{label: string, target: string}>}> */
    return flowchartFixture($name)['steps'];
}

it('gives each fixture the fingerprint the WordPress block gives it', function (string $name, string $hash): void {
    expect(Fingerprint::of(fingerprintSteps($name)))->toBe($hash);
})->with([
    ['decision', '7100d356a1eb2d3dec2e99d8593bc7995bda71ced43228cbf4be61962ab6afe5'],
    ['hostile', '8aed5e5714e1dd75b7d3d1249203bd014e35c0bcdf8a26bf4cee867a12d0d279'],
    ['invalid', '31e06cc232ce163c5489c989c98f35571998acac745ba0eef037a87f776dcc83'],
    ['limits', 'cbb8e9ce7f86f3421d6be9330fe94193c0f740965d334e523af0de4066b6f9cb'],
    ['long-text', 'b3bde6bc8bc290423bd17bcc0c32c7ffb2fe4c2549080b16ce49bc5862f4a467'],
    ['loop', 'f257f473f47cb5f11fe989f3ab8f0a96a02d9ca67ccac54d07d5e7a3a5e3cec2'],
    ['only-loop', '572bb8ff02f11cf01f1ae07392ef1db7eddeb7a5c60adab77efe9e58c2a1cfe5'],
    ['referral', '9582b42a91f651d38a2c2d76bf73a4cacc435f190fa37084e444bd7122669033'],
    ['simple', '62c1a12b92ae1d7be3d1808ff8a1424bd5a9142c3b57a0041c478fbf420d42f6'],
]);

it('tells two fixtures apart, so a hard-coded hash would fail one of them', function (): void {
    expect(Fingerprint::of(fingerprintSteps('simple')))->not->toBe(Fingerprint::of(fingerprintSteps('decision')));
});

it('changes when one choice target changes', function (): void {
    // Point the referral's "Yes" choice at the step it does not go to now
    $steps = fingerprintSteps('referral');
    $changed = $steps;
    $changed[1]['choices'][0]['target'] = 'a003';

    expect(Fingerprint::of($changed))->not->toBe(Fingerprint::of($steps));
});

it('changes when a title, a type, a next target or a label changes', function (string $field, mixed $value): void {
    $steps = fingerprintSteps('referral');
    $changed = $steps;
    if ($field === 'label') {
        $changed[1]['choices'][1]['label'] = $value;
    } else {
        $changed[2][$field] = $value;
    }

    expect(Fingerprint::of($changed))->not->toBe(Fingerprint::of($steps));
})->with([
    ['id', 'a009'],
    ['title', 'Ask for a referral today'],
    ['type', 'decision'],
    ['next', 'end'],
    ['label', 'Not yet'],
]);

it('does not change when details change', function (): void {
    // Change every step's details; the intro is not part of the steps, so it never reaches the fingerprint
    $steps = fingerprintSteps('referral');
    $changed = array_map(static function (array $step): array {
        $step['details'] = 'Different details for this step.';

        return $step;
    }, $steps);

    expect($changed)->not->toBe($steps)
        ->and(Fingerprint::of($changed))->toBe(Fingerprint::of($steps));
});

it('builds the input from each step and choice with the information separators', function (): void {
    $steps = [
        ['id' => 'a', 'title' => 'One', 'type' => 'decision', 'next' => '', 'choices' => [['label' => 'Yes', 'target' => 'b'], ['label' => 'No', 'target' => 'c']]],
        ['id' => 'b', 'title' => 'Two', 'type' => 'next', 'next' => 'end', 'choices' => []],
    ];

    expect(Fingerprint::input($steps))->toBe("1\u{1C}a\u{1F}One\u{1F}decision\u{1F}\u{1D}Yes\u{1F}b\u{1D}No\u{1F}c\u{1E}b\u{1F}Two\u{1F}next\u{1F}end")
        ->and(Fingerprint::of($steps))->toBe(hash('sha256', Fingerprint::input($steps)));
});

it('gives different fingerprints to keyed step arrays that draw different charts', function (): void {
    // The sanitizer reads a keyed array in order, so its steps are drawn and must be hashed
    expect(Fingerprint::of(['x' => ['id' => 'a', 'title' => 'Call the clinic']]))
        ->not->toBe(Fingerprint::of(['x' => ['id' => 'a', 'title' => 'Go to the emergency room']]))
        ->and(Fingerprint::of([['id' => 'a', 'choices' => ['k' => ['label' => 'Yes', 'target' => 'b']]]]))
        ->not->toBe(Fingerprint::of([['id' => 'a', 'choices' => ['k' => ['label' => 'Yes', 'target' => 'c']]]]));
});

it('reads stored values as the WordPress block does, and keyed arrays as the sanitizer does', function (mixed $steps, string $input): void {
    expect(Fingerprint::input($steps))->toBe($input);
})->with([
    'a keyed array of steps, read in order as the sanitizer reads it' => [['x' => ['id' => 'a'], 'y' => ['id' => 'b']], "1\u{1C}a\u{1F}\u{1F}\u{1F}\u{1E}b\u{1F}\u{1F}\u{1F}"],
    'a string' => ['steps', "1\u{1C}"],
    'a step that is a list' => [[['x', 'y']], "1\u{1C}\u{1F}\u{1F}\u{1F}"],
    'a step that is not an array' => [['a step', 7], "1\u{1C}\u{1F}\u{1F}\u{1F}\u{1E}\u{1F}\u{1F}\u{1F}"],
    'a choice that is not an array' => [[['id' => 'a', 'choices' => ['Yes']]], "1\u{1C}a\u{1F}\u{1F}\u{1F}\u{1D}\u{1F}"],
    'values that are not strings' => [[['id' => 7, 'title' => null, 'type' => true, 'next' => ['end'], 'choices' => [['label' => 1, 'target' => false]]]], "1\u{1C}\u{1F}\u{1F}\u{1F}\u{1D}\u{1F}"],
    'keyed choices, read in order' => [[['id' => 'a', 'choices' => ['one' => ['label' => 'Yes', 'target' => 'b']]]], "1\u{1C}a\u{1F}\u{1F}\u{1F}\u{1D}Yes\u{1F}b"],
    'a choice that is a list' => [[['id' => 'a', 'choices' => [['Yes', 'b']]]], "1\u{1C}a\u{1F}\u{1F}\u{1F}\u{1D}\u{1F}"],
    'no steps' => [[], "1\u{1C}"],
]);
