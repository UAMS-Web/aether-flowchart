// cspell:ignore vitest describedby labelledby maxlength
// Pins the step list editor: its labels and button names, the value each control stores, the
// remove confirmation, where focus lands after every add, move and remove, the limits, and that
// the live notice lists what the server would fail the save with.
import { mount } from '@vue/test-utils';
import { afterEach, describe, expect, it } from 'vitest';
import { h, nextTick } from 'vue';
import invalid from '../../../../tests/Fixtures/flowcharts/invalid.json';
import referral from '../../../../tests/Fixtures/flowcharts/referral.json';
import expected from '../../../../tests/Fixtures/parity/problems.json';
import FlowchartFieldtype from './FlowchartFieldtype.vue';

/** A translator that fills `:placeholders`, as Statamic's does. */
function translate(text, replacements = {}) {
    return Object.entries(replacements).reduce((out, [key, value]) => out.replaceAll(`:${key}`, value), text);
}

let wrapper;

afterEach(() => {
    wrapper?.unmount();
    wrapper = null;
});

/**
 * Mount the field inside a parent that stores each `update()` and hands the value back, as
 * Statamic's publish form does, attached to the document so focus can be read.
 */
function mountField(steps, options = {}) {
    const Host = {
        data: () => ({ value: structuredClone(steps) }),
        render() {
            return h(FlowchartFieldtype, {
                handle: 'steps',
                value: this.value,
                readOnly: options.readOnly ?? false,
                showFieldPreviews: options.showFieldPreviews ?? false,
                meta: {},
                config: {},
                'onUpdate:value': (value) => {
                    this.value = value;
                },
            });
        },
    };

    wrapper = mount(Host, { attachTo: document.body, global: { config: { globalProperties: { __: translate } } } });

    return wrapper;
}

/** The field's stored value now. */
const stored = () => wrapper.vm.value;

/** The step card at a position, counting from 1. */
const card = (position) => wrapper.get(`[data-step="${position}"]`);

/** A control in a step card, found by its visible label. */
function control(position, label) {
    const element = card(position)
        .findAll('label')
        .find((node) => node.text() === label);
    if (!element) {
        throw new Error(`No "${label}" field in step ${position}`);
    }

    return wrapper.get(`#${element.attributes('for')}`);
}

/** A button by its `data-action`, clicked the way Enter or Space on a focused button clicks it. */
async function press(action) {
    const button = wrapper.get(`[data-action="${action}"]`);
    button.element.focus();
    await button.trigger('click');
    await nextTick();
    await nextTick();
}

/** The problems the notice lists. */
const notice = () => wrapper.get('.aether-fc-editor__notice').findAll('li').map((item) => item.text());

/** The one line the live region announces. */
const announced = () => wrapper.get('[role="status"]').text();

/** What a screen reader reads for the focused element. */
const focused = () => document.activeElement;

describe('the component and the real mixin', () => {
    // The members Statamic's fieldtype mixin and its HasFieldActions mixin define, read from the
    // statamic/cms v6.43.2 Control Panel bundle (resources/dist/build/assets/index-*.js and
    // HasFieldActions-*.js). The harness's stand-in has fewer, so a method of the component that
    // reuses one of these names is shadowed in the Control Panel and passes here: a `fieldId()`
    // method did, and broke every render on the host.
    const mixinMembers = [
        'value', 'config', 'handle', 'meta', 'readOnly', 'showFieldPreviews', 'namePrefix', 'fieldPathPrefix', 'metaPathPrefix', 'id',
        'update', 'updateMeta', 'updateDebounced',
        'publishContainer', 'name', 'isReadOnly', 'replicatorPreview', 'fieldPathKeys', 'fieldId', 'fieldActionPayload',
        'fieldActions', 'internalFieldActions', 'fieldActionBinding',
    ];

    it('defines no member the real mixin defines, except the preview it replaces on purpose', () => {
        const own = [...Object.keys(FlowchartFieldtype.methods), ...Object.keys(FlowchartFieldtype.computed), ...Object.keys(FlowchartFieldtype.data())];

        expect(own.filter((member) => mixinMembers.includes(member))).toEqual(['replicatorPreview']);
        expect(own).toContain('elementId');
    });

    it('shows a collapsed block the step count and first title, not the raw steps', () => {
        mountField(referral.steps, { showFieldPreviews: true });
        const field = wrapper.findComponent(FlowchartFieldtype);

        expect(field.vm.replicatorPreview).toBe(`${referral.steps.length} steps: Talk to your primary care provider`);
        wrapper.unmount();

        mountField([{ id: 'a', title: ' ' }], { showFieldPreviews: true });
        expect(wrapper.findComponent(FlowchartFieldtype).vm.replicatorPreview).toBe('1 step');
        wrapper.unmount();

        mountField(referral.steps);
        expect(wrapper.findComponent(FlowchartFieldtype).vm.replicatorPreview).toBeUndefined();
    });
});

