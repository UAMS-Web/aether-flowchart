<?php

// cspell:ignore FFFD

declare(strict_types=1);

namespace UAMSWeb\Aether\Flowchart;

use UAMSWeb\Aether\Flowchart\Model\Flowchart;
use UAMSWeb\Aether\Flowchart\Model\Step;

/**
 * A flowchart drawn as an SVG string, from the steps alone.
 *
 * Decisions are diamonds, steps that end the flowchart stadium shapes, and the
 * rest rounded boxes. Steps sit in layers from top to bottom: a step goes one
 * layer below the lowest step above it in the list that leads to it. Every
 * arrow leaves its step at the bottom and enters its target at the top. Its
 * horizontal runs keep to the gaps between layers, each on a track of its own,
 * and an arrow that skips a layer or goes back up the list climbs or drops in a
 * lane beside the chart: on the right going down, on the left going back up. So
 * no arrow crosses a step, and a step that leads to itself draws a loop.
 *
 * A choice label sits on its arrow just above the target, in a slot of its own:
 * a step is drawn wide enough for the labels of every arrow into it, side by
 * side, so labels never overlap each other or leave the chart.
 *
 * Text widths are estimated from Arial's character widths with a margin, since
 * PHP cannot measure text; the browser check in `tests/browser/` holds the
 * estimate to what a browser draws. The output holds only shapes, lines and
 * `text` elements: no script, `foreignObject`, event attribute or external
 * reference. The class makes no Statamic or Laravel call.
 *
 * @phpstan-type Size array{w: float, h: float, lines: non-empty-list<string>, shape: string}
 * @phpstan-type Edge array{from: int, to: int, label: string}
 */
final class ChartSvg
{
    /**
     * The layout's version, part of the cache key and not of the fingerprint.
     *
     * Raise it on purpose when a layout change should reach published charts;
     * until then, a cached chart is served as it was drawn.
     */
    public const int LAYOUT_VERSION = 1;

    /**
     * The font stack every label is set in.
     */
    public const string FONT = 'Arial, Helvetica, sans-serif';

    /**
     * Step border color: UAMS Cardinal, 7.7:1 on white.
     */
    public const string BORDER = '#9D2235';

    /**
     * Arrow color, 6.7:1 on white.
     */
    public const string CONNECTOR = '#5D5B5C';

    /**
     * Text color, 16.1:1 on white.
     */
    public const string TEXT = '#212121';

    /**
     * Step fill color.
     */
    public const string FILL = '#FAF8F9';

    /**
     * Step title size and line height, in pixels.
     */
    private const int TITLE_SIZE = 14;

    private const int TITLE_LINE = 18;

    /**
     * Choice label size and line height, in pixels.
     */
    private const int LABEL_SIZE = 13;

    private const int LABEL_LINE = 16;

    /**
     * The widest a line of text may be in a box, a diamond and a choice label.
     */
    private const int BOX_TEXT = 200;

    private const int DECISION_TEXT = 150;

    private const int LABEL_TEXT = 120;

    /**
     * Space between a box's border and its text, across and down.
     */
    private const int PAD_X = 16;

    private const int PAD_Y = 12;

    /**
     * The smallest a step is drawn.
     */
    private const int MIN_WIDTH = 120;

    private const int MIN_HEIGHT = 44;

    /**
     * Space between steps in a layer, between side lanes, and around the chart.
     */
    private const int NODE_GAP = 40;

    private const int LANE_GAP = 20;

    private const int MARGIN = 16;

    /**
     * The space between two horizontal runs in a gap, and above and below them.
     */
    private const int TRACK = 8;

    private const int GAP_PAD = 12;

    /**
     * The smallest gap between two layers.
     */
    private const int MIN_GAP = 40;

    /**
     * The width a slot takes on a step's top edge when its arrow has no label, and the space between slots.
     */
    private const int MIN_SLOT = 16;

    private const int SLOT_GAP = 8;

    /**
     * An arrowhead's length; its half width is half that.
     */
    private const int ARROW = 8;

    /**
     * The margin applied to every estimated text width.
     */
    private const float WIDTH_MARGIN = 1.1;

    /**
     * Arial's advance widths for the printable ASCII characters, in thousandths of an em, from the space.
     */
    private const array ASCII_WIDTHS = [
        278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
        1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
        333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556,
        556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584,
    ];

