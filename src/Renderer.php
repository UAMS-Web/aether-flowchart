<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Flowchart;

use UAMSWeb\Aether\Flowchart\Model\Flowchart;
use UAMSWeb\Aether\Flowchart\Model\Step;

/**
 * A flowchart to the values the block view prints as the text version.
 *
 * Every line the view prints is worked out here: the choice sentences, the
 * "Then go to" lines, the link targets and the element ids. The view only
 * escapes and prints. The class makes no Statamic or Laravel call.
 *
 * Ported from `Renderer` in `UAMS-Web/uamswp-flowchart`, without the chart,
 * the editor notes and the translation calls.
 *
 * @phpstan-type Sentence array{before: string, href: string, link: string, after: string}
 * @phpstan-type StepView array{id: string, title: string, details: string, choices: list<Sentence>, next_line: ?Sentence}
 * @phpstan-type View array{heading: string, heading_id: string, heading_tag: string, intro: string, items: list<StepView>}
 */
final class Renderer
{
    /**
     * The view for a flowchart the page may show, or null for one it may not.
     *
     * A flowchart with no steps, or one the `Checker` finds a problem in, is not
     * shown: the Control Panel reports the problem, and the page prints nothing.
     *
     * @param  Flowchart  $flowchart  The sanitized flowchart.
     * @param  string  $id  A prefix unique to the block on the page, for its element ids.
     * @return ?View The view, or null.
     */
    public static function render(Flowchart $flowchart, string $id): ?array
    {
        return Checker::check($flowchart) === [] ? self::view($flowchart, $id) : null;
    }

    /**
     * Everything the view prints for a flowchart, whether or not it passes the checks.
     *
     * Each sentence is a `before` text, an optional link (`href` and `link`) and
     * an `after` text, so the view can escape each part.
     *
     * @param  Flowchart  $flowchart  The sanitized flowchart.
     * @param  string  $id  A prefix unique to the block on the page, for its element ids.
     * @return View The view.
     */
    public static function view(Flowchart $flowchart, string $id): array
    {
        // Work out each step's sentences
        $steps = $flowchart->steps;
        $positions = Checker::positions($steps);
        $items = [];
        foreach ($steps as $index => $step) {
            $choices = [];
            foreach ($step->choices as $choice) {
                $choices[] = self::choice($choice->label, $positions[$choice->target] ?? null, $steps, $id);
            }

            $items[] = [
                'id' => self::stepId($id, $index),
                'title' => $step->title,
                'details' => $step->details,
                'choices' => $choices,
                'next_line' => $step->isDecision() ? null : self::then(Checker::nextOf($steps, $index, $positions), $index, $steps, $id),
            ];
        }

        return [
            'heading' => $flowchart->title,
            'heading_id' => $id.'-title',
            'heading_tag' => 'h'.$flowchart->level,
            'intro' => $flowchart->intro,
            'items' => $items,
        ];
    }

    /**
     * The element id of a step's list item.
     *
     * @param  string  $id  The block's prefix.
     * @param  int  $index  The step's index.
     * @return string The id, such as `module-abc-s1`.
     */
    private static function stepId(string $id, int $index): string
    {
        return $id.'-s'.($index + 1);
    }

    /**
     * A choice as a sentence: "If yes, go to step 4: Schedule your visit." or "Insured through Medicaid: go to step 5: ...".
     *
     * "If" and the label in lowercase only when the label is one word;
     * otherwise the label and a colon. A choice with no label reads "Go to
     * step 4: ...", and one that names no step says so.
     *
     * @param  string  $label  The choice's label.
     * @param  ?int  $target  The index the choice leads to, or null when it names no step.
     * @param  list<Step>  $steps  The steps.
     * @param  string  $id  The block's prefix.
     * @return Sentence The sentence.
     */
    private static function choice(string $label, ?int $target, array $steps, string $id): array
    {
        // A choice with no label reads as a bare "Go to"
        if ($label === '') {
            return $target === null ? self::sentence('No step is chosen yet.') : self::link('Go to ', $target, $steps, $id);
        }

        // A one-word label reads as "If yes,", a longer one as "Label:"
        $oneWord = preg_match('/\s/u', $label) !== 1;
        if ($target === null) {
            return self::sentence($oneWord ? sprintf('If %s, no step is chosen yet.', mb_strtolower($label)) : sprintf('%s: no step is chosen yet.', $label));
        }

        $before = $oneWord ? sprintf('If %s, go to', mb_strtolower($label)) : sprintf('%s: go to', $label);

        return self::link($before.' ', $target, $steps, $id);
    }

    /**
     * The line under a `next` step: "Then go to step N: title.", "This is the last step." or none.
     *
     * A step that leads to the step below prints nothing, and so does one whose
     * target names no step, which the `Checker` reports instead.
     *
     * @param  int|string|null  $next  What `Checker::nextOf()` gives.
     * @param  int  $index  The step's index.
     * @param  list<Step>  $steps  The steps.
     * @param  string  $id  The block's prefix.
     * @return ?Sentence The sentence, or null.
     */
    private static function then(int|string|null $next, int $index, array $steps, string $id): ?array
    {
        // An end says so
        if ($next === Step::END) {
            return self::sentence('This is the last step.');
        }

        // The step below, or no step, needs no line
        if (! is_int($next) || $next === $index + 1) {
            return null;
        }

        return self::link('Then go to ', $next, $steps, $id);
    }

    /**
     * A sentence that ends with a link to a step: "step 4: Schedule your visit", then a period unless the title ends a sentence.
     *
     * @param  string  $before  The text before the link.
     * @param  int  $target  The index of the step linked to.
     * @param  list<Step>  $steps  The steps.
     * @param  string  $id  The block's prefix.
     * @return Sentence The sentence.
     */
    private static function link(string $before, int $target, array $steps, string $id): array
    {
        // Name the step by number, and by title when it has one
        $title = $steps[$target]->title;
        $number = $target + 1;
        $text = $title === '' ? sprintf('step %d', $number) : sprintf('step %d: %s', $number, $title);

        return [
            'before' => $before,
            'href' => '#'.self::stepId($id, $target),
            'link' => $text,
            'after' => preg_match('/[.?!]$/u', $text) === 1 ? '' : '.',
        ];
    }

    /**
     * A sentence with no link: its text is the link text, printed unlinked.
     *
     * @param  string  $text  The sentence.
     * @return Sentence The sentence.
     */
    private static function sentence(string $text): array
    {
        return ['before' => '', 'href' => '', 'link' => $text, 'after' => ''];
    }
}
