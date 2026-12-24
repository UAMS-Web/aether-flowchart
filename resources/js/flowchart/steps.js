/**
 * The step list operations the editor makes, as pure functions over the stored value.
 *
 * Each returns a new list and leaves the one passed in untouched. A step is `id`, `title`,
 * `details`, `type`, `next` and `choices` (each `label` and `target`), the shape the
 * `aether_flowchart` fieldtype stores. A target that names a step names it by its id, so it
 * follows the step when the step moves; an empty `next`, "the step below", goes to whichever step
 * is below.
 */
import { END, MAX_CHOICES, MAX_STEPS, MIN_CHOICES, text } from './checker.js';

export { END, MAX_CHOICES, MAX_STEPS, MIN_CHOICES };

/**
 * The stored value as a list of steps with every field, leaving out anything that is not a step.
 *
 * @param {unknown} value
 * @returns {Array<{id: string, title: string, details: string, type: string, next: string, choices: Array<{label: string, target: string}>}>}
 */
export function normalize(value) {
    const string = (item) => (typeof item === 'string' ? item : '');
    const record = (item) => item !== null && typeof item === 'object' && !Array.isArray(item);

    return (Array.isArray(value) ? value : []).filter(record).map((step) => ({
        id: string(step.id),
        title: string(step.title),
        details: string(step.details),
        type: step.type === 'decision' ? 'decision' : 'next',
        next: string(step.next),
        choices: (Array.isArray(step.choices) ? step.choices : []).filter(record).map((choice) => ({ label: string(choice.label), target: string(choice.target) })),
    }));
}

/**
 * A step id no step in the list uses: `step-` and eight hexadecimal digits, as the server makes.
 *
 * @param {Array<{id: string}>} steps
 * @param {() => number} random A source of numbers from 0 to 1, for tests.
 * @returns {string}
 */
export function newId(steps, random = Math.random) {
    const used = new Set(steps.map((step) => step.id));
    let id;
    do {
        id = `step-${Math.floor(random() * 0x100000000)
            .toString(16)
            .padStart(8, '0')}`;
    } while (used.has(id));

    return id;
}

/**
 * The list with a new, empty next step at the end.
 *
 * @param {ReturnType<typeof normalize>} steps
 * @param {string} id The new step's id, from `newId()`.
 * @returns {ReturnType<typeof normalize>}
 */
export function addStep(steps, id) {
    return [...steps, { id, title: '', details: '', type: 'next', next: '', choices: [] }];
}

/**
 * The list with one step's fields changed.
 *
 * @param {ReturnType<typeof normalize>} steps
 * @param {number} index
 * @param {object} changes
 * @returns {ReturnType<typeof normalize>}
 */
export function updateStep(steps, index, changes) {
    return steps.map((step, at) => (at === index ? { ...step, ...changes } : step));
}

/**
 * The list with a step made a next step or a decision. A decision gets empty choices up to the
 * fewest it needs; a step made a next step keeps its choices, which the page ignores, so
 * switching back does not lose them.
 *
 * @param {ReturnType<typeof normalize>} steps
 * @param {number} index
 * @param {string} type `next` or `decision`.
 * @returns {ReturnType<typeof normalize>}
 */
export function setType(steps, index, type) {
    const step = steps[index];
    const choices = [...step.choices];
    while (type === 'decision' && choices.length < MIN_CHOICES) {
        choices.push({ label: '', target: '' });
    }

    return updateStep(steps, index, { type: type === 'decision' ? 'decision' : 'next', choices });
}

/**
 * The list with a step moved one place up (`-1`) or down (`1`), or unchanged at either end.
 *
 * @param {ReturnType<typeof normalize>} steps
 * @param {number} index
 * @param {number} offset
 * @returns {ReturnType<typeof normalize>}
 */
export function moveStep(steps, index, offset) {
    const to = index + offset;
    if (to < 0 || to >= steps.length) {
        return steps;
    }

    const moved = [...steps];
    [moved[index], moved[to]] = [moved[to], moved[index]];

    return moved;
}

/**
 * Whether a step is the one its id names: it has an id and no earlier step has the same one, so
 * it is the step the checks resolve a target to.
 *
 * @param {ReturnType<typeof normalize>} steps
 * @param {number} index
 * @returns {boolean}
 */
function holdsId(steps, index) {
    const id = steps[index].id;

    return id !== '' && steps.findIndex((step) => step.id === id) === index;
}

/**
 * The positions, counting from 1, of the other steps that go to a step: a next step's target or a
 * decision's choice. None for a step that repeats an earlier step's id, since targets reach that
 * earlier step.
 *
 * @param {ReturnType<typeof normalize>} steps
 * @param {number} index
 * @returns {number[]}
 */
export function referrers(steps, index) {
    const id = steps[index].id;
    if (!holdsId(steps, index)) {
        return [];
    }

    return steps
        .map((step, at) => (at !== index && pointsTo(step, id) ? at + 1 : 0))
        .filter((position) => position > 0);
}

/**
 * Whether a step goes to a step id, through its next target or, for a decision, a choice.
 *
 * @param {{type: string, next: string, choices: Array<{target: string}>}} step
 * @param {string} id
 * @returns {boolean}
 */