    /**
     * The key a drawn chart is cached under: the steps' fingerprint and the layout version.
     *
     * @param  string  $fingerprint  The steps' fingerprint, from `Fingerprint::of()`.
     * @param  int  $version  The layout version; the current one unless a test says otherwise.
     * @return string The cache key.
     */
    public static function cacheKey(string $fingerprint, int $version = self::LAYOUT_VERSION): string
    {
        return 'aether-flowchart:chart:v'.$version.':'.$fingerprint;
    }

    /**
     * The flowchart as an SVG document.
     *
     * @param  Flowchart  $flowchart  The sanitized flowchart.
     * @return string The SVG.
     */
    public static function draw(Flowchart $flowchart): string
    {
        $steps = $flowchart->steps;
        $count = count($steps);
        if ($count === 0) {
            return self::document(2.0 * self::MARGIN, 2.0 * self::MARGIN, '');
        }

        // Find the arrows, each step's layer, and the order of the steps in each layer
        $edges = self::edges($steps);
        $layers = self::layers($count, $edges);
        $rows = self::rows($layers, $edges);
        $last = max($layers);

        // Sort the arrows: straight to the next layer, or by a lane on the right (down the list) or the left (back up it)
        $kinds = [];
        $right = [];
        $left = [];
        foreach ($edges as $number => $edge) {
            $forward = $edge['to'] > $edge['from'];
            $kinds[$number] = match (true) {
                $forward && $layers[$edge['to']] === $layers[$edge['from']] + 1 => 'down',
                $forward => 'right',
                default => 'left',
            };
            if ($kinds[$number] === 'right') {
                $right[] = $number;
            } elseif ($kinds[$number] === 'left') {
                $left[] = $number;
            }
        }

        // Size each step, wide enough for the labels of every arrow into it
        $incoming = array_fill(0, $count, []);
        foreach ($edges as $number => $edge) {
            $incoming[$edge['to']][] = $number;
        }

        $positions = Checker::positions($steps);
        $sizes = [];
        foreach ($steps as $index => $step) {
            $end = ! $step->isDecision() && Checker::nextOf($steps, $index, $positions) === Step::END;
            $slots = array_map(static fn (int $number): float => self::slotWidth($edges[$number]['label']), $incoming[$index]);
            $sizes[] = self::size($step, $end, $slots);
        }

        // Give each lane its distance from the steps, the shortest arrows nearest
        $leftLanes = self::lanes($left, $edges, $layers);
        $rightLanes = self::lanes($right, $edges, $layers);
        $leftWidth = $leftLanes === [] ? 0.0 : self::LANE_GAP * (count($leftLanes) + 1);
        $rightWidth = $rightLanes === [] ? 0.0 : self::LANE_GAP * (count($rightLanes) + 1);

        // Each horizontal run takes a track in a gap: gap g lies below layer g, and gap -1 above the first layer
        $gaps = range(-1, $last);
        $runs = array_fill_keys($gaps, []);
        foreach ($edges as $number => $edge) {
            $runs[$layers[$edge['from']]][] = [$number, 'out'];
            if ($kinds[$number] !== 'down') {
                $runs[$layers[$edge['to']] - 1][] = [$number, 'in'];
            }
        }

        // Each gap ends in a band for the labels of the arrows into the layer below it
        $bands = array_fill_keys($gaps, 0.0);
        foreach ($edges as $edge) {
            if ($edge['label'] !== '') {
                $gap = $layers[$edge['to']] - 1;
                $bands[$gap] = max($bands[$gap], self::labelHeight($edge['label']));
            }
        }

        // Lay out the gaps and layers from the top, and place each layer's steps across
        // Every row is at least MIN_WIDTH wide, so a start a little above or below zero is never the widest
        // @pest-mutate-ignore: IncrementFloat,DecrementFloat
        $content = 0.0;
        foreach ($rows as $row) {
            $content = max($content, self::rowWidth($row, $sizes));
        }

        $x = [];
        $y = [];
        $tracks = [];
        $bandTops = [];
        $top = self::MARGIN;
        foreach ($gaps as $gap) {
            // The gap: its tracks, then its label band, then room for the arrowheads
            $used = count($runs[$gap]);
            foreach ($runs[$gap] as $track => [$number, $end]) {
                $tracks[$number][$end] = $top + self::GAP_PAD + self::TRACK * $track;
            }

            $bandTops[$gap] = $top + self::GAP_PAD + self::TRACK * ($used - 1) + self::GAP_PAD;
            $height = $used === 0 && $bands[$gap] === 0.0 ? 0.0 : $bandTops[$gap] - $top + $bands[$gap] + self::GAP_PAD;
            if ($gap >= 0 && $gap < $last) {
                $height = max(self::MIN_GAP, $height);
            }

            $top += $height;

            // The layer below the gap, its steps centered down and across; the last gap has none
            if ($gap < $last) {
                $row = $rows[$gap + 1];
                $tallest = max(array_map(static fn (int $index): float => $sizes[$index]['h'], $row));
                $across = self::MARGIN + $leftWidth + ($content - self::rowWidth($row, $sizes)) / 2;
                foreach ($row as $index) {
                    $x[$index] = $across;
                    $y[$index] = $top + ($tallest - $sizes[$index]['h']) / 2;
                    $across += $sizes[$index]['w'] + self::NODE_GAP;
                }

                $top += $tallest;
            }
        }

        $width = 2 * self::MARGIN + $leftWidth + $content + $rightWidth;
        $height = $top + self::MARGIN;

        // Order the slots on each step's top edge by where their arrows come from, left to right: the left
        // lanes from the farthest in, then the arrows from the layer above by their steps' order across
        // (a layer's steps never overlap, so their left edges order them), then the right lanes from the nearest
        $entries = [];
        foreach ($incoming as $index => $numbers) {
            $from = ['left' => [], 'down' => [], 'right' => []];
            foreach ($numbers as $number) {
                $from[$kinds[$number]][$number] = match ($kinds[$number]) {
                    'left' => $leftLanes[$number],
                    'right' => $rightLanes[$number],
                    default => $x[$edges[$number]['from']],
                };
            }

            arsort($from['left']);
            asort($from['down']);
            asort($from['right']);
            $numbers = [...array_keys($from['left']), ...array_keys($from['down']), ...array_keys($from['right'])];
            $widths = array_map(static fn (int $number): float => self::slotWidth($edges[$number]['label']), $numbers);
            $across = $x[$index] + $sizes[$index]['w'] / 2 - (array_sum($widths) + self::SLOT_GAP * (count($widths) - 1)) / 2;
            foreach ($numbers as $slot => $number) {
                $entries[$number] = $across + $widths[$slot] / 2;
                $across += $widths[$slot] + self::SLOT_GAP;
            }
        }

        // Draw the arrows first, so the steps and labels sit on top of them
        $parts = '';
        $labels = '';
        foreach ($edges as $number => $edge) {
            $source = $edge['from'];
            $target = $edge['to'];
            $sx = $x[$source] + $sizes[$source]['w'] / 2;
            $sy = $y[$source] + $sizes[$source]['h'];
            $tx = $entries[$number];
            $ty = self::entryY($sizes[$target], $x[$target], $y[$target], $tx);
            $out = $tracks[$number]['out'] ?? $sy;
            $points = [[$sx, $sy], [$sx, $out]];
            if ($kinds[$number] !== 'down') {
                $lane = $kinds[$number] === 'right'
                    ? self::MARGIN + $leftWidth + $content + $rightLanes[$number]
                    : self::MARGIN + $leftWidth - $leftLanes[$number];
                $in = $tracks[$number]['in'] ?? $out;
                $points[] = [$lane, $out];
                $points[] = [$lane, $in];
                $points[] = [$tx, $in];
            } else {
                $points[] = [$tx, $out];
            }

            $points[] = [$tx, $ty - self::ARROW];
            $parts .= self::line($points).self::arrowhead($tx, $ty);
            if ($edge['label'] !== '') {
                $band = $layers[$target] - 1;
                $labels .= self::label($edge['label'], $tx, $bandTops[$band] + $bands[$band] / 2);
            }
        }

        // Draw each step, then the labels over the arrows
        foreach ($sizes as $index => $size) {
            $parts .= self::shape($size, $x[$index], $y[$index]);
        }

        return self::document($width, $height, $parts.$labels);
    }

