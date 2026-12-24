<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Flowchart\Model;

/**
 * One reason a flowchart cannot be saved, found by the `Checker`.
 *
 * It names the step and choice it is about, and `message()` says what is wrong
 * and what to do, in plain words for editors. It makes no framework call.
 */
final readonly class Problem
{
    /**
     * The block has no title.
     */
    public const string NO_TITLE = 'no_title';

    /**
     * The block has no step.
     */
    public const string NO_STEPS = 'no_steps';

    /**
     * A step has no title.
     */
    public const string STEP_NO_TITLE = 'step_no_title';

    /**
     * A choice has no label.
     */
    public const string CHOICE_NO_LABEL = 'choice_no_label';

    /**
     * A choice goes to no step in the flowchart.
     */
    public const string CHOICE_NO_TARGET = 'choice_no_target';

    /**
     * A `next` step names a step that is not in the flowchart.
     */
    public const string NEXT_NO_TARGET = 'next_no_target';

    /**
     * A decision has fewer than two choices.
     */
    public const string TOO_FEW_CHOICES = 'too_few_choices';

    /**
     * A step cannot be reached from the first step.
     */
    public const string UNREACHABLE = 'unreachable';

    /**
     * No path from the first step ends.
     */
    public const string NO_END = 'no_end';

    /**
     * Hold the problem's code and what it names.
     *
     * @param  string  $code  One of this class's constants.
     * @param  int  $step  The step's position, counting from 1; 0 when the problem names no step.
     * @param  string  $title  The step's title, which may be empty.
     * @param  int  $choice  The choice's position, counting from 1; 0 when the problem names no choice.
     */
    public function __construct(
        public string $code,
        public int $step = 0,
        public string $title = '',
        public int $choice = 0,
    ) {}

    /**
     * The problem as a sentence for editors, naming the step and what to do.
     *
     * @return string The sentence, such as "Step 4, 'Call the clinic', cannot be reached from step 1. Point a choice or a next step to it, or remove it."
     */
    public function message(): string
    {
        return match ($this->code) {
            self::NO_TITLE => 'Add a title. Screen reader users find the flowchart by it.',
            self::NO_STEPS => 'Add a step.',
            self::STEP_NO_TITLE => sprintf('Step %d has no title. Add one.', $this->step),
            self::CHOICE_NO_LABEL => sprintf('Choice %d of %s has no label. Add one.', $this->choice, $this->stepName(false)),
            self::CHOICE_NO_TARGET => sprintf('Choice %d of %s does not go to a step. Choose one.', $this->choice, $this->stepName(false)),
            self::NEXT_NO_TARGET => sprintf('%s goes to a step that is not in this flowchart. Choose another.', $this->stepName(true)),
            self::TOO_FEW_CHOICES => sprintf('%s is a decision with fewer than two choices. Add a choice, or make it a step.', $this->stepName(true)),
            self::UNREACHABLE => sprintf('%s cannot be reached from step 1. Point a choice or a next step to it, or remove it.', $this->stepName(true)),
            self::NO_END => 'No path from step 1 ends. Make at least one step the last step.',
            default => $this->code,
        };
    }

    /**
     * The step as a sentence names it: "Step 4, 'Title'," or, with no title, "Step 4".
     *
     * @param  bool  $start  Whether the name starts the sentence ("Step") or follows a word ("step").
     * @return string The name.
     */
    private function stepName(bool $start): string
    {
        // Capitalize the word when it starts the sentence
        $word = $start ? 'Step' : 'step';

        // Name the title too, when the step has one
        return $this->title === '' ? sprintf('%s %d', $word, $this->step) : sprintf("%s %d, '%s',", $word, $this->step, $this->title);
    }
}