describe('labels and names', () => {
    it('gives every input, menu and text area a visible label', () => {
        mountField(referral.steps);

        const controls = wrapper.findAll('input, select, textarea');
        expect(controls.length).toBeGreaterThan(10);
        for (const element of controls) {
            const label = wrapper.find(`label[for="${element.attributes('id')}"]`);
            expect(label.exists(), element.attributes('id')).toBe(true);
            expect(label.text()).not.toBe('');
            expect(label.isVisible()).toBe(true);
        }
    });

    it('gives the ids of every field on the page a unique value, with two flowcharts on it', () => {
        const Page = { render: () => [h(FlowchartFieldtype, { handle: 'one', value: referral.steps }), h(FlowchartFieldtype, { handle: 'two', value: referral.steps })] };
        wrapper = mount(Page, { attachTo: document.body, global: { config: { globalProperties: { __: translate } } } });

        const ids = wrapper.findAll('[id]').map((element) => element.attributes('id'));
        expect(ids.length).toBeGreaterThan(40);
        expect(new Set(ids).size).toBe(ids.length);
    });

    it('keeps the ids of steps whose ids differ only in escaping apart', () => {
        mountField([{ id: 'a b', title: 'One' }, { id: 'a_32_b', title: 'Two' }, { id: 'end', title: 'Three' }]);

        const ids = wrapper.findAll('[id]').map((element) => element.attributes('id'));
        expect(new Set(ids).size).toBe(ids.length);
        expect(control(1, 'Title').element.value).toBe('One');
        expect(control(2, 'Title').element.value).toBe('Two');
    });

    it('names the step in every add, remove and move button', () => {
        mountField(referral.steps);

        expect(wrapper.get('[data-action="up-3"]').text()).toBe("Move up step 3, 'Ask for a referral'");
        expect(wrapper.get('[data-action="down-3"]').text()).toBe("Move down step 3, 'Ask for a referral'");
        expect(wrapper.get('[data-action="remove-3"]').text()).toBe("Remove step 3, 'Ask for a referral'");
        expect(wrapper.get('[data-action="add-choice-2"]').text()).toBe("Add a choice to step 2, 'Do you have a referral?'");
        expect(wrapper.get('[data-action="remove-choice-2-1"]').text()).toBe("Remove choice 1 of step 2, 'Do you have a referral?'");
    });

    it('gives each field help text', () => {
        mountField(referral.steps);

        for (const label of ['Title', 'Details (optional)', 'Type', 'Then go to']) {
            const help = control(1, label).attributes('aria-describedby');
            expect(wrapper.get(`#${help}`).text(), label).not.toBe('');
        }
        expect(wrapper.get(`#${control(2, 'Choice 1 goes to').attributes('aria-describedby')}`).text()).toContain('two to four');
    });
});

