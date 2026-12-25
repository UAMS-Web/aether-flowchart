<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Flowchart;

/**
 * The fingerprint of the steps a chart is drawn from.
 *
 * The input is the version `1`, then for each step, in order, its id, title,
 * type and next target, then each choice's label and target, read from the
 * stored step list as it is. Fields are joined with U+001F, a step's choices
 * are each led by U+001D, steps are joined with U+001E, and the version is
 * followed by U+001C. A value that is not a string counts as an empty one.
 * `details` and the intro are left out, because the chart does not show them.
 * The fingerprint is the SHA-256 of that input's UTF-8 bytes, as lowercase hex.
 *
 * Ported from `blocks/flowchart/fingerprint.js` in `UAMS-Web/uamswp-flowchart`,
 * so the two give the same fingerprint for the same stored list; `items()`
says where they part, for a keyed array the block does not store.
 */
final class Fingerprint
{
    /**
     * The version of the input format, the first thing hashed.
     */
    public const string VERSION = '1';

    /**
     * The fingerprint of a stored step list.
     *
     * @param  mixed  $steps  The step list as the field stores it.
     * @return string The SHA-256 of the input, as 64 lowercase hex characters.
     */
    public static function of(mixed $steps): string
    {
        return hash('sha256', self::input($steps));
    }

    /**
     * The text the fingerprint is the hash of.
     *
     * @param  mixed  $steps  The step list as the field stores it.
     * @return string The input.
     */
    public static function input(mixed $steps): string
    {
        // Read each step as it is stored, counting anything that is not a string as empty
        $records = [];
        foreach (self::items($steps) as $value) {
            $step = self::record($value);
            $record = implode("\u{1F}", [
                self::text($step['id'] ?? null),
                self::text($step['title'] ?? null),
                self::text($step['type'] ?? null),
                self::text($step['next'] ?? null),
            ]);

            // Lead each choice with the group separator
            $choices = $step['choices'] ?? null;
            foreach (self::items($choices) as $item) {
                $choice = self::record($item);
                $record .= "\u{1D}".self::text($choice['label'] ?? null)."\u{1F}".self::text($choice['target'] ?? null);
            }

            $records[] = $record;
        }

        return self::VERSION."\u{1C}".implode("\u{1E}", $records);
    }

    /**
     * A stored list's items in order, whatever their keys, or none when the value is not an array.
     *
     * Read as `Sanitizer` reads it, so any steps or choices the chart is drawn
     * from are hashed. Here alone the port differs from the JavaScript, which
     * reads an object as no items: the block stores lists, so the fixtures give
     * the same fingerprint in both, and a keyed array still draws a chart.
     *
     * @param  mixed  $value  The value.
     * @return array<array-key, mixed> The items, read in order; their keys are never read.
     */
    private static function items(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /**
     * A stored record's fields, or none when the value is a list or not an array.
     *
     * A record is a JSON object; a list is not one, as in the JavaScript. An empty
     * array has no fields either way.
     *
     * @param  mixed  $value  The value.
     * @return array<array-key, mixed> The fields.
     */
    private static function record(mixed $value): array
    {
        return is_array($value) && ! array_is_list($value) ? $value : [];
    }

    /**
     * A stored value as text: itself when it is a string, otherwise empty.
     *
     * @param  mixed  $value  The value.
     * @return string The text.
     */
    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
