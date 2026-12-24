<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Flowchart;

use UAMSWeb\Aether\Flowchart\Model\Flowchart;
use UAMSWeb\Aether\Flowchart\Model\Problem;
use UAMSWeb\Aether\Flowchart\Model\Step;

/**
 * The five checks a flowchart must pass before it can be saved.
 *
 * 1. The block has a title and at least one step, and every step has a title.
 * 2. Every choice has a label and a target. A target that names no step in the
 *    flowchart counts as none, and so does a `next` step's, so removing a step
 *    other steps point to is caught.
 * 3. A decision has at least two choices.
 * 4. Every step can be reached from the first step.
 * 5. At least one path from the first step ends, so a flowchart made only of
 *    loops is refused.
 *
 * Each problem is reported once. The fieldtype's validation and the editor's
 * notice both read it. The class makes no Statamic or Laravel call.
 *
 * Ported from `Checker` in `UAMS-Web/uamswp-flowchart`.
 */
final class Checker
{
    /**
     * Every problem in a flowchart, in step order, then the unreachable steps, then the missing end.
     *
     * @param  Flowchart  $flowchart  The sanitized flowchart.
     * @return list<Problem> The problems, empty when the flowchart passes.
     */
    public static function check(Flowchart $flowchart): array
    {
        // Check the title
        $problems = [];
        if ($flowchart->title === '') {
            $problems[] = new Problem(Problem::NO_TITLE);
        }

        // Stop at a flowchart with no step, which has nothing more to check
        if ($flowchart->steps === []) {
            $problems[] = new Problem(Problem::NO_STEPS);

            return $problems;
        }

        // Check each step on its own
        $positions = self::positions($flowchart->steps);
        foreach ($flowchart->steps as $index => $step) {
            array_push($problems, ...self::stepProblems($step, $index + 1, $positions));
        }

        // Follow the arrows from the first step, and report each step it never reaches
        [$reached, $ends] = self::walk($flowchart->steps, $positions);
        foreach ($flowchart->steps as $index => $step) {
            if (! in_array($index, $reached, true)) {
                $problems[] = new Problem(Problem::UNREACHABLE, $index + 1, $step->title);
            }
        }

        // Report a flowchart where no path ends
        if (! $ends) {
            $problems[] = new Problem(Problem::NO_END);
        }

        return $problems;
    }

    /**
     * Each step id's index. When two steps share an id, the first one is the one a target names.
     *
     * @param  list<Step>  $steps  The steps.
     * @return array<string, int> Step id to index.
     */
    public static function positions(array $steps): array
    {
        // Keep the first index of each id, and skip a step with no id
        $positions = [];
        foreach ($steps as $index => $step) {
            if ($step->id !== '' && ! isset($positions[$step->id])) {
                $positions[$step->id] = $index;
            }
        }

        return $positions;
    }

    /**
     * Where a `next` step leads: an index, `Step::END`, or null when its target names no step.
     *
     * A decision leads where its choices point, so this is only for a `next` step.
     *
     * @param  list<Step>  $steps  The steps.
     * @param  int  $index  The step's index.
     * @param  array<string, int>  $positions  Step id to index, from `positions()`.
     * @return int|string|null The index it leads to, `Step::END`, or null.
     */
    public static function nextOf(array $steps, int $index, array $positions): int|string|null
    {
        // An explicit end, or the step below the last one, ends the flowchart
        $next = $steps[$index]->next;
        if ($next === Step::END || ($next === '' && $index === count($steps) - 1)) {
            return Step::END;
        }

        // No target leads to the step below
        if ($next === '') {
            return $index + 1;
        }

        return $positions[$next] ?? null;
    }

    /**
     * The problems of one step that can be seen without following the arrows.
     *
     * @param  Step  $step  The step.
     * @param  int  $position  The step's number in the list.
     * @param  array<string, int>  $positions  Step id to index, from `positions()`.
     * @return list<Problem> The step's problems.
     */
    private static function stepProblems(Step $step, int $position, array $positions): array
    {
        // Check the title
        $problems = [];
        if ($step->title === '') {
            $problems[] = new Problem(Problem::STEP_NO_TITLE, $position);
        }

        // Check a next step's target, which may be empty, `end` or a step id
        if (! $step->isDecision()) {
            if (! in_array($step->next, ['', Step::END], true) && ! isset($positions[$step->next])) {
                $problems[] = new Problem(Problem::NEXT_NO_TARGET, $position, $step->title);
            }

            return $problems;
        }

        // Check a decision's number of choices
        if (count($step->choices) < 2) {
            $problems[] = new Problem(Problem::TOO_FEW_CHOICES, $position, $step->title);
        }

        // Check each choice's label and target
        foreach ($step->choices as $index => $choice) {
            if ($choice->label === '') {
                $problems[] = new Problem(Problem::CHOICE_NO_LABEL, $position, $step->title, $index + 1);
            }

            if (! isset($positions[$choice->target])) {
                $problems[] = new Problem(Problem::CHOICE_NO_TARGET, $position, $step->title, $index + 1);
            }
        }

        return $problems;
    }

    /**
     * Follow every arrow from the first step.
     *
     * @param  list<Step>  $steps  The steps.
     * @param  array<string, int>  $positions  Step id to index, from `positions()`.
     * @return array{list<int>, bool} The indexes reached, and whether any path ends.
     */
    private static function walk(array $steps, array $positions): array
    {
        // Visit each reached step once, in the order it was first reached
        $reached = [0];
        $ends = false;
        for ($visit = 0; $visit < count($reached); $visit++) {
            // Collect where the step leads
            $step = $steps[$reached[$visit]];
            $targets = [];
            if ($step->isDecision()) {
                foreach ($step->choices as $choice) {
                    $targets[] = $positions[$choice->target] ?? null;
                }
            } else {
                $targets[] = self::nextOf($steps, $reached[$visit], $positions);
            }

            // Note an end, and queue each step not reached before
            foreach ($targets as $target) {
                if ($target === Step::END) {
                    $ends = true;
                } elseif (is_int($target) && ! in_array($target, $reached, true)) {
                    $reached[] = $target;
                }
            }
        }

        return [$reached, $ends];
    }
}
