<?php

declare(strict_types=1);

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Psr\Log\AbstractLogger;
use UAMSWeb\Aether\Flowchart\Chart;
use UAMSWeb\Aether\Flowchart\ChartSvg;
use UAMSWeb\Aether\Flowchart\Fingerprint;
use UAMSWeb\Aether\Flowchart\Model\Flowchart;
use UAMSWeb\Aether\Flowchart\Sanitizer;

/**
 * The chart the page prints: an image source drawn once per steps and layout version, or none.
 *
 * Each test caches in its own array store, so no test sees another's drawings.
 *
 * @command  vendor/bin/pest tests/Unit/ChartTest.php
 */

/**
 * A log that keeps what it is given.
 */
final class ChartTestLog extends AbstractLogger
{
    /**
     * Each entry: its level, message and context.
     *
     * @var list<array{level: mixed, message: string, context: array<mixed>}>
     */
    public array $entries = [];

    /**
     * Keep an entry.
     *
     * @param  mixed  $level  The level.
     * @param  string|Stringable  $message  The message.
     * @param  array<mixed>  $context  The context.
     */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->entries[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
    }
}

/**
 * The stored steps of a fixture, as the field holds them.
 *
 * @param  string  $name  The fixture's name.
 * @return mixed The steps.
 */
function chartStoredSteps(string $name): mixed
{
    return flowchartFixture($name)['steps'];
}

/**
 * The sanitized flowchart of stored values.
 *
 * @param  mixed  $steps  The stored steps.
 * @return Flowchart The flowchart.
 */
function chartSanitized(mixed $steps): Flowchart
{
    return Sanitizer::sanitize(['block_heading' => 'How to get care', 'steps' => $steps])['flowchart'];
}

/**
 * A drawing routine that counts its calls and draws as the page does.
 *
 * @param  int  $calls  Counts the calls.
 * @return Closure(Flowchart): string The routine.
 */
function chartCountingDraw(int &$calls): Closure
{
    return static function (Flowchart $flowchart) use (&$calls): string {
        $calls++;

        return ChartSvg::draw($flowchart);
    };
}

it('gives the drawing of the steps as a base64 SVG data URI', function (): void {
    $steps = chartStoredSteps('referral');
    $uri = Chart::uri(chartSanitized($steps), $steps, new Repository(new ArrayStore), new ChartTestLog);

    expect($uri)->toBe('data:image/svg+xml;base64,'.base64_encode(ChartSvg::draw(chartSanitized($steps))));
});

it('draws an unchanged flowchart once, and again when a title changes or the layout version is raised', function (): void {
    $cache = new Repository(new ArrayStore);
    $log = new ChartTestLog;
    $calls = 0;
    $draw = chartCountingDraw($calls);
    $steps = chartStoredSteps('referral');
    $first = Chart::uri(chartSanitized($steps), $steps, $cache, $log, $draw);

    // The second render is served from the cache under the steps' key
    $second = Chart::uri(chartSanitized($steps), $steps, $cache, $log, $draw);
    expect($calls)->toBe(1)
        ->and($second)->toBe($first)
        ->and($cache->get(ChartSvg::cacheKey(Fingerprint::of($steps))))->toBe(ChartSvg::draw(chartSanitized($steps)));

    // One title edited is a new key, and a new drawing that holds the new title
    $edited = flowchartRetitledSteps('referral', 'See your family doctor');
    $changed = Chart::uri(chartSanitized($edited), $edited, $cache, $log, $draw);
    expect($calls)->toBe(2)
        ->and($changed)->not->toBe($first)
        ->and(base64_decode(substr((string) $changed, strlen('data:image/svg+xml;base64,')), true))->toContain('See your family doctor');

    // A raised layout version draws the unchanged steps again, and keeps both drawings
    $raised = Chart::uri(chartSanitized($steps), $steps, $cache, $log, $draw, ChartSvg::LAYOUT_VERSION + 1);
    expect($calls)->toBe(3)
        ->and($raised)->toBe($first)
        ->and($cache->has(ChartSvg::cacheKey(Fingerprint::of($steps), ChartSvg::LAYOUT_VERSION + 1)))->toBeTrue()
        ->and($log->entries)->toBe([]);
});

it('gives no chart, logs a warning and caches nothing when the drawing fails', function (): void {
    $cache = new Repository(new ArrayStore);
    $log = new ChartTestLog;
    $steps = chartStoredSteps('simple');
    $key = ChartSvg::cacheKey(Fingerprint::of($steps));
    $fail = static fn (Flowchart $flowchart): string => throw new RuntimeException('The layout broke');

    expect(Chart::uri(chartSanitized($steps), $steps, $cache, $log, $fail))->toBeNull()
        ->and($cache->has($key))->toBeFalse()
        ->and($log->entries)->toBe([[
            'level' => 'warning',
            'message' => 'The flowchart chart could not be drawn, so the page shows the text version alone.',
            'context' => ['key' => $key, 'error' => 'The layout broke'],
        ]])
        // The next page tries again, and shows the chart once it draws
        ->and(Chart::uri(chartSanitized($steps), $steps, $cache, $log))->toBe('data:image/svg+xml;base64,'.base64_encode(ChartSvg::draw(chartSanitized($steps))));
});

it('gives no chart for a drawing over 200 KB, logs a warning once, and does not draw it again', function (): void {
    $cache = new Repository(new ArrayStore);
    $log = new ChartTestLog;
    $calls = 0;
    $steps = chartStoredSteps('simple');
    $key = ChartSvg::cacheKey(Fingerprint::of($steps));
    $large = static function (Flowchart $flowchart) use (&$calls): string {
        $calls++;

        return str_repeat('x', Chart::MAX_BYTES + 1);
    };

    expect(Chart::MAX_BYTES)->toBe(204800)
        ->and(Chart::uri(chartSanitized($steps), $steps, $cache, $log, $large))->toBeNull()
        ->and(Chart::uri(chartSanitized($steps), $steps, $cache, $log, $large))->toBeNull()
        ->and($calls)->toBe(1)
        ->and($cache->get($key))->toBe('')
        ->and($log->entries)->toBe([[
            'level' => 'warning',
            'message' => 'The flowchart chart is too large to send, so the page shows the text version alone.',
            'context' => ['key' => $key, 'bytes' => 204801, 'limit' => 204800],
        ]]);
});

it('sends a drawing of exactly 200 KB', function (): void {
    $steps = chartStoredSteps('simple');
    $svg = str_repeat('x', Chart::MAX_BYTES);
    $uri = Chart::uri(chartSanitized($steps), $steps, new Repository(new ArrayStore), new ChartTestLog, static fn (Flowchart $flowchart): string => $svg);

    expect($uri)->toBe('data:image/svg+xml;base64,'.base64_encode($svg));
});