function pointsTo(step, id) {
    return step.type === 'decision' ? step.choices.some((choice) => choice.target === id) : step.next === id;
}

/**
 * The list without a step. A choice that went to it loses its target, so the checks ask for a
 * new one. A next step that went to it keeps the removed id rather than an empty target, which
 * would quietly send it to the step below: the checks then name it as going to a step that is
 * not in the flowchart. Removing a step that repeats an earlier step's id clears nothing, since
 * the targets that name the id go to the earlier step.
 *
 * @param {ReturnType<typeof normalize>} steps
 * @param {number} index
 * @returns {ReturnType<typeof normalize>}
 */
export function removeStep(steps, index) {
    const id = holdsId(steps, index) ? steps[index].id : '';

    return steps
        .filter((step, at) => at !== index)
        .map((step) => ({ ...step, choices: step.choices.map((choice) => (id !== '' && choice.target === id ? { ...choice, target: '' } : choice)) }));
}

/**
 * The list with an empty choice added to a decision, up to `MAX_CHOICES`.
 *
 * @param {ReturnType<typeof normalize>} steps
 * @param {number} index
 * @returns {ReturnType<typeof normalize>}
 */
export function addChoice(steps, index) {
    const choices = steps[index].choices;

    return choices.length >= MAX_CHOICES ? steps : updateStep(steps, index, { choices: [...choices, { label: '', target: '' }] });
}

/**
 * The list with one of a decision's choices changed.
 *
 * @param {ReturnType<typeof normalize>} steps
 * @param {number} index
 * @param {number} choiceIndex
 * @param {object} changes
 * @returns {ReturnType<typeof normalize>}
 */
export function updateChoice(steps, index, choiceIndex, changes) {
    return updateStep(steps, index, { choices: steps[index].choices.map((choice, at) => (at === choiceIndex ? { ...choice, ...changes } : choice)) });
}

/**
 * The list with one of a decision's choices removed, down to `MIN_CHOICES`.
 *
 * @param {ReturnType<typeof normalize>} steps
 * @param {number} index
 * @param {number} choiceIndex
 * @returns {ReturnType<typeof normalize>}
 */
export function removeChoice(steps, index, choiceIndex) {
    const choices = steps[index].choices;

    return choices.length <= MIN_CHOICES ? steps : updateStep(steps, index, { choices: choices.filter((choice, at) => at !== choiceIndex) });
}

/**
 * How a menu or a button names a step: "Step 3: Ask for a referral", or "Step 3" with no title.
 *
 * @param {ReturnType<typeof normalize>} steps
 * @param {number} index
 * @returns {string}
 */
export function stepName(steps, index) {
    const title = text(steps[index].title);

    return title === '' ? `Step ${index + 1}` : `Step ${index + 1}: ${title}`;
}

/**
 * The menu of places a next step can go: the step below (or the end, for the last step), the
 * end, and every other step by its current number and title. A target that names no step is
 * listed too, so the menu shows what is stored and the checks can name it.
 *
 * @param {ReturnType<typeof normalize>} steps
 * @param {number} index
 * @returns {Array<{value: string, label: string}>}
 */
export function nextOptions(steps, index) {
    const last = index === steps.length - 1;
    const options = [
        { value: '', label: last ? 'Nothing below: this is the last step' : 'The step below' },
        { value: END, label: 'The end' },
        ...stepOptions(steps, index),
    ];

    return withStored(options, steps[index].next, steps[index].id);
}

/**
 * The menu of steps a choice can go to: every other step by its current number and title, after
 * a prompt for none, and a target that names no step when one is stored.
 *
 * @param {ReturnType<typeof normalize>} steps
 * @param {number} index
 * @param {string} target The choice's stored target.
 * @returns {Array<{value: string, label: string}>}
 */
export function choiceOptions(steps, index, target) {
    return withStored([{ value: '', label: 'Choose a step' }, ...stepOptions(steps, index)], target, steps[index].id);
}

/**
 * Every step but one, as menu options.
 *
 * @param {ReturnType<typeof normalize>} steps
 * @param {number} index The step the menu belongs to, which is left out.
 * @returns {Array<{value: string, label: string}>}
 */
function stepOptions(steps, index) {
    const seen = new Set();

    return steps
        .map((step, at) => ({ at, id: step.id }))
        .filter(({ at, id }) => {
            const keep = at !== index && id !== '' && !seen.has(id);
            seen.add(id);

            return keep;
        })
        .map(({ at, id }) => ({ value: id, label: stepName(steps, at) }));
}

/**
 * Options with the stored value added when none of them holds it: the step's own id, which no
 * menu offers, or an id no step has.
 *
 * @param {Array<{value: string, label: string}>} options
 * @param {string} stored
 * @param {string} own The id of the step the menu belongs to.
 * @returns {Array<{value: string, label: string}>}
 */
function withStored(options, stored, own) {
    if (options.some((option) => option.value === stored)) {
        return options;
    }

    return [...options, { value: stored, label: stored === own ? 'This same step' : 'A step that is no longer in this flowchart' }];
}