describe('editing', () => {
    it('stores each field as typed and chosen', async () => {
        mountField(referral.steps);

        await control(1, 'Title').setValue('Call your doctor');
        await control(1, 'Details (optional)').setValue('Any provider is fine.');
        await control(1, 'Then go to').setValue('end');
        await control(2, 'Choice 2 label').setValue('Not yet');

        expect(stored()[0]).toMatchObject({ title: 'Call your doctor', details: 'Any provider is fine.', next: 'end' });
        expect(stored()[1].choices[1].label).toBe('Not yet');
        expect(card(1).get('legend').text()).toBe('Step 1: Call your doctor');
    });

    it('switches a step to a decision with two empty choices', async () => {
        mountField(referral.steps);

        await control(1, 'Type').setValue('decision');

        expect(stored()[0].choices).toEqual([
            { label: '', target: '' },
            { label: '', target: '' },
        ]);
        expect(card(1).find('[data-choice="2"]').exists()).toBe(true);
        expect(card(1).findAll('label').some((label) => label.text() === 'Then go to')).toBe(false);
    });

    it('counts the characters of each text field against its limit, as the page counts them', async () => {
        mountField(referral.steps);

        await control(1, 'Title').setValue('a𝒜');
        expect(card(1).get('[data-count="title-1"]').text()).toBe('2 of 80 characters');

        // No maxlength, which counts 𝒜 as two: the count says what the page keeps instead
        await control(1, 'Title').setValue('𝒜'.repeat(81));
        expect(control(1, 'Title').attributes('maxlength')).toBeUndefined();
        expect(stored()[0].title).toBe('𝒜'.repeat(81));
        expect(card(1).get('[data-count="title-1"]').text()).toBe('81 of 80 characters: the page shows the first 80');

        await control(1, 'Details (optional)').setValue('x'.repeat(300));
        expect(card(1).get('[data-count="details-1"]').text()).toBe('300 of 300 characters');
        await control(2, 'Choice 1 label').setValue('y'.repeat(41));
        expect(card(2).get('[data-count="label-2-1"]').text()).toBe('41 of 40 characters: the page shows the first 40');
    });

    it('disables every control when the field is read only', () => {
        mountField(referral.steps, { readOnly: true });

        expect(wrapper.findAll('input, select, textarea, button').every((element) => element.attributes('disabled') !== undefined)).toBe(true);
    });
});

