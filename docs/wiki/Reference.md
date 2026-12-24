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
