<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Flowchart;

use UAMSWeb\Aether\Flowchart\Model\Choice;
use UAMSWeb\Aether\Flowchart\Model\Flowchart;
use UAMSWeb\Aether\Flowchart\Model\Step;
use UAMSWeb\Aether\Flowchart\Model\Warning;

/**
 * Turns a Flowchart block's stored data into a `Flowchart`, with a warning for everything dropped or shortened.
 *
 * The data comes from entry files that anyone with Control Panel access, an
 * import or a hand edit can change, so any value can be missing, of the wrong
 * type or hostile. It is read by the block's field handles: `block_heading`,
 * `heading_level`, `intro` and `steps`. Text is kept as typed, apart from
 * control characters and runs of whitespace, so a `<` in a title stays a `<`
 * and escaping is left to the view. The class makes no Statamic or Laravel
 * call, so it runs in a plain unit test.
 *
 * Ported from `Sanitizer` in `UAMS-Web/uamswp-flowchart`, without the chart,
 * background and width the WordPress block stores beside the steps.
 */
final class Sanitizer
{
    /**
     * The most steps a flowchart shows.
     */
    public const int MAX_STEPS = 20;

    /**
     * The most choices a decision shows.
     */
    public const int MAX_CHOICES = 4;

    /**
     * The longest step title, in characters.
     */
    public const int MAX_TITLE = 80;

    /**
     * The longest step details, in characters.
     */
    public const int MAX_DETAILS = 300;

    /**
     * The longest choice label, in characters.
     */
    public const int MAX_LABEL = 40;

    /**
     * Read a block's stored data.
     *
     * @param  array<array-key, mixed>  $data  The block's values by field handle.
     * @return array{flowchart: Flowchart, warnings: list<Warning>} The model, and what was dropped or shortened to make it.
     */
    public static function sanitize(array $data): array
    {
        // Read the steps first, collecting a warning for each drop or cut
        $warnings = [];
        $steps = self::steps($data['steps'] ?? null, $warnings);

        // Build the model from the cleaned values
        $flowchart = new Flowchart(
            title: self::text($data['block_heading'] ?? null),
            level: self::level($data['heading_level'] ?? null),
            intro: self::text($data['intro'] ?? null),
            steps: $steps,
        );

        return ['flowchart' => $flowchart, 'warnings' => $warnings];
    }

    /**
     * The steps worth showing, at most `MAX_STEPS` of them.
     *
     * A step that is not an object is dropped first, so it does not use up
     * one of the places.
     *
     * @param  mixed  $value  The stored steps.
     * @param  list<Warning>  $warnings  The warnings so far, added to.
     * @return list<Step> The steps kept, in order.
     */
    private static function steps(mixed $value, array &$warnings): array
    {
        // Read each entry that is an object, and drop the rest with a warning
        $steps = [];
        foreach (self::items($value) as $position => $item) {
            if (! is_array($item) || array_is_list($item)) {
                $warnings[] = new Warning(Warning::STEP_INVALID, [$position]);

                continue;
            }

            $steps[] = self::step($item, count($steps) + 1, $warnings);
        }

        // Warn about each step past the limit, then keep the first ones
        foreach (array_slice($steps, self::MAX_STEPS, null, true) as $index => $dropped) {
            $warnings[] = new Warning(Warning::TOO_MANY_STEPS, [$index + 1, $dropped->title, self::MAX_STEPS]);
        }

        return array_slice($steps, 0, self::MAX_STEPS);
    }