describe('a keyboard-only pass', () => {
    it('adds a step, points a choice at it, moves it, and removes a step another goes to, keeping focus', async () => {
        mountField(referral.steps);
        const steps = referral.steps.length;

        // Add a step: focus goes to its title
        await press('add-step');
        expect(stored()).toHaveLength(steps + 1);
        expect(focused()).toBe(control(steps + 1, 'Title').element);
        await control(steps + 1, 'Title').setValue('Bring your insurance card');
        const added = stored()[steps].id;
        expect(added).toMatch(/^step-[0-9a-f]{8}$/);

        // Point the decision's first choice at it
        await control(2, 'Choice 1 goes to').setValue(added);
        expect(stored()[1].choices[0].target).toBe(added);

        // Move it up twice: focus stays on its move-up button, and the choice still goes to it
        await press(`up-${steps + 1}`);
        expect(focused().textContent).toBe(`Move up step ${steps}, 'Bring your insurance card'`);
        await press(`up-${steps}`);
        expect(stored()[steps - 2].id).toBe(added);
        expect(stored()[1].choices[0].target).toBe(added);
        expect(control(2, 'Choice 1 goes to').element.selectedOptions[0].text).toBe(`Step ${steps - 1}: Bring your insurance card`);

        // Remove step 4, which the decision's second choice goes to: it asks first, with focus on the yes
        await press('remove-4');
        expect(stored()).toHaveLength(steps + 1);
        expect(card(4).get('[role="group"]').text()).toContain('Step 2 goes to this step. Remove it anyway?');
        expect(focused()).toBe(card(4).get('[data-action="confirm-remove"]').element);

        // Say yes: the choice loses its target, the notice names it, and focus goes to step 3's title
        await press('confirm-remove');
        expect(stored()).toHaveLength(steps);
        expect(stored().map((step) => step.title)).not.toContain('Ask for a referral');
        expect(stored()[1].choices[1].target).toBe('');
        expect(notice()).toContain("Choice 2 of step 2, 'Do you have a referral?', does not go to a step. Choose one.");
        expect(focused()).toBe(control(3, 'Title').element);
    });

    it('names every step that goes to a step before removing it, in the plural', async () => {
        mountField([
            { id: 'a', title: 'Start', next: 'c' },
            { id: 'b', title: 'Ask', type: 'decision', choices: [{ label: 'Yes', target: 'c' }, { label: 'No', target: 'a' }] },
            { id: 'c', title: 'Finish', next: 'end' },
        ]);

        await press('remove-3');
        expect(wrapper.findAll('[role="group"]')).toHaveLength(1);
        expect(card(3).get('[role="group"]').text()).toContain('Step 1 and step 2 go to this step. Remove it anyway? Each will be listed above as a problem to fix.');

        // Yes: the choice loses its target, the next step keeps the removed id, and both are listed
        await press('confirm-remove');
        expect(stored()[0].next).toBe('c');
        expect(stored()[1].choices[0].target).toBe('');
        expect(notice().slice(0, 2)).toEqual([
            "Step 1, 'Start', goes to a step that is not in this flowchart. Choose another.",
            "Choice 1 of step 2, 'Ask', does not go to a step. Choose one.",
        ]);
    });

    it('removes a step that repeats an earlier id at once, leaving the targets of the earlier one', async () => {
        mountField([
            { id: 'x', title: 'First', next: '' },
            { id: 'd', title: 'Ask', type: 'decision', choices: [{ label: 'Yes', target: 'x' }, { label: 'No', target: 'y' }] },
            { id: 'x', title: 'Repeat', next: 'end' },
            { id: 'y', title: 'Last', next: 'end' },
        ]);

        await press('remove-3');
        expect(wrapper.find('[role="group"]').exists()).toBe(false);
        expect(stored().map((step) => step.title)).toEqual(['First', 'Ask', 'Last']);
        expect(stored()[1].choices[0].target).toBe('x');

        // Removing the first holder of the id asks on that card only
        await press('remove-1');
        expect(wrapper.findAll('[role="group"]')).toHaveLength(1);
        expect(card(1).find('[role="group"]').exists()).toBe(true);
    });

    it('keeps a step when the question is answered no, with focus back on its remove button', async () => {
        mountField(referral.steps);

        await press('remove-3');
        await press('cancel-remove');

        expect(stored()).toHaveLength(referral.steps.length);
        expect(wrapper.find('[role="group"]').exists()).toBe(false);
        expect(focused()).toBe(wrapper.get('[data-action="remove-3"]').element);
    });

    it('removes a step nothing goes to at once, and sends focus to the add button after the first', async () => {
        mountField(referral.steps);

        await press('remove-1');

        expect(stored().map((step) => step.title)).toEqual(referral.steps.slice(1).map((step) => step.title));
        expect(focused()).toBe(wrapper.get('[data-action="add-step"]').element);
    });

    it('keeps focus on a move button at either end of the list', async () => {
        mountField(referral.steps);

        await press('up-2');
        expect(focused()).toBe(wrapper.get('[data-action="down-1"]').element);

        await press(`down-${referral.steps.length - 1}`);
        expect(focused()).toBe(wrapper.get(`[data-action="up-${referral.steps.length}"]`).element);
    });

    it('moves focus to the new choice, and back to the one before after a remove', async () => {
        mountField(referral.steps);

        await press('add-choice-2');
        expect(focused()).toBe(control(2, 'Choice 3 label').element);

        await press('remove-choice-2-3');
        expect(stored()[1].choices).toHaveLength(2);
        expect(focused()).toBe(control(2, 'Choice 2 label').element);
    });
});

describe('limits', () => {
    it('stops adding steps at twenty, and says why', async () => {
        const steps = Array.from({ length: 19 }, (_, index) => ({ id: `s${index}`, title: `Step ${index}`, details: '', type: 'next', next: '', choices: [] }));
        mountField(steps);

        expect(wrapper.find('[data-action="add-step"]').attributes('disabled')).toBeUndefined();
        await press('add-step');

        const add = wrapper.get('[data-action="add-step"]');
        expect(add.attributes('disabled')).toBeDefined();
        expect(wrapper.get(`#${add.attributes('aria-describedby')}`).text()).toBe('A flowchart can have up to 20 steps. Remove one to add another.');
    });

    it('stops adding choices at four and removing them at two', async () => {
        mountField(referral.steps);

        expect(wrapper.get('[data-action="remove-choice-2-1"]').attributes('disabled')).toBeDefined();
        await press('add-choice-2');
        await press('add-choice-2');

        const add = wrapper.get('[data-action="add-choice-2"]');
        expect(add.attributes('disabled')).toBeDefined();
        expect(wrapper.get(`#${add.attributes('aria-describedby')}`).text()).toBe('A decision can have up to 4 choices.');
        expect(wrapper.get('[data-action="remove-choice-2-1"]').attributes('disabled')).toBeUndefined();
    });
});

