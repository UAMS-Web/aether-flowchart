The names the Flowchart block stores its data under. Saved pages depend on them, so none of them changes without a migration.

## Handles

| Thing | Handle |
| --- | --- |
| Page builder block | `uamsweb_block_flowchart` |
| Block fieldset | `aether-flowchart::uamsweb_block_flowchart` |
| Fieldtype of the steps field | `aether_flowchart` |

## Block fields

| Field | Type | Values | Default | Notes |
| --- | --- | --- | --- | --- |
| `block_heading` | text | any text | none | Required. Imported from `aether-page-builder::uamsweb_common_block.block_heading`. |
| `heading_level` | select | `2`, `3`, `4`, `5` | `2` | Stored as text. Match the page outline. |
| `intro` | textarea | one paragraph | none | Optional, at most 300 characters. |
| `steps` | `aether_flowchart` | a step list | none | Required. Saving fails while the checks find a problem. |
| `background_color` | select | `bg-auto`, `bg-white`, `bg-gray` | `bg-auto` | Imported from `aether-page-builder::uamsweb_common_block.background_color_simple`. |
| `content_width` | select | `wide`, `content` | `wide` | |

## Step list

The `steps` value is a list of steps. Each step is stored with exactly these keys:

| Key | Holds |
| --- | --- |
| `id` | The step's id. A step saved without one gets `step-` and eight hexadecimal digits, and an id is never changed after that, because targets name steps by it. |
| `title` | The step's title, at most 80 characters on the page. |
| `details` | More about the step, at most 300 characters on the page. |
| `type` | `next` for a step, or `decision` for a question with choices. |
| `next` | For a `next` step: the id of the step that follows, `end`, or empty for the step below (the last step ends). |
| `choices` | For a decision: two to four choices, each `label` (at most 40 characters on the page) and `target` (a step id). |

Text over a limit is shortened on the page with a warning, and a flowchart over 20 steps or a decision over 4 choices keeps the first ones, also with a warning. The view receives the warnings alongside the steps.

## Checks

A save fails, with one message per problem, when:

- a step has no title;
- a choice has no label, or its target names no step in the flowchart;
- a `next` step names a step that is not in the flowchart, which also catches removing a step other steps point to;
- a decision has fewer than two choices;
- a step cannot be reached from step 1;
- no path from step 1 ends.

## On the page

The block prints the text version of a flowchart: a section labeled by its heading, at the level chosen in `heading_level`; the intro, when there is one; and the steps as a numbered list. A decision's choices are a list of links under its step, and each link names the step it goes to by number and title.

| Step | What it prints under its title and details |
| --- | --- |
| A step that goes to the step below | Nothing. |
| A step that jumps to another step | "Then go to step 4: Schedule your visit." |
| The last step, or one whose `next` is `end` | "This is the last step." |
| A choice with a one-word label | "If yes, go to step 4: Schedule your visit." |
| A choice with a longer label | "Insured through Arkansas Medicaid: go to step 5: Call the clinic." |

Every value is printed as text, so a step typed with `<`, quotes, `&amp;` or `{{` shows as typed. The ids in the block start with the page builder's block id (`module-<id>`), so two flowcharts on one page never share an id, and every link points to a step in the same block.

A flowchart with no steps, or one that fails a check above, prints nothing on the page; the other blocks print as usual.

The section carries the page builder's background class, and `aether-fc--wide` or `aether-fc--content` from `content_width`, which caps the steps at 1020px or 630px. The block's stylesheet, `public/vendor/aether-flowchart/css/flowchart.css`, is linked once per page; see [Installation (README)](https://github.com/UAMS-Web/aether-flowchart#installation) for publishing it.
