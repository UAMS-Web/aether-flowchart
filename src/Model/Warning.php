<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Flowchart\Model;

/**
 * Something the `Sanitizer` dropped or shortened, for editors and never for visitors.
 *
 * The `Sanitizer` makes no framework calls, so it records a code and the values
 * the message names; whatever shows the warning turns them into a sentence.
 */
final readonly class Warning
{
    /**
     * A step past `Sanitizer::MAX_STEPS` was dropped. Values: its number, its title, the limit.
     */
    public const string TOO_MANY_STEPS = 'too_many_steps';

    /**
     * A choice past `Sanitizer::MAX_CHOICES` was dropped. Values: the step's number and title, the choice's number and label, the limit.
     */
    public const string TOO_MANY_CHOICES = 'too_many_choices';

    /**
     * A step that is not an object was dropped. Values: its position in the stored list.
     */
    public const string STEP_INVALID = 'step_invalid';

    /**
     * A choice that is not an object was dropped. Values: the step's number and title, the choice's position in the stored list.
     */
    public const string CHOICE_INVALID = 'choice_invalid';

    /**
     * A step title was shortened. Values: the step's number, the limit.
     */
    public const string TITLE_TOO_LONG = 'title_too_long';

    /**
     * A step's details were shortened. Values: the step's number and title, the limit.
     */
    public const string DETAILS_TOO_LONG = 'details_too_long';

    /**
     * A choice label was shortened. Values: the step's number and title, the choice's number, the limit.
     */
    public const string LABEL_TOO_LONG = 'label_too_long';

    /**
     * Hold the warning's code and values.
     *
     * @param  string  $code  One of this class's constants.
     * @param  list<int|string>  $args  The values the message names: positions, titles and limits.
     */
    public function __construct(
        public string $code,
        public array $args = [],
    ) {}
}