describe('the starter templates', () => {
    /** The template buttons' visible names. */
    const templateButtons = () => wrapper.findAll('[data-action^="template-"]').map((button) => button.text());

    it('offers the three templates on an empty flowchart, each described, and fills it at once', async () => {
        mountField([]);

        expect(wrapper.get('[role="group"]').attributes('aria-labelledby')).toBeTruthy();
        expect(wrapper.get(`#${wrapper.get('[role="group"]').attributes('aria-labelledby')}`).text()).toBe('Start from a template');
        expect(templateButtons()).toEqual(['Simple process', 'Yes or no decision', 'Referral path']);
        const referralButton = wrapper.get('[data-action="template-referral-path"]');
        expect(wrapper.get(`#${referralButton.attributes('aria-describedby')}`).text()).toBe('A question whose "no" answer leads to an extra step and back to the main path.');
        expect(wrapper.find('[data-action="toggle-templates"]').exists()).toBe(false);

        // Choose it: no question, four steps with new ids, focus in step 1's title, and the templates close
        await press('template-referral-path');
        expect(wrapper.find('[data-action="confirm-template"]').exists()).toBe(false);
        expect(stored().map((step) => step.title)).toEqual(['Talk to your primary care provider', 'Do you have a referral?', 'Ask for a referral', 'Schedule your visit']);
        expect(stored().every((step) => /^step-[0-9a-f]{8}$/.test(step.id))).toBe(true);
        expect(stored()[1].choices.map((choice) => choice.target)).toEqual([stored()[3].id, stored()[2].id]);
        expect(focused()).toBe(control(1, 'Title').element);
        expect(templateButtons()).toEqual([]);
        expect(notice()).toEqual([]);
        expect(wrapper.get('[data-action="toggle-templates"]').attributes('aria-expanded')).toBe('false');
    });

    it('asks before a template replaces existing steps, and changes nothing when kept', async () => {
        mountField(referral.steps);
        const before = JSON.parse(JSON.stringify(stored()));

        // Open the templates
        await press('toggle-templates');
        const toggle = wrapper.get('[data-action="toggle-templates"]');
        expect(toggle.attributes('aria-expanded')).toBe('true');
        expect(wrapper.find(`#${toggle.attributes('aria-controls')}`).exists()).toBe(true);
        expect(templateButtons()).toEqual(['Simple process', 'Yes or no decision', 'Referral path']);

        // Choose one: it asks, with focus on the yes
        await press('template-simple-process');
        expect(stored()).toEqual(before);
        expect(wrapper.get(`#${wrapper.get('[data-action="confirm-template"]').element.closest('[role="group"]').getAttribute('aria-labelledby')}`).text()).toBe(
            `Replace the ${before.length} steps in this flowchart with the “Simple process” template? The steps you have now will be removed.`,
        );
        expect(focused()).toBe(wrapper.get('[data-action="confirm-template"]').element);

        // Keep: nothing changes, and focus goes back to the template chosen
        await press('cancel-template');
        expect(stored()).toEqual(before);
        expect(wrapper.find('[data-action="confirm-template"]').exists()).toBe(false);
        expect(focused()).toBe(wrapper.get('[data-action="template-simple-process"]').element);

        // Choose again and say yes: the steps are replaced, and focus goes to step 1's title
        await press('template-simple-process');
        await press('confirm-template');
        expect(stored().map((step) => step.title)).toEqual(['Check in at the front desk', 'Fill out the screening form', 'Get your shot']);
        expect(focused()).toBe(control(1, 'Title').element);
        expect(wrapper.get('[data-action="toggle-templates"]').attributes('aria-expanded')).toBe('false');
        expect(templateButtons()).toEqual([]);
    });

    it('closes the templates and drops a pending question when toggled shut', async () => {
        mountField(referral.steps);

        await press('toggle-templates');
        await press('template-yes-or-no-decision');
        await press('toggle-templates');
        expect(templateButtons()).toEqual([]);

        await press('toggle-templates');
        expect(wrapper.find('[data-action="confirm-template"]').exists()).toBe(false);
    });

    it('disables the templates when the field is read only', () => {
        mountField([], { readOnly: true });

        expect(wrapper.findAll('[data-action^="template-"]')).toHaveLength(3);
        expect(wrapper.findAll('[data-action^="template-"]').every((button) => button.attributes('disabled') !== undefined)).toBe(true);

        mountField(referral.steps, { readOnly: true });
        expect(wrapper.get('[data-action="toggle-templates"]').attributes('disabled')).toBeDefined();
    });

    it('disables the replace question when the field turns read only', async () => {
        mountField(referral.steps);
        await press('toggle-templates');
        await press('template-simple-process');

        await wrapper.setProps({ readOnly: true });
        expect(wrapper.get('[data-action="confirm-template"]').attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-action="cancel-template"]').attributes('disabled')).toBeDefined();
    });

    it('names the group for replacing, and asks about one step in the singular', async () => {
        mountField([referral.steps[3]]);
        await press('toggle-templates');
        const group = wrapper.get('[data-action="template-simple-process"]').element.closest('[role="group"]');
        expect(wrapper.get(`#${group.getAttribute('aria-labelledby')}`).text()).toBe('Replace with a template');
        expect(wrapper.get('[data-action="toggle-templates"]').attributes('aria-controls')).toBe(group.id);

        await press('template-simple-process');
        expect(wrapper.get(`#${wrapper.get('[data-action="confirm-template"]').element.closest('[role="group"]').getAttribute('aria-labelledby')}`).text()).toBe(
            'Replace the step in this flowchart with the “Simple process” template? The step you have now will be removed.',
        );
    });

    it('drops an open question and closes the templates when the last step is removed', async () => {
        mountField([referral.steps[3]]);
        await press('toggle-templates');
        await press('template-simple-process');

        await press('remove-1');
        expect(stored()).toEqual([]);
        expect(wrapper.find('[data-action="confirm-template"]').exists()).toBe(false);
        expect(templateButtons()).toEqual(['Simple process', 'Yes or no decision', 'Referral path']);

        await press('add-step');
        expect(templateButtons()).toEqual([]);
        expect(wrapper.get('[data-action="toggle-templates"]').attributes('aria-expanded')).toBe('false');
        expect(wrapper.get('[data-action="toggle-templates"]').attributes('aria-controls')).toBeUndefined();
    });
});