    /**
     * One step.
     *
     * @param  array<array-key, mixed>  $item  The stored step.
     * @param  int  $position  The step's number among the steps kept.
     * @param  list<Warning>  $warnings  The warnings so far, added to.
     * @return Step The cleaned step.
     */
    private static function step(array $item, int $position, array &$warnings): Step
    {
        // Read the text fields
        $title = self::text($item['title'] ?? null);
        $details = self::text($item['details'] ?? null);

        // Cut a title past its limit, with a warning
        if (mb_strlen($title) > self::MAX_TITLE) {
            $title = mb_substr($title, 0, self::MAX_TITLE);
            $warnings[] = new Warning(Warning::TITLE_TOO_LONG, [$position, self::MAX_TITLE]);
        }

        // Cut details past their limit, with a warning
        if (mb_strlen($details) > self::MAX_DETAILS) {
            $details = mb_substr($details, 0, self::MAX_DETAILS);
            $warnings[] = new Warning(Warning::DETAILS_TOO_LONG, [$position, $title, self::MAX_DETAILS]);
        }

        // Read any type but decision as a next step, which keeps a target and no choices
        $decision = ($item['type'] ?? null) === Step::TYPE_DECISION;

        return new Step(
            id: self::text($item['id'] ?? null),
            title: $title,
            details: $details,
            type: $decision ? Step::TYPE_DECISION : Step::TYPE_NEXT,
            next: $decision ? '' : self::text($item['next'] ?? null),
            choices: $decision ? self::choices($item['choices'] ?? null, $position, $title, $warnings) : [],
        );
    }

    /**
     * A decision's choices, at most `MAX_CHOICES` of them.
     *
     * @param  mixed  $value  The stored choices.
     * @param  int  $step  The decision's number among the steps kept.
     * @param  string  $title  The decision's title, as kept.
     * @param  list<Warning>  $warnings  The warnings so far, added to.
     * @return list<Choice> The choices kept, in order.
     */
    private static function choices(mixed $value, int $step, string $title, array &$warnings): array
    {
        // Read each entry that is an object, and drop the rest with a warning
        $choices = [];
        foreach (self::items($value) as $position => $item) {
            if (! is_array($item) || array_is_list($item)) {
                $warnings[] = new Warning(Warning::CHOICE_INVALID, [$step, $title, $position]);

                continue;
            }

            // Cut a label past its limit, with a warning
            $label = self::text($item['label'] ?? null);
            if (mb_strlen($label) > self::MAX_LABEL) {
                $label = mb_substr($label, 0, self::MAX_LABEL);
                $warnings[] = new Warning(Warning::LABEL_TOO_LONG, [$step, $title, count($choices) + 1, self::MAX_LABEL]);
            }

            $choices[] = new Choice($label, self::text($item['target'] ?? null));
        }

        // Warn about each choice past the limit, then keep the first ones
        foreach (array_slice($choices, self::MAX_CHOICES, null, true) as $index => $dropped) {
            $warnings[] = new Warning(Warning::TOO_MANY_CHOICES, [$step, $title, $index + 1, $dropped->label, self::MAX_CHOICES]);
        }

        return array_slice($choices, 0, self::MAX_CHOICES);
    }

    /**
     * The entries of a stored list, keyed by their 1-based position, or none when it is not an array.
     *
     * @param  mixed  $value  The stored list.
     * @return array<int, mixed> The entries by position.
     */
    private static function items(mixed $value): array
    {
        // Read nothing from a value that is not an array
        if (! is_array($value)) {
            return [];
        }

        // Number the entries from 1, whatever their keys
        $items = [];
        foreach (array_values($value) as $index => $item) {
            $items[$index + 1] = $item;
        }

        return $items;
    }

    /**
     * A heading level from 2 to 5, else 2.
     *
     * @param  mixed  $value  The stored level: an integer, or a string of digits as a select stores it.
     * @return int The level.
     */
    private static function level(mixed $value): int
    {
        // Read an integer, or a string of digits
        $level = match (true) {
            is_int($value) => $value,
            is_string($value) && ctype_digit($value) => (int) $value,
            default => null,
        };

        // 2 is both the lowest level allowed and the fallback
        return in_array($level, [3, 4, 5], true) ? $level : 2;
    }

    /**
     * Plain text: control characters and runs of whitespace made one space, and trimmed.
     *
     * @param  mixed  $value  The stored value.
     * @return string The text, or '' for anything that is not a string or not valid UTF-8.
     */
    private static function text(mixed $value): string
    {
        // Read nothing from a value that is not a string
        if (! is_string($value)) {
            return '';
        }

        // preg_replace() returns null for text that is not valid UTF-8, which is then dropped
        return trim(preg_replace('/[\s\p{Cc}]+/u', ' ', $value) ?? '');
    }
}