    /**
     * A text's lines, each no wider than a width, breaking between words and inside a word too long for a line.
     *
     * @param  string  $text  The text.
     * @param  float  $max  The widest a line may be, in pixels.
     * @param  int  $size  The font size, in pixels.
     * @return non-empty-list<string> The lines; one empty line for empty text.
     */
    public static function lines(string $text, float $max, int $size): array
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', trim($text)) ?: [] as $word) {
            // Break a word too long for a line into the longest pieces that fit, a letter at least; each full
            // piece takes a line of its own, and the rest of the word goes on as a word
            $pieces = [];
            $piece = '';
            foreach (mb_str_split($word) as $letter) {
                // A width is a sum over the letters, so their order cannot change it
                // @pest-mutate-ignore: ConcatSwitchSides
                if ($piece !== '' && self::width($piece.$letter, $size) > $max) {
                    $pieces[] = $piece;
                    $piece = '';
                }

                $piece .= $letter;
            }

            if ($pieces !== []) {
                if ($line !== '') {
                    $lines[] = $line;
                    $line = '';
                }

                array_push($lines, ...$pieces);
                $word = $piece;
            }

            // Add the word to the line, or start a new one
            $candidate = $line === '' ? $word : $line.' '.$word;
            if ($line !== '' && self::width($candidate, $size) > $max) {
                $lines[] = $line;
                $candidate = $word;
            }