describe('the live notice', () => {
    it('lists what the server fails the save with, and clears as each is fixed', async () => {
        mountField(invalid.steps);

        expect(notice()).toEqual(expected['flowcharts/invalid.json']);
        expect(announced()).toBe(`Fix these ${expected['flowcharts/invalid.json'].length} problems before saving:`);
        expect(wrapper.get('[role="status"]').findAll('li')).toHaveLength(0);

        // Typing in a title changes a listed message, but not the announced line
        await control(5, 'Title').setValue('Nobody points here at all');
        expect(notice().some((problem) => problem.includes('Nobody points here at all'))).toBe(true);
        expect(announced()).toBe(`Fix these ${expected['flowcharts/invalid.json'].length} problems before saving:`);

        await control(2, 'Choice 2 goes to').setValue('v5');
        expect(notice()).toEqual(["Step 3, 'One choice only', is a decision with fewer than two choices. Add a choice, or make it a step.", 'Step 4 has no title. Add one.']);

        await control(3, 'Type').setValue('next');
        expect(notice()).toEqual(['Step 4 has no title. Add one.']);
        expect(announced()).toBe('Fix this before saving:');

        await control(4, 'Title').setValue('Finish');
        expect(notice()).toEqual([]);
        expect(announced()).toBe('No problems found.');
    });

    it('asks for a step when there is none', () => {
        mountField([]);

        expect(notice()).toEqual(['Add a step.']);
    });
});
