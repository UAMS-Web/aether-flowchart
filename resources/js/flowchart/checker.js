/**
 * The checks the server runs on a step list, for the editor's live notice.
 *
 * A port of `Sanitizer` (the parts the checks read) and `Checker` with `Problem::message()`, so
 * the editor names the same problems, in the same order and words, as the save. The block title
 * is a separate field the editor does not hold, so its check is left out here, as the
 * `FlowchartSteps` rule leaves it out. `tests/Fixtures/flowcharts/problems.json` holds the
 * server's messages for every fixture, and a Pest test and a Vitest test each compare their side
 * with it.
 */

/** The most steps a flowchart keeps. */
export const MAX_STEPS = 20;

/** The most choices a decision keeps. */
export const MAX_CHOICES = 4;

/** The fewest choices a decision needs. */
export const MIN_CHOICES = 2;

/** The longest step title, in characters. */
export const MAX_TITLE = 80;

/** The longest step details, in characters. */
export const MAX_DETAILS = 300;

/** The longest choice label, in characters. */
export const MAX_LABEL = 40;

/** A `next` target that ends the flowchart. */
export const END = 'end';

/**
 * Plain text as the server reads it: control characters and runs of whitespace made one space,
 * and trimmed; anything that is not a string is empty. Only spaces are trimmed, as PHP's `trim()`
 * keeps a zero-width no-break space that JavaScript's `trim()` would remove.
 *
 * @param {unknown} value
 * @returns {string}
 */
export function text(value) {
    return typeof value === 'string' ? value.replace(/[\p{White_Space}\p{Cc}]+/gu, ' ').replace(/^ | $/g, '') : '';
}

/**
 * The first characters of a text, counted as the server counts them (code points).
 *
 * @param {string} value
 * @param {number} length
 * @returns {string}
 */
export function cut(value, length) {
    return Array.from(value).slice(0, length).join('');
}

/**
 * Whether a value is a plain object, as the server keeps a step or a choice only when it is one.
 *
 * @param {unknown} value
 * @returns {boolean}
 */
function isRecord(value) {
    return value !== null && typeof value === 'object' && !Array.isArray(value) && Object.keys(value).length > 0;
}

/**
 * The steps as the server keeps them: objects only, at most `MAX_STEPS`, titles cut to
 * `MAX_TITLE`, and a decision's choices at most `MAX_CHOICES`.
 *
 * @param {unknown} steps
 * @returns {Array<{id: string, title: string, decision: boolean, next: string, choices: Array<{label: string, target: string}>}>}
 */
export function sanitize(steps) {
    return (Array.isArray(steps) ? steps : [])
        .filter(isRecord)
        .slice(0, MAX_STEPS)
        .map((step) => {
            const decision = step.type === 'decision';

            return {
                id: text(step.id),
                title: cut(text(step.title), MAX_TITLE),
                decision,
                next: decision ? '' : text(step.next),
                choices: decision
                    ? (Array.isArray(step.choices) ? step.choices : [])
                          .filter(isRecord)
                          .slice(0, MAX_CHOICES)
                          .map((choice) => ({ label: cut(text(choice.label), MAX_LABEL), target: text(choice.target) }))
                    : [],
            };
        });
}

/**
 * How a sentence names a step: "Step 4, 'Title'," or, with no title, "Step 4".
 *
 * @param {number} position
 * @param {string} title
 * @param {boolean} start Whether the name starts the sentence.
 * @returns {string}
 */
function stepName(position, title, start) {
    const word = start ? 'Step' : 'step';

    return title === '' ? `${word} ${position}` : `${word} ${position}, '${title}',`;
}

/**
 * Every problem in a step list, as the messages the save fails with, in the server's order: each
 * step's own problems, then the steps the first cannot reach, then a missing end.
 *
 * @param {unknown} value The step list, as the field stores it.
 * @returns {string[]} The messages, empty when the steps pass.
 */
export function check(value) {
    const steps = sanitize(value);
    if (steps.length === 0) {
        return ['Add a step.'];
    }

    // Each step id's index; when two steps share an id, a target names the first
    const positions = new Map();
    steps.forEach((step, index) => {
        if (step.id !== '' && !positions.has(step.id)) {
            positions.set(step.id, index);
        }
    });

    // Each step's own problems
    const problems = [];
    steps.forEach((step, index) => {
        const position = index + 1;
        if (step.title === '') {
            problems.push(`Step ${position} has no title. Add one.`);
        }

        if (!step.decision) {
            if (step.next !== '' && step.next !== END && !positions.has(step.next)) {
                problems.push(`${stepName(position, step.title, true)} goes to a step that is not in this flowchart. Choose another.`);
            }

            return;
        }

        if (step.choices.length < MIN_CHOICES) {
            problems.push(`${stepName(position, step.title, true)} is a decision with fewer than two choices. Add a choice, or make it a step.`);
        }

        step.choices.forEach((choice, choiceIndex) => {
            if (choice.label === '') {
                problems.push(`Choice ${choiceIndex + 1} of ${stepName(position, step.title, false)} has no label. Add one.`);
            }

            if (!positions.has(choice.target)) {
                problems.push(`Choice ${choiceIndex + 1} of ${stepName(position, step.title, false)} does not go to a step. Choose one.`);
            }
        });
    });

    // Follow every arrow from the first step
    const reached = [0];
    let ends = false;
    for (let visit = 0; visit < reached.length; visit++) {
        const index = reached[visit];
        const step = steps[index];
        const targets = step.decision ? step.choices.map((choice) => positions.get(choice.target) ?? null) : [nextOf(steps, index, positions)];

        for (const target of targets) {
            if (target === END) {
                ends = true;
            } else if (Number.isInteger(target) && !reached.includes(target)) {
                reached.push(target);
            }
        }
    }

    // The steps never reached, then a missing end
    steps.forEach((step, index) => {
        if (!reached.includes(index)) {
            problems.push(`${stepName(index + 1, step.title, true)} cannot be reached from step 1. Point a choice or a next step to it, or remove it.`);
        }
    });

    if (!ends) {
        problems.push('No path from step 1 ends. Make at least one step the last step.');
    }

    return problems;
}

/**
 * Where a next step leads: an index, `END`, or null when its target names no step.
 *
 * @param {Array<{next: string}>} steps
 * @param {number} index
 * @param {Map<string, number>} positions
 * @returns {number|string|null}
 */
function nextOf(steps, index, positions) {
    const next = steps[index].next;
    if (next === END || (next === '' && index === steps.length - 1)) {
        return END;
    }

    if (next === '') {
        return index + 1;
    }

    return positions.get(next) ?? null;
}