            $line = $candidate;
        }

        $lines[] = $line;

        return $lines;
    }

    /**
     * A text's estimated width in Arial, with the margin, in pixels.
     *
     * A character outside printable ASCII counts as a wide letter, and a CJK or emoji character as a full em or more.
     *
     * @param  string  $text  The text.
     * @param  int  $size  The font size, in pixels.
     * @return float The width.
     */
    public static function width(string $text, int $size): float
    {
        $units = 0;
        foreach (mb_str_split($text) as $character) {
            $units += self::units(mb_ord($character));
        }

        return $units * $size / 1000 * self::WIDTH_MARGIN;
    }

    /**
     * A character's advance in thousandths of an em: Arial's for printable ASCII, a full em for CJK,
     * more for emoji, and a wide letter's for anything else.
     *
     * @param  int  $code  The character's code point.
     * @return int The advance.
     */
    private static function units(int $code): int
    {
        if ($code >= 0x20 && $code <= 0x7E) {
            return self::ASCII_WIDTHS[$code - 0x20];
        }

        if ($code >= 0x1F000) {
            return 1250;
        }

        if (($code >= 0x1100 && $code <= 0x115F) || ($code >= 0x2E80 && $code <= 0xA4CF) || ($code >= 0xAC00 && $code <= 0xD7A3) || ($code >= 0xF900 && $code <= 0xFAFF) || ($code >= 0xFE30 && $code <= 0xFE4F) || ($code >= 0xFF00 && $code <= 0xFF60) || ($code >= 0xFFE0 && $code <= 0xFFE6)) {
            return 1000;
        }

        return 722;
    }

    /**
     * The arrows between steps: each next step's and each choice's, to a step that exists.
     *
     * @param  list<Step>  $steps  The steps.
     * @return list<Edge> The arrows, in step and choice order.
     */
    private static function edges(array $steps): array
    {
        $positions = Checker::positions($steps);
        $edges = [];
        foreach ($steps as $index => $step) {
            if ($step->isDecision()) {
                foreach ($step->choices as $choice) {
                    if (isset($positions[$choice->target])) {
                        $edges[] = ['from' => $index, 'to' => $positions[$choice->target], 'label' => $choice->label];
                    }
                }

                continue;
            }

            $next = Checker::nextOf($steps, $index, $positions);
            if (is_int($next)) {
                $edges[] = ['from' => $index, 'to' => $next, 'label' => ''];
            }
        }

        return $edges;
    }

    /**
     * A step's shape and size: wide enough for its text and for the slots of the arrows into it.
     *
     * @param  Step  $step  The step.
     * @param  bool  $end  Whether the step ends the flowchart: set to end, or the last step leading to the step below.
     * @param  list<float>  $slots  The width of each arrow's slot on the step's top edge.
     * @return Size The step's size.
     */
    private static function size(Step $step, bool $end, array $slots): array
    {
        $need = array_sum($slots) + self::SLOT_GAP * (count($slots) - 1);

        // A decision is a diamond that holds its text box, and whose slots stay on the middle half of its top edges
        if ($step->isDecision()) {
            $lines = self::lines($step->title, self::DECISION_TEXT, self::TITLE_SIZE);
            [$textWidth, $textHeight] = self::textBox($lines, self::TITLE_SIZE, self::TITLE_LINE);

            return ['w' => max(self::MIN_WIDTH, 2 * $textWidth + 24, 2 * $need), 'h' => max(72, 2 * $textHeight + 24), 'lines' => $lines, 'shape' => 'decision'];
        }

        // A box, or a stadium whose round ends are kept clear of the text and the slots
        $lines = self::lines($step->title, self::BOX_TEXT, self::TITLE_SIZE);
        [$textWidth, $textHeight] = self::textBox($lines, self::TITLE_SIZE, self::TITLE_LINE);
        $height = max(self::MIN_HEIGHT, $textHeight + 2 * self::PAD_Y);
        $ends = $end ? $height : 2.0 * self::SLOT_GAP;

        return ['w' => max(self::MIN_WIDTH, $textWidth + 2 * self::PAD_X + ($end ? $height : 0), $need + $ends), 'h' => $height, 'lines' => $lines, 'shape' => $end ? 'end' : 'box'];
    }

    /**
     * Where an arrow arriving straight down at a point across meets a step's outline.
     *
     * @param  Size  $size  The step's size.
     * @param  float  $x  The step's left edge.
     * @param  float  $y  The step's top edge.
     * @param  float  $across  The arrow's position across.
     * @return float The point down.
     */
    private static function entryY(array $size, float $x, float $y, float $across): float
    {
        if ($size['shape'] !== 'decision') {
            return $y;
        }

        return $y + $size['h'] / 2 * abs($across - ($x + $size['w'] / 2)) / ($size['w'] / 2);
    }

    /**
     * The width a slot takes on a step's top edge: its label's, or the least a slot takes.
     *
     * @param  string  $label  The arrow's label.
     * @return float The width.
     */
    private static function slotWidth(string $label): float
    {
        return max(self::MIN_SLOT, self::labelWidth($label));
    }

    /**
     * The width and height of a block of lines.
     *
     * @param  non-empty-list<string>  $lines  The lines.
     * @param  int  $size  The font size, in pixels.
     * @param  int  $lineHeight  The line height, in pixels.
     * @return array{float, float} The width and height.
     */
    private static function textBox(array $lines, int $size, int $lineHeight): array
    {
        $width = max(array_map(static fn (string $line): float => self::width($line, $size), $lines));

        return [$width, count($lines) * $lineHeight];
    }

    /**
     * Each step's layer: one below the lowest step above it in the list that leads to it.
     *
     * @param  positive-int  $count  The number of steps.
     * @param  list<Edge>  $edges  The arrows.
     * @return non-empty-list<int> The layer of each step.
     */
    private static function layers(int $count, array $edges): array
    {
        // The arrows come in step order and arrows down the list point to a later step, so each source's
        // layer is final before any arrow out of it is read
        $layers = array_fill(0, $count, 0);
        foreach ($edges as $edge) {
            if ($edge['to'] > $edge['from']) {
                $layers[$edge['to']] = max($layers[$edge['to']], $layers[$edge['from']] + 1);
            }
        }

        // The keys are already 0 to $count - 1 in order: this only gives PHPStan back the list type
        // @pest-mutate-ignore: UnwrapArrayValues
        return array_values($layers);
    }

    /**
     * The steps in each layer, left to right: under the steps that lead to them, then in list order.
     *
     * @param  non-empty-list<int>  $layers  Each step's layer.
     * @param  list<Edge>  $edges  The arrows.
     * @return array<int, non-empty-list<int>> Step indexes by layer, from the top.
     */
    private static function rows(array $layers, array $edges): array
    {
        // A step below the first layer has a step one layer up earlier in the list, so the layers first
        // appear in order and the rows are keyed from the top
        $rows = [];
        foreach ($layers as $index => $layer) {
            $rows[$layer][] = $index;
        }

        // Order each layer by where the steps leading to it sit in the layer above
        $order = [];
        foreach ($rows as $layer => $row) {
            $keys = [];
            foreach ($row as $index) {
                $sources = [];
                foreach ($edges as $edge) {
                    // A step's own order is not set while its layer is ordered, so a loop to itself is skipped by either test
                    // @pest-mutate-ignore: SmallerToSmallerOrEqual
                    if ($edge['to'] === $index && $edge['from'] < $index && isset($order[$edge['from']])) {
                        $sources[] = $order[$edge['from']];
                    }
                }

                // Only the first layer has steps with no source above, and there every step takes this key
                // @pest-mutate-ignore: IncrementFloat,DecrementFloat
                $keys[$index] = $sources === [] ? 0.5 : array_sum($sources) / count($sources);
            }

            usort($row, static fn (int $a, int $b): int => [$keys[$a], $a] <=> [$keys[$b], $b]);
            foreach ($row as $position => $index) {
                $order[$index] = ($position + 0.5) / count($row);
            }

            $rows[$layer] = $row;
        }

        return $rows;
    }

    /**
     * A layer's width: its steps and the gaps between them.
     *
     * @param  list<int>  $row  The layer's step indexes.
     * @param  list<Size>  $sizes  The steps' sizes.
     * @return float The width.
     */
    private static function rowWidth(array $row, array $sizes): float
    {
        return array_sum(array_map(static fn (int $index): float => $sizes[$index]['w'], $row)) + self::NODE_GAP * (count($row) - 1);
    }

    /**
     * Each side lane's distance from the steps, the lane of the arrow spanning the fewest layers nearest.
     *
     * @param  list<int>  $numbers  The arrows in the lanes on one side.
     * @param  list<Edge>  $edges  The arrows.
     * @param  non-empty-list<int>  $layers  Each step's layer.
     * @return array<int, float> Each lane's distance from the steps, by arrow.
     */
    private static function lanes(array $numbers, array $edges, array $layers): array
    {
        $span = static fn (int $number): int => abs($layers[$edges[$number]['to']] - $layers[$edges[$number]['from']]);
        usort($numbers, static fn (int $a, int $b): int => [$span($a), $a] <=> [$span($b), $b]);
        $offsets = [];
        foreach ($numbers as $lane => $number) {
            $offsets[$number] = self::LANE_GAP * ($lane + 1);
        }

        return $offsets;
    }

    /**
     * A choice label's width, with its padding.
     *
     * @param  string  $label  The label.
     * @return float The width.
     */
    private static function labelWidth(string $label): float
    {
        return self::textBox(self::lines($label, self::LABEL_TEXT, self::LABEL_SIZE), self::LABEL_SIZE, self::LABEL_LINE)[0] + 6;
    }

    /**
     * A choice label's height, with its padding. Called only for a label that is not empty.
     *
     * @param  string  $label  The label.
     * @return float The height.
     */
    private static function labelHeight(string $label): float
    {
        return count(self::lines($label, self::LABEL_TEXT, self::LABEL_SIZE)) * self::LABEL_LINE + 6;
    }

    /**
     * The SVG document around its drawing, on a white ground.
     *
     * @param  float  $width  The width.
     * @param  float  $height  The height.
     * @param  string  $drawing  The shapes, lines and text.
     * @return string The SVG.
     */
    private static function document(float $width, float $height, string $drawing): string
    {
        $w = self::number($width);
        $h = self::number($height);

        return '<svg xmlns="http://www.w3.org/2000/svg" width="'.$w.'" height="'.$h.'" viewBox="0 0 '.$w.' '.$h.'">'
            .'<rect width="100%" height="100%" fill="#FFFFFF"/>'.$drawing.'</svg>';
    }

    /**
     * A step's shape and its title.
     *
     * @param  Size  $size  The step's size.
     * @param  float  $x  The step's left edge.
     * @param  float  $y  The step's top edge.
     * @return string The SVG.
     */
    private static function shape(array $size, float $x, float $y): string
    {
        [$w, $h] = [$size['w'], $size['h']];
        $stroke = ' fill="'.self::FILL.'" stroke="'.self::BORDER.'" stroke-width="2"';
        $box = '<rect x="'.self::number($x).'" y="'.self::number($y).'" width="'.self::number($w).'" height="'.self::number($h).'" rx="';
        $outline = match ($size['shape']) {
            'decision' => '<polygon points="'.self::points([[$x + $w / 2, $y], [$x + $w, $y + $h / 2], [$x + $w / 2, $y + $h], [$x, $y + $h / 2]]).'"'.$stroke.'/>',
            'end' => $box.self::number($h / 2).'"'.$stroke.'/>',
            default => $box.'10"'.$stroke.'/>',
        };

        return '<g class="step">'.$outline.self::text($size['lines'], $x + $w / 2, $y + $h / 2, self::TITLE_SIZE, self::TITLE_LINE).'</g>';
    }

    /**
     * A choice label centered on a point, on a white ground, so the arrow under it does not run through the text.
     *
     * @param  string  $label  The label.
     * @param  float  $x  The label's middle, across.
     * @param  float  $y  The label's middle, down.
     * @return string The SVG.
     */
    private static function label(string $label, float $x, float $y): string
    {
        $lines = self::lines($label, self::LABEL_TEXT, self::LABEL_SIZE);
        [$width, $height] = self::textBox($lines, self::LABEL_SIZE, self::LABEL_LINE);

        return '<g class="label"><rect x="'.self::number($x - $width / 2 - 3).'" y="'.self::number($y - $height / 2 - 3).'" width="'.self::number($width + 6).'" height="'.self::number($height + 6).'" fill="#FFFFFF"/>'
            .self::text($lines, $x, $y, self::LABEL_SIZE, self::LABEL_LINE).'</g>';
    }

    /**
     * Lines of text centered on a point.
     *
     * @param  list<string>  $lines  The lines.
     * @param  float  $x  The text's middle, across.
     * @param  float  $y  The text's middle, down.
     * @param  int  $size  The font size, in pixels.
     * @param  int  $lineHeight  The line height, in pixels.
     * @return string The SVG.
     */
    private static function text(array $lines, float $x, float $y, int $size, int $lineHeight): string
    {
        $first = $y - count($lines) * $lineHeight / 2 + ($lineHeight + $size * 0.7) / 2;
        $spans = '';
        foreach ($lines as $number => $line) {
            // An empty line, from an empty title, needs no element
            if ($line !== '') {
                $spans .= '<tspan x="'.self::number($x).'" y="'.self::number($first + $number * $lineHeight).'">'.self::escape($line).'</tspan>';
            }
        }

        return '<text font-family="'.self::FONT.'" font-size="'.$size.'" fill="'.self::TEXT.'" text-anchor="middle">'.$spans.'</text>';
    }

    /**
     * A connector through points.
     *
     * @param  list<array{float, float}>  $points  The points.
     * @return string The SVG.
     */
    private static function line(array $points): string
    {
        return '<polyline points="'.self::points($points).'" fill="none" stroke="'.self::CONNECTOR.'" stroke-width="2"/>';
    }

    /**
     * An arrowhead pointing down, with its tip on a point.
     *
     * @param  float  $x  The tip, across.
     * @param  float  $y  The tip, down.
     * @return string The SVG.
     */
    private static function arrowhead(float $x, float $y): string
    {
        $half = self::ARROW / 2;

        return '<polygon points="'.self::points([[$x, $y], [$x - $half, $y - self::ARROW], [$x + $half, $y - self::ARROW]]).'" fill="'.self::CONNECTOR.'"/>';
    }

    /**
     * Points as an SVG `points` list.
     *
     * @param  list<array{float, float}>  $points  The points.
     * @return string The list.
     */
    private static function points(array $points): string
    {
        return implode(' ', array_map(static fn (array $point): string => self::number($point[0]).','.self::number($point[1]), $points));
    }

    /**
     * A coordinate to one decimal place, without trailing zeros.
     *
     * @param  float  $value  The coordinate.
     * @return string The number.
     */
    private static function number(float $value): string
    {
        $text = rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');

        return $text === '-0' ? '0' : $text;
    }

    /**
     * Text for an XML text node: characters XML cannot hold removed, and markup characters escaped.
     *
     * @param  string  $text  The text.
     * @return string The escaped text.
     */
    private static function escape(string $text): string
    {
        $clean = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text);

        // preg_replace returns null only for text that is not UTF-8, and lines() never returns such text
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        return htmlspecialchars($clean ?? '', ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
