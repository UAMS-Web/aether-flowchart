<?php

// cspell:ignore FFFD

declare(strict_types=1);

namespace UAMSWeb\Aether\Flowchart;

use UAMSWeb\Aether\Flowchart\Model\Flowchart;
use UAMSWeb\Aether\Flowchart\Model\Step;

/**
 * A flowchart drawn as an SVG string, from the steps alone.
 *
 * Decisions are diamonds, other steps rounded boxes, and steps that end the
 * flowchart stadium shapes. Steps sit in layers from top to bottom: a step goes
 * one layer below the lowest step above it in the list that leads to it. An
 * arrow to the next layer goes straight down, with its choice label on it; any
 * other arrow runs in a lane beside the chart, on the right when it goes down
 * the list and on the left when it goes back up it, so no arrow crosses a step.
 *
 * Text widths are estimated from Arial's character widths with a margin, since
 * PHP cannot measure text; the browser check in `tests/browser/` holds the
 * estimate to what a browser draws. The output holds only shapes, lines and
 * `text` elements: no script, `foreignObject`, event attribute or external
 * reference. The class makes no Statamic or Laravel call.
 *
 * @phpstan-type Node array{x: float, y: float, w: float, h: float, lines: list<string>, shape: string}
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

    private const int LANE_GAP = 24;

    private const int MARGIN = 16;

    /**
     * The space between two arrows' horizontal runs in a layer gap.
     */
    private const int TRACK = 8;

    /**
     * An arrowhead's length and half width.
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
        $edges = self::edges($steps);

        // Size each step and place it in its layer
        $positions = Checker::positions($steps);
        $nodes = [];
        foreach ($steps as $index => $step) {
            $nodes[] = self::node($step, ! $step->isDecision() && Checker::nextOf($steps, $index, $positions) === Step::END);
        }

        $layers = self::layers(count($steps), $edges);
        $rows = self::rows($layers, $edges);

        // Sort the arrows: straight down to the next layer, or along a lane beside the chart
        $down = [];
        $right = [];
        $left = [];
        foreach ($edges as $edge) {
            if ($edge['to'] > $edge['from'] && $layers[$edge['to']] === $layers[$edge['from']] + 1) {
                $down[] = $edge;
            } elseif ($edge['to'] > $edge['from']) {
                $right[] = $edge;
            } else {
                $left[] = $edge;
            }
        }

        // Make room for the lanes on each side
        $leftLanes = self::lanes($left);
        $rightLanes = self::lanes($right);
        $leftWidth = $leftLanes === [] ? 0.0 : max($leftLanes) + self::LANE_GAP;
        $rightWidth = $rightLanes === [] ? 0.0 : max($rightLanes) + self::LANE_GAP;

        // Place each layer, with room between layers for the arrows that cross the gap and their labels
        $content = 0.0;
        foreach ($rows as $row) {
            $content = max($content, self::rowWidth($row, $nodes));
        }

        $top = (float) self::MARGIN;
        $tracks = [];
        foreach ($rows as $layer => $row) {
            $height = max(array_map(static fn (int $index): float => $nodes[$index]['h'], $row));
            $x = self::MARGIN + $leftWidth + ($content - self::rowWidth($row, $nodes)) / 2;
            foreach ($row as $index) {
                $nodes[$index]['x'] = $x;
                $nodes[$index]['y'] = $top + ($height - $nodes[$index]['h']) / 2;
                $x += $nodes[$index]['w'] + self::NODE_GAP;
            }

            // The gap below holds one track per arrow into the next layer, then the tallest label
            $into = array_values(array_filter($down, static fn (array $edge): bool => $layers[$edge['to']] === $layer + 1));
            $labels = array_map(static fn (array $edge): float => self::labelHeight($edge['label']), $into);
            $tracks[$layer] = $top + $height + 16;
            $top += $height + max(48, 16 + self::TRACK * count($into) + 12 + ($labels === [] ? 0 : max($labels)) + 16);
        }

        // The chart ends below the lowest step
        $width = self::MARGIN * 2 + $leftWidth + $content + $rightWidth;
        $height = self::MARGIN * 2 + max([0.0, ...array_map(static fn (array $node): float => $node['y'] + $node['h'] - self::MARGIN, $nodes)]);

        // Draw the arrows first, so the steps and labels sit on top of them
        $parts = [];
        $labels = [];
        $entries = self::entries($down);
        foreach ($down as $number => $edge) {
            $source = $nodes[$edge['from']];
            $target = $nodes[$edge['to']];
            [$slot, $count] = $entries[$number];
            $sx = $source['x'] + $source['w'] / 2;
            $sy = $source['y'] + $source['h'];
            $tx = $target['shape'] === 'decision' ? $target['x'] + $target['w'] / 2 : $target['x'] + $target['w'] * ($slot + 1) / ($count + 1);
            $ty = $target['y'];
            $track = $tracks[$layers[$edge['from']]] + self::TRACK * self::trackOf($down, $number, $layers);
            $parts[] = self::line([[$sx, $sy], [$sx, $track], [$tx, $track], [$tx, $ty - self::ARROW]]);
            $parts[] = self::arrowhead($tx, $ty, 'down');
            if ($edge['label'] !== '') {
                $labels[] = self::label($edge['label'], $tx, ($track + $ty) / 2 + 2, 'middle');
            }
        }

        foreach ([[$right, $rightLanes, 1], [$left, $leftLanes, -1]] as [$lane, $offsets, $side]) {
            foreach ($lane as $number => $edge) {
                $source = $nodes[$edge['from']];
                $target = $nodes[$edge['to']];
                $edgeX = static fn (array $node): float => $side === 1 ? $node['x'] + $node['w'] : $node['x'];
                $laneX = $side === 1
                    ? self::MARGIN + $leftWidth + $content + $offsets[$number]
                    : self::MARGIN + $leftWidth - $offsets[$number];
                $sy = $source['y'] + $source['h'] / 2;
                $ty = $target['y'] + $target['h'] / 2;
                $tx = $edgeX($target);
                $parts[] = self::line([[$edgeX($source), $sy], [$laneX, $sy], [$laneX, $ty], [$tx + $side * self::ARROW, $ty]]);
                $parts[] = self::arrowhead($tx, $ty, $side === 1 ? 'left' : 'right');
                if ($edge['label'] !== '') {
                    $labels[] = self::label($edge['label'], $laneX + $side * 6, ($sy + $ty) / 2, $side === 1 ? 'start' : 'end');
                }
            }
        }

        // Draw each step, then the labels over the arrows
        foreach ($nodes as $node) {
            $parts[] = self::shape($node);
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" width="'.self::number($width).'" height="'.self::number($height).'" viewBox="0 0 '.self::number($width).' '.self::number($height).'">'
            .'<rect width="100%" height="100%" fill="#FFFFFF"/>'
            .implode('', $parts)
            .implode('', $labels)
            .'</svg>';
    }

    /**
     * A text's lines, each no wider than a width, breaking between words and inside a word too long for a line.
     *
     * @param  string  $text  The text.
     * @param  float  $max  The widest a line may be, in pixels.
     * @param  int  $size  The font size, in pixels.
     * @return list<string> The lines; one empty line for empty text.
     */
    public static function lines(string $text, float $max, int $size): array
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', trim($text)) ?: [] as $word) {
            // Break a word too long for a line of its own
            while ($word !== '' && self::width($word, $size) > $max) {
                $cut = 1;
                while ($cut < mb_strlen($word) && self::width(mb_substr($word, 0, $cut + 1), $size) <= $max) {
                    $cut++;
                }

                if ($line !== '') {
                    $lines[] = $line;
                    $line = '';
                }

                $lines[] = mb_substr($word, 0, $cut);
                $word = mb_substr($word, $cut);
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
            $code = mb_ord($character);
            $units += match (true) {
                $code >= 0x20 && $code <= 0x7E => self::ASCII_WIDTHS[$code - 0x20],
                $code >= 0x1F000 => 1250,
                ($code >= 0x1100 && $code <= 0x115F) || ($code >= 0x2E80 && $code <= 0xA4CF) || ($code >= 0xAC00 && $code <= 0xD7A3) || ($code >= 0xF900 && $code <= 0xFAFF) || ($code >= 0xFE30 && $code <= 0xFE4F) || ($code >= 0xFF00 && $code <= 0xFF60) || ($code >= 0xFFE0 && $code <= 0xFFE6) => 1000,
                default => 722,
            };
        }

        return $units * $size / 1000 * self::WIDTH_MARGIN;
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
     * A step's shape and size, before it is placed.
     *
     * @param  Step  $step  The step.
     * @param  bool  $end  Whether the step ends the flowchart: set to end, or the last step leading to the step below.
     * @return Node The step's node, at the origin.
     */
    private static function node(Step $step, bool $end): array
    {
        // A decision is a diamond wide and tall enough that its text box fits inside it
        if ($step->isDecision()) {
            $lines = self::lines($step->title, self::DECISION_TEXT, self::TITLE_SIZE);
            [$textWidth, $textHeight] = self::textBox($lines, self::TITLE_SIZE, self::TITLE_LINE);

            return ['x' => 0.0, 'y' => 0.0, 'w' => max(self::MIN_WIDTH, 2 * $textWidth + 24), 'h' => max(72, 2 * $textHeight + 24), 'lines' => $lines, 'shape' => 'decision'];
        }

        // A box, or a stadium whose round ends are kept clear of the text
        $lines = self::lines($step->title, self::BOX_TEXT, self::TITLE_SIZE);
        [$textWidth, $textHeight] = self::textBox($lines, self::TITLE_SIZE, self::TITLE_LINE);
        $height = max(self::MIN_HEIGHT, $textHeight + 2 * self::PAD_Y);

        return ['x' => 0.0, 'y' => 0.0, 'w' => max(self::MIN_WIDTH, $textWidth + 2 * self::PAD_X + ($end ? $height : 0)), 'h' => $height, 'lines' => $lines, 'shape' => $end ? 'end' : 'box'];
    }

    /**
     * The width and height of a block of lines.
     *
     * @param  list<string>  $lines  The lines.
     * @param  int  $size  The font size, in pixels.
     * @param  int  $lineHeight  The line height, in pixels.
     * @return array{float, float} The width and height.
     */
    private static function textBox(array $lines, int $size, int $lineHeight): array
    {
        $width = max(array_map(static fn (string $line): float => self::width($line, $size), $lines));

        return [$width, (float) (count($lines) * $lineHeight)];
    }

    /**
     * Each step's layer: one below the lowest step above it in the list that leads to it.
     *
     * @param  int  $count  The number of steps.
     * @param  list<Edge>  $edges  The arrows.
     * @return list<int> The layer of each step.
     */
    private static function layers(int $count, array $edges): array
    {
        // Arrows down the list always point to a later step, so list order visits every source first
        $layers = array_fill(0, $count, 0);
        foreach (range(0, max(0, $count - 1)) as $index) {
            foreach ($edges as $edge) {
                if ($edge['from'] === $index && $edge['to'] > $index) {
                    $layers[$edge['to']] = max($layers[$edge['to']], $layers[$index] + 1);
                }
            }
        }

        return $count === 0 ? [] : $layers;
    }

    /**
     * The steps in each layer, left to right: under the steps that lead to them, then in list order.
     *
     * @param  list<int>  $layers  Each step's layer.
     * @param  list<Edge>  $edges  The arrows.
     * @return array<int, list<int>> Step indexes by layer, from the top.
     */
    private static function rows(array $layers, array $edges): array
    {
        $rows = [];
        foreach ($layers as $index => $layer) {
            $rows[$layer][] = $index;
        }

        ksort($rows);

        // Order each layer by where the steps leading to it sit in the layer above
        $order = [];
        foreach ($rows as $layer => $row) {
            $keys = [];
            foreach ($row as $index) {
                $sources = [];
                foreach ($edges as $edge) {
                    if ($edge['to'] === $index && $edge['from'] < $index && isset($order[$edge['from']])) {
                        $sources[] = $order[$edge['from']];
                    }
                }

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
     * @param  list<Node>  $nodes  The nodes.
     * @return float The width.
     */
    private static function rowWidth(array $row, array $nodes): float
    {
        return array_sum(array_map(static fn (int $index): float => $nodes[$index]['w'], $row)) + self::NODE_GAP * (count($row) - 1);
    }

    /**
     * Each side lane's distance from the chart, leaving room for the label of the lane before it.
     *
     * @param  list<Edge>  $edges  The arrows in the lanes, nearest first.
     * @return list<float> Each lane's distance from the edge of the steps.
     */
    private static function lanes(array $edges): array
    {
        $offsets = [];
        $offset = 0.0;
        foreach ($edges as $edge) {
            $offset += self::LANE_GAP;
            $offsets[] = $offset;
            if ($edge['label'] !== '') {
                $offset += 6 + self::labelWidth($edge['label']);
            }
        }

        return $offsets;
    }

    /**
     * Where each arrow down enters its step: its slot and the number of arrows into that step.
     *
     * @param  list<Edge>  $down  The arrows down to the next layer.
     * @return list<array{int, int}> The slot and count, by arrow.
     */
    private static function entries(array $down): array
    {
        $counts = array_count_values(array_column($down, 'to'));
        $seen = [];
        $entries = [];
        foreach ($down as $edge) {
            $slot = $seen[$edge['to']] ?? 0;
            $seen[$edge['to']] = $slot + 1;
            $entries[] = [$slot, $counts[$edge['to']]];
        }

        return $entries;
    }

    /**
     * An arrow's track in its layer gap: how many arrows from the same layer come before it.
     *
     * @param  list<Edge>  $down  The arrows down to the next layer.
     * @param  int  $number  The arrow's position in that list.
     * @param  list<int>  $layers  Each step's layer.
     * @return int The track, from 0.
     */
    private static function trackOf(array $down, int $number, array $layers): int
    {
        $track = 0;
        foreach (array_slice($down, 0, $number) as $edge) {
            if ($layers[$edge['from']] === $layers[$down[$number]['from']]) {
                $track++;
            }
        }

        return $track;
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
     * A choice label's height, with its padding, or 0 for no label.
     *
     * @param  string  $label  The label.
     * @return float The height.
     */
    private static function labelHeight(string $label): float
    {
        return $label === '' ? 0.0 : count(self::lines($label, self::LABEL_TEXT, self::LABEL_SIZE)) * self::LABEL_LINE + 6;
    }

    /**
     * A step's shape and its title.
     *
     * @param  Node  $node  The placed node.
     * @return string The SVG.
     */
    private static function shape(array $node): string
    {
        [$x, $y, $w, $h] = [$node['x'], $node['y'], $node['w'], $node['h']];
        $stroke = ' fill="'.self::FILL.'" stroke="'.self::BORDER.'" stroke-width="2"';
        $outline = match ($node['shape']) {
            'decision' => '<polygon points="'.self::points([[$x + $w / 2, $y], [$x + $w, $y + $h / 2], [$x + $w / 2, $y + $h], [$x, $y + $h / 2]]).'"'.$stroke.'/>',
            'end' => '<rect x="'.self::number($x).'" y="'.self::number($y).'" width="'.self::number($w).'" height="'.self::number($h).'" rx="'.self::number($h / 2).'"'.$stroke.'/>',
            default => '<rect x="'.self::number($x).'" y="'.self::number($y).'" width="'.self::number($w).'" height="'.self::number($h).'" rx="10"'.$stroke.'/>',
        };

        return '<g class="step">'.$outline.self::text($node['lines'], $x + $w / 2, $y + $h / 2, self::TITLE_SIZE, self::TITLE_LINE, 'middle').'</g>';
    }

    /**
     * A choice label on a white ground, so the arrow under it does not run through the text.
     *
     * @param  string  $label  The label.
     * @param  float  $x  Where the label is anchored across.
     * @param  float  $y  The label's middle, down.
     * @param  string  $anchor  `start`, `middle` or `end`.
     * @return string The SVG.
     */
    private static function label(string $label, float $x, float $y, string $anchor): string
    {
        $lines = self::lines($label, self::LABEL_TEXT, self::LABEL_SIZE);
        [$width, $height] = self::textBox($lines, self::LABEL_SIZE, self::LABEL_LINE);
        $left = match ($anchor) {
            'start' => $x,
            'end' => $x - $width,
            default => $x - $width / 2,
        };

        return '<g class="label"><rect x="'.self::number($left - 3).'" y="'.self::number($y - $height / 2 - 3).'" width="'.self::number($width + 6).'" height="'.self::number($height + 6).'" fill="#FFFFFF"/>'
            .self::text($lines, $x, $y, self::LABEL_SIZE, self::LABEL_LINE, $anchor).'</g>';
    }

    /**
     * Lines of text centered down on a point.
     *
     * @param  list<string>  $lines  The lines.
     * @param  float  $x  Where the text is anchored across.
     * @param  float  $y  The text's middle, down.
     * @param  int  $size  The font size, in pixels.
     * @param  int  $lineHeight  The line height, in pixels.
     * @param  string  $anchor  `start`, `middle` or `end`.
     * @return string The SVG.
     */
    private static function text(array $lines, float $x, float $y, int $size, int $lineHeight, string $anchor): string
    {
        $first = $y - count($lines) * $lineHeight / 2 + ($lineHeight + $size * 0.7) / 2;
        $spans = '';
        foreach ($lines as $number => $line) {
            // An empty line takes its place but needs no element
            if ($line === '') {
                continue;
            }

            $spans .= '<tspan x="'.self::number($x).'" y="'.self::number($first + $number * $lineHeight).'">'.self::escape($line).'</tspan>';
        }

        return '<text font-family="'.self::FONT.'" font-size="'.$size.'" fill="'.self::TEXT.'" text-anchor="'.$anchor.'">'.$spans.'</text>';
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
     * An arrowhead with its tip on a point.
     *
     * @param  float  $x  The tip, across.
     * @param  float  $y  The tip, down.
     * @param  string  $direction  `down`, `left` or `right`.
     * @return string The SVG.
     */
    private static function arrowhead(float $x, float $y, string $direction): string
    {
        $a = self::ARROW;
        $half = $a / 2;
        $points = match ($direction) {
            'down' => [[$x, $y], [$x - $half, $y - $a], [$x + $half, $y - $a]],
            'left' => [[$x, $y], [$x + $a, $y - $half], [$x + $a, $y + $half]],
            default => [[$x, $y], [$x - $a, $y - $half], [$x - $a, $y + $half]],
        };

        return '<polygon points="'.self::points($points).'" fill="'.self::CONNECTOR.'"/>';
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
        $clean = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text) ?? '';

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
