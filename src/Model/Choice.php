<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Flowchart\Model;

/**
 * One choice of a decision step: the words on the arrow and the step it leads to.
 */
final readonly class Choice
{
    /**
     * Hold the choice's label and target.
     *
     * @param  string  $label  Plain text, at most `Sanitizer::MAX_LABEL` characters.
     * @param  string  $target  A step id, or '' when none is chosen.
     */
    public function __construct(
        public string $label,
        public string $target,
    ) {}
}
