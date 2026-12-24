<!--
 * The `aether_flowchart` field's editor: the steps as a plain list of cards with buttons, never a
 * canvas or diagram syntax, for editors with no diagramming background.
 *
 * Each step has a title, optional details, a type (next step or decision) and where it goes. A
 * decision has two to four choices. Targets are stored as step ids, so a target follows its step
 * when the step moves, and every menu lists the other steps by current number and title. Removing
 * a step other steps go to asks first. A live notice lists the problems the save would fail with,
 * worked out by `checker.js`, a port of the server's checks; only its one-line summary is announced,
 * so typing in a title does not repeat a message on every key. Every button that acts on a step names
 * the step to a screen reader, and focus lands on a nearby control after every move and remove.
 * An empty flowchart offers three templates of example steps; on one with steps, choosing a
 * template asks before it replaces them.
 -->
<template>
    <div class="aether-fc-editor">
        <p class="aether-fc-editor__help">
            {{ __('List the steps in order. Each step goes to the step below unless you choose another; a decision offers two to four choices.') }}
        </p>

        <div class="aether-fc-editor__notice" :class="{ 'aether-fc-editor__notice--ok': problems.length === 0 }">
            <p class="aether-fc-editor__notice-title" role="status" aria-live="polite">{{ summary }}</p>
            <ul v-if="problems.length">
                <li v-for="(problem, index) in problems" :key="index">{{ problem }}</li>
            </ul>
        </div>

        <ol class="aether-fc-editor__steps">
            <li v-for="(step, index) in steps" :key="stepKey(index)" class="aether-fc-editor__step" :data-step="index + 1">
                <fieldset>
                    <legend class="aether-fc-editor__legend">{{ stepName(index) }}</legend>

                    <div class="aether-fc-editor__field">
                        <label :for="elementId(index, 'title')">{{ __('Title') }}</label>
                        <input
                            :id="elementId(index, 'title')"
                            type="text"
                            :value="step.title"
                            :disabled="isReadOnly"
                            :aria-describedby="elementId(index, 'title-help')"
                            @input="setField(index, 'title', $event.target.value)"
                        />
                        <p :id="elementId(index, 'title-help')" class="aether-fc-editor__field-help">{{ __('What the reader does at this step, in a few words.') }}</p>
                        <p class="aether-fc-editor__count" :data-count="`title-${index + 1}`">{{ count(step.title, limits.title) }}</p>
                    </div>

                    <div class="aether-fc-editor__field">
                        <label :for="elementId(index, 'details')">{{ __('Details (optional)') }}</label>
                        <textarea
                            :id="elementId(index, 'details')"
                            rows="2"
                            :value="step.details"
                            :disabled="isReadOnly"
                            :aria-describedby="elementId(index, 'details-help')"
                            @input="setField(index, 'details', $event.target.value)"
                        ></textarea>
                        <p :id="elementId(index, 'details-help')" class="aether-fc-editor__field-help">{{ __('Anything the reader needs to know to finish the step. Plain text.') }}</p>
                        <p class="aether-fc-editor__count" :data-count="`details-${index + 1}`">{{ count(step.details, limits.details) }}</p>
                    </div>

                    <div class="aether-fc-editor__field">
                        <label :for="elementId(index, 'type')">{{ __('Type') }}</label>
                        <select
                            :id="elementId(index, 'type')"
                            :value="step.type"
                            :disabled="isReadOnly"
                            :aria-describedby="elementId(index, 'type-help')"
                            @change="changeType(index, $event.target.value)"
                        >
                            <option value="next">{{ __('Next step') }}</option>
                            <option value="decision">{{ __('Decision') }}</option>
                        </select>
                        <p :id="elementId(index, 'type-help')" class="aether-fc-editor__field-help">{{ __('A next step goes to one place; a decision asks a question with two to four answers.') }}</p>
                    </div>

                    <div v-if="step.type !== 'decision'" class="aether-fc-editor__field">
                        <label :for="elementId(index, 'next')">{{ __('Then go to') }}</label>
                        <select
                            :id="elementId(index, 'next')"
                            :value="step.next"
                            :disabled="isReadOnly"
                            :aria-describedby="elementId(index, 'next-help')"
                            @change="setField(index, 'next', $event.target.value)"
                        >
                            <option v-for="(option, optionIndex) in nextOptions(index)" :key="optionIndex" :value="option.value">{{ option.label }}</option>
                        </select>
                        <p :id="elementId(index, 'next-help')" class="aether-fc-editor__field-help">{{ __('Where the reader goes after this step.') }}</p>
                    </div>

                    <fieldset v-else class="aether-fc-editor__choices">
                        <legend>{{ __('Choices') }}</legend>
                        <p :id="elementId(index, 'choices-help')" class="aether-fc-editor__field-help">{{ __('Each answer to the question, and the step it leads to. A decision has two to four.') }}</p>
                        <div v-for="(choice, choiceIndex) in step.choices" :key="choiceIndex" class="aether-fc-editor__choice" :data-choice="choiceIndex + 1">
                            <div class="aether-fc-editor__field">
                                <label :for="elementId(index, `choice-${choiceIndex}-label`)">{{ __('Choice :number label', { number: choiceIndex + 1 }) }}</label>
                                <input
                                    :id="elementId(index, `choice-${choiceIndex}-label`)"
                                    type="text"
                                    :value="choice.label"
                                    :disabled="isReadOnly"
                                    :aria-describedby="elementId(index, 'choices-help')"
                                    @input="setChoice(index, choiceIndex, 'label', $event.target.value)"
                                />
                                <p class="aether-fc-editor__count" :data-count="`label-${index + 1}-${choiceIndex + 1}`">{{ count(choice.label, limits.label) }}</p>
                            </div>
                            <div class="aether-fc-editor__field">
                                <label :for="elementId(index, `choice-${choiceIndex}-target`)">{{ __('Choice :number goes to', { number: choiceIndex + 1 }) }}</label>
                                <select
                                    :id="elementId(index, `choice-${choiceIndex}-target`)"
                                    :value="choice.target"
                                    :disabled="isReadOnly"
                                    :aria-describedby="elementId(index, 'choices-help')"
                                    @change="setChoice(index, choiceIndex, 'target', $event.target.value)"
                                >
                                    <option v-for="(option, optionIndex) in choiceOptions(index, choice.target)" :key="optionIndex" :value="option.value">{{ option.label }}</option>
                                </select>
                            </div>
                            <button
                                type="button"
                                class="aether-fc-editor__button"
                                :data-action="`remove-choice-${index + 1}-${choiceIndex + 1}`"
                                :disabled="isReadOnly || step.choices.length <= limits.minChoices"
                                @click="dropChoice(index, choiceIndex)"
                            >
                                {{ __('Remove choice') }}<span class="aether-fc-editor__sr-only">{{ spaced(__(':number of :step', { number: choiceIndex + 1, step: stepRef(index) })) }}</span>
                            </button>
                        </div>
                        <button
                            :id="elementId(index, 'add-choice')"
                            type="button"
                            class="aether-fc-editor__button"
                            :data-action="`add-choice-${index + 1}`"
                            :disabled="isReadOnly || step.choices.length >= limits.maxChoices"
                            :aria-describedby="step.choices.length >= limits.maxChoices ? elementId(index, 'choice-limit') : null"
                            @click="newChoice(index)"
                        >
                            {{ __('Add a choice') }}<span class="aether-fc-editor__sr-only">{{ spaced(__('to :step', { step: stepRef(index) })) }}</span>
                        </button>
                        <p v-if="step.choices.length >= limits.maxChoices" :id="elementId(index, 'choice-limit')" class="aether-fc-editor__field-help">
                            {{ __('A decision can have up to :max choices.', { max: limits.maxChoices }) }}
                        </p>
                    </fieldset>

                    <div class="aether-fc-editor__actions">
                        <button
                            :id="elementId(index, 'up')"
                            type="button"
                            class="aether-fc-editor__button"
                            :data-action="`up-${index + 1}`"
                            :disabled="isReadOnly || index === 0"
                            @click="move(index, -1)"
                        >
                            {{ __('Move up') }}<span class="aether-fc-editor__sr-only">{{ spaced(stepRef(index)) }}</span>
                        </button>
                        <button
                            :id="elementId(index, 'down')"
                            type="button"
                            class="aether-fc-editor__button"
                            :data-action="`down-${index + 1}`"
                            :disabled="isReadOnly || index === steps.length - 1"
                            @click="move(index, 1)"
                        >
                            {{ __('Move down') }}<span class="aether-fc-editor__sr-only">{{ spaced(stepRef(index)) }}</span>
                        </button>
                        <button
                            :id="elementId(index, 'remove')"
                            type="button"
                            class="aether-fc-editor__button aether-fc-editor__button--danger"
                            :data-action="`remove-${index + 1}`"
                            :disabled="isReadOnly"
                            @click="askRemove(index)"
                        >
                            {{ __('Remove') }}<span class="aether-fc-editor__sr-only">{{ spaced(stepRef(index)) }}</span>
                        </button>
                    </div>

                    <div v-if="pending !== null && pending === stepKey(index)" class="aether-fc-editor__confirm" role="group" :aria-labelledby="elementId(index, 'confirm-text')">
                        <p :id="elementId(index, 'confirm-text')">{{ confirmText(index) }}</p>
                        <button :id="elementId(index, 'confirm')" type="button" class="aether-fc-editor__button aether-fc-editor__button--danger" data-action="confirm-remove" @click="remove(index)">
                            {{ __('Remove') }}<span class="aether-fc-editor__sr-only">{{ spaced(stepRef(index)) }}</span>
                        </button>
                        <button type="button" class="aether-fc-editor__button" data-action="cancel-remove" @click="cancelRemove(index)">
                            {{ __('Keep') }}<span class="aether-fc-editor__sr-only">{{ spaced(stepRef(index)) }}</span>
                        </button>
                    </div>
                </fieldset>
            </li>
        </ol>

        <button
            :id="elementId(-1, 'add')"
            ref="add"
            type="button"
            class="aether-fc-editor__button aether-fc-editor__add"
            data-action="add-step"
            :disabled="isReadOnly || steps.length >= limits.maxSteps"
            :aria-describedby="steps.length >= limits.maxSteps ? elementId(-1, 'step-limit') : null"
            @click="add"
        >
            {{ __('Add a step') }}
        </button>
        <p v-if="steps.length >= limits.maxSteps" :id="elementId(-1, 'step-limit')" class="aether-fc-editor__field-help">
            {{ __('A flowchart can have up to :max steps. Remove one to add another.', { max: limits.maxSteps }) }}
        </p>

        <button
            v-if="steps.length > 0"
            :id="elementId(-1, 'toggle-templates')"
            type="button"
            class="aether-fc-editor__button"
            data-action="toggle-templates"
            :disabled="isReadOnly"
            :aria-expanded="showTemplates ? 'true' : 'false'"
            :aria-controls="showTemplates ? elementId(-1, 'templates') : undefined"
            @click="toggleTemplates"
        >
            {{ __('Replace with a template') }}
        </button>

        <div v-if="steps.length === 0 || showTemplates" :id="elementId(-1, 'templates')" class="aether-fc-editor__templates" role="group" :aria-labelledby="elementId(-1, 'templates-title')">
            <p :id="elementId(-1, 'templates-title')" class="aether-fc-editor__templates-title">{{ steps.length === 0 ? __('Start from a template') : __('Replace with a template') }}</p>
            <p class="aether-fc-editor__field-help">
                {{ steps.length === 0 ? __('Each fills in example steps for you to replace with your own.') : __('Each replaces the steps you have now with example steps; you will be asked first.') }}
            </p>
            <div v-for="template in templates" :key="template.name" class="aether-fc-editor__template">
                <button
                    :id="elementId(-1, `template-${template.name}`)"
                    type="button"
                    class="aether-fc-editor__button"
                    :data-action="`template-${template.name}`"
                    :disabled="isReadOnly"
                    :aria-describedby="elementId(-1, `template-${template.name}-help`)"
                    @click="chooseTemplate(template.name)"
                >
                    {{ __(template.title) }}
                </button>
                <p :id="elementId(-1, `template-${template.name}-help`)" class="aether-fc-editor__field-help">{{ __(template.description) }}</p>
            </div>

            <div v-if="pendingTemplate !== null" class="aether-fc-editor__confirm" role="group" :aria-labelledby="elementId(-1, 'confirm-template-text')">
                <p :id="elementId(-1, 'confirm-template-text')">{{ templateConfirmText }}</p>
                <button :id="elementId(-1, 'confirm-template')" type="button" class="aether-fc-editor__button aether-fc-editor__button--danger" data-action="confirm-template" :disabled="isReadOnly" @click="applyTemplate(pendingTemplate)">
                    {{ __('Replace my steps') }}
                </button>
                <button type="button" class="aether-fc-editor__button" data-action="cancel-template" :disabled="isReadOnly" @click="cancelTemplate">
                    {{ __('Keep my steps') }}
                </button>
            </div>
        </div>
    </div>
