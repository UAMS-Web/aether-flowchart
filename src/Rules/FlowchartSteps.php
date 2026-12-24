<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Flowchart\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use UAMSWeb\Aether\Flowchart\Checker;
use UAMSWeb\Aether\Flowchart\Model\Problem;
use UAMSWeb\Aether\Flowchart\Sanitizer;

/**
 * Fails a step list that the `Checker` finds a problem in, with one message per problem.
 *
 * The rule sees only the steps, so the title check is left to the block heading
 * field, which is required on its own.
 */
final class FlowchartSteps implements ValidationRule
{
    /**
     * Run the checks on the submitted steps and fail once for each problem.
     *
     * @param  string  $attribute  The field's validation key.
     * @param  mixed  $value  The submitted step list.
     * @param  Closure(string, ?string=): mixed  $fail  Records one failure message.
     */
    #[\Override]
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // Read the steps as the page will, then check them
        $flowchart = Sanitizer::sanitize(['steps' => $value])['flowchart'];

        // Fail with each problem's message, apart from the title the heading field checks
        foreach (Checker::check($flowchart) as $problem) {
            if ($problem->code !== Problem::NO_TITLE) {
                $fail($problem->message());
            }
        }
    }
}