</template>

<script>
// Options API, so the component reads value, update() and isReadOnly from the mixin.
import { FieldtypeMixin as Fieldtype } from '@statamic/cms';
import { check, MAX_DETAILS, MAX_LABEL, MAX_TITLE } from '../../flowchart/checker.js';
import { TEMPLATES, fromTemplate } from '../../flowchart/templates.js';
import {
    MAX_CHOICES,
    MAX_STEPS,
    MIN_CHOICES,
    addChoice,
    addStep,
    choiceOptions,
    moveStep,
    newId,
    nextOptions,
    normalize,
    referrers,
    removeChoice,
    removeStep,
    setType,
    stepName,
    updateChoice,
    updateStep,
} from '../../flowchart/steps.js';

export default {
    mixins: [Fieldtype],

    data() {
        return {
            // The key of the step whose removal is waiting for a yes, or null
            pending: null,
            // The element to focus once the field's new value has rendered, worked out then
            focusNext: null,
            // Whether a saved value has yet to come back from the store
            awaiting: false,
            // Whether the templates are open on a flowchart that has steps
            showTemplates: false,
            // The name of the template waiting for a yes to replace the steps, or null
            pendingTemplate: null,
        };
    },

    watch: {
        // An empty flowchart shows the templates and fills at once, so nothing opened for replacing stays
        'steps.length'(length) {
            if (length === 0) {
                this.showTemplates = false;
                this.pendingTemplate = null;
            }
        },

        // Statamic hands the saved value back through the store, so focus moves once it arrives
        value() {
            this.awaiting = false;
            this.$nextTick(() => this.applyFocus());
        },
    },

    computed: {
        /** @returns {ReturnType<typeof normalize>} The stored steps, every field set. */
        steps() {
            return normalize(this.value);
        },

        /** @returns {string[]} The messages the save would fail with now. */
        problems() {
            return check(this.steps);
        },

        /** @returns {string} The one line the live region announces: how many problems there are. */
        summary() {
            const count = this.problems.length;
            if (count === 0) {
                return this.__('No problems found.');
            }

            return count === 1 ? this.__('Fix this before saving:') : this.__('Fix these :count problems before saving:', { count });
        },

        /**
         * What a collapsed page builder set shows for the field: the step count and the first
         * title, in place of the mixin's raw value.
         *
         * @returns {string|undefined}
         */
        replicatorPreview() {
            if (!this.showFieldPreviews) {
                return undefined;
            }

            const count = this.steps.length === 1 ? this.__('1 step') : this.__(':count steps', { count: this.steps.length });
            const first = this.steps[0]?.title.trim() ?? '';

            return first === '' ? count : `${count}: ${first}`;
        },

        /** @returns {typeof TEMPLATES} The starting points the editor offers. */
        templates() {
            return TEMPLATES;
        },

        /** @returns {string} The question asked before a template replaces the steps. */
        templateConfirmText() {
            const template = TEMPLATES.find((candidate) => candidate.name === this.pendingTemplate);

            const name = `“${this.__(template?.title ?? '')}”`;

            return this.steps.length === 1
                ? this.__('Replace the step in this flowchart with the :template template? The step you have now will be removed.', { template: name })
                : this.__('Replace the :count steps in this flowchart with the :template template? The steps you have now will be removed.', { count: this.steps.length, template: name });
        },

        /** @returns {object} The limits the fields and buttons stop at, the server's. */
        limits() {
            return { title: MAX_TITLE, details: MAX_DETAILS, label: MAX_LABEL, maxSteps: MAX_STEPS, minChoices: MIN_CHOICES, maxChoices: MAX_CHOICES };
        },
    },

    methods: {
        /**
         * An element id unique to this field on the page, for a step's control (or the list's, at -1).
         *
         * @param {number} index
         * @param {string} part
         * @returns {string}
         */
        elementId(index, part) {
            return `aether-fc-${this.$.uid}-${index < 0 ? 'list' : this.stepKey(index)}-${part}`;
        },

        /**
         * A key that stays with a step when it moves: its id, made safe for an element id (each
         * character but a letter, digit or hyphen written as `_<code point>_`, so two ids never
         * share a key), or its position for a step with no id or one that repeats an earlier step's id.
         *
         * @param {number} index
         * @returns {string}
         */
        stepKey(index) {
            const id = this.steps[index]?.id ?? '';
            const first = this.steps.findIndex((step) => step.id === id);

            return id !== '' && first === index ? `id-${id.replace(/[^A-Za-z0-9-]/g, (character) => `_${character.codePointAt(0)}_`)}` : `at-${index}`;
        },

        /** @returns {string} The step's heading: "Step 3: Ask for a referral". */
        stepName(index) {
            return stepName(this.steps, index);
        },

        /** @returns {string} How a button names its step: "step 3, 'Ask for a referral'". */
        stepRef(index) {
            const title = this.steps[index].title.trim();

            return title === '' ? this.__('step :number', { number: index + 1 }) : this.__("step :number, ':title'", { number: index + 1, title });
        },

        /**
         * Hidden words that finish a button's name, with the space Vue would trim from the start
         * of the element's text, so "Move up" and "step 3" do not run together.
         *
         * @param {string} words
         * @returns {string}
         */
        spaced(words) {
            return ` ${words}`;
        },

        /**
         * A character count, such as "12 of 80 characters", counted as the page counts them. Past
         * the limit it says the page shows only the first ones, as the save warns.
         *
         * @returns {string}
         */
        count(value, max) {
            const count = Array.from(value).length;

            return count > max ? this.__(':count of :max characters: the page shows the first :max', { count, max }) : this.__(':count of :max characters', { count, max });
        },

        nextOptions(index) {
            return nextOptions(this.steps, index);
        },

        choiceOptions(index, target) {
            return choiceOptions(this.steps, index, target);
        },

        /** Store a new step list. */
        save(steps) {
            this.awaiting = true;
            this.update(steps);
        },

        setField(index, field, value) {
            this.save(updateStep(this.steps, index, { [field]: value }));
        },

        setChoice(index, choiceIndex, field, value) {
            this.save(updateChoice(this.steps, index, choiceIndex, { [field]: value }));
        },

        changeType(index, type) {
            this.save(setType(this.steps, index, type));
        },

        /** Add a step at the end, and put focus in its title. */
        add() {
            const index = this.steps.length;
            this.save(addStep(this.steps, newId(this.steps)));
            this.focusAfterRender(() => this.elementId(index, 'title'));
        },

        /** Add a choice to a decision, and put focus in its label. */
        newChoice(index) {
            const choiceIndex = this.steps[index].choices.length;
            this.save(addChoice(this.steps, index));
            this.focusAfterRender(() => this.elementId(index, `choice-${choiceIndex}-label`));
        },

        /** Remove a choice, and put focus on the choice before it or the add button. */
        dropChoice(index, choiceIndex) {
            this.save(removeChoice(this.steps, index, choiceIndex));
            this.focusAfterRender(() => (choiceIndex > 0 ? this.elementId(index, `choice-${choiceIndex - 1}-label`) : this.elementId(index, 'add-choice')));
        },

        /** Move a step, and keep focus on the button that moved it, or its pair at either end. */
        move(index, offset) {
            const to = index + offset;
            this.save(moveStep(this.steps, index, offset));
            const ends = offset < 0 ? to === 0 : to === this.steps.length - 1;
            this.focusAfterRender(() => this.elementId(to, (offset < 0) !== ends ? 'up' : 'down'));
        },

        /** Remove a step at once when nothing goes to it; otherwise ask first. */
        askRemove(index) {
            if (referrers(this.steps, index).length === 0) {
                this.remove(index);

                return;
            }

            this.pending = this.stepKey(index);
            this.focusAfterRender(() => this.elementId(index, 'confirm'));
        },

        /** @returns {string} The question asked before removing a step other steps go to. */
        confirmText(index) {
            const positions = referrers(this.steps, index).map((position) => this.__('step :number', { number: position }));
            const list = positions.length > 1 ? `${positions.slice(0, -1).join(', ')} ${this.__('and')} ${positions.at(-1)}` : positions[0];

            const sentence = positions.length > 1 ? ':list go to this step. Remove it anyway? Each will be listed above as a problem to fix.' : ':list goes to this step. Remove it anyway? It will be listed above as a problem to fix.';

            return this.__(sentence, { list: list.charAt(0).toUpperCase() + list.slice(1) });
        },

        cancelRemove(index) {
            this.pending = null;
            this.focusAfterRender(() => this.elementId(index, 'remove'));
        },

        /** Remove a step, and put focus in the previous step's title, or on the add button. */
        remove(index) {
            this.pending = null;
            this.save(removeStep(this.steps, index));
            this.focusAfterRender(() => (index > 0 ? this.elementId(index - 1, 'title') : this.elementId(-1, 'add')));
        },

        /** Open or close the templates on a flowchart that has steps. */
        toggleTemplates() {
            this.showTemplates = !this.showTemplates;
            this.pendingTemplate = null;
        },

        /** Fill an empty flowchart from a template at once; ask first when it has steps. */
        chooseTemplate(name) {
            if (this.steps.length === 0) {
                this.applyTemplate(name);

                return;
            }

            this.pendingTemplate = name;
            this.focusAfterRender(() => this.elementId(-1, 'confirm-template'));
        },

        /** Replace the steps with a template's, and put focus in step 1's title. */
        applyTemplate(name) {
            this.pendingTemplate = null;
            this.showTemplates = false;
            this.save(fromTemplate(name));
            this.focusAfterRender(() => this.elementId(0, 'title'));
        },

        /** Keep the steps, and put focus back on the template that was chosen. */
        cancelTemplate() {
            const name = this.pendingTemplate;
            this.pendingTemplate = null;
            this.focusAfterRender(() => this.elementId(-1, `template-${name}`));
        },

        /**
         * Focus an element once the change has rendered. The id is worked out after the render,
         * because the store's new value reaches the field on the next tick.
         *
         * @param {() => string} id
         */
        focusAfterRender(id) {
            this.focusNext = id;
            if (!this.awaiting) {
                this.$nextTick(() => this.applyFocus());
            }
        },

        /** Focus the element waiting for it, or the add button when it is gone or disabled. */
        applyFocus() {
            const id = this.focusNext;
            this.focusNext = null;
            if (!id) {
                return;
            }

            const element = document.getElementById(id());
            if (element && !element.disabled) {
                element.focus();
            } else {
                this.$refs.add?.focus();
            }
        },
    },
};
</script>
