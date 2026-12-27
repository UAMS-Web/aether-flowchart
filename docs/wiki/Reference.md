The names the Flowchart block stores its data under, the shape of what it stores, its limits and its checks. Saved pages depend on every handle and key here: once a site has Flowchart blocks, none of them changes without a migration of the saved data.

The add-on has no settings: `config/aether-flowchart.php` returns an empty array, and publishing it with the `aether-flowchart-config` tag only places the file in the host.

## Handles

| Thing | Handle |
| --- | --- |
| Composer package | `uams-web/aether-flowchart` |
| PHP namespace | `UAMSWeb\Aether\Flowchart` |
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

## Limits

| Limit | Value | Over it |
| --- | --- | --- |
| Steps in a flowchart | 20 | The page keeps the first 20, with a warning. |
| Choices in a decision | 4 | The page keeps the first 4, with a warning. |
| Characters in a step title | 80 | The page shows the first 80, with a warning. |
| Characters in a step's details | 300 | The page shows the first 300, with a warning. |
| Characters in a choice label | 40 | The page shows the first 40, with a warning. |
| Characters in the intro | 300 | The save is refused. |
| Size of the chart | 200 KB | The page shows the list without the chart, and logs a warning. |
| Block width for the chart | 600px | Below it the chart is hidden. |

The editor stops adding steps and choices at their limits, and counts each text field against its limit; text typed past a limit is saved whole and shortened on the page. The view receives the warnings alongside the steps.

## Checks

A save fails, with one message per problem, when:

- the block heading is empty, or the flowchart has no steps;
- a step has no title;
- a choice has no label, or its target names no step in the flowchart;
- a `next` step names a step that is not in the flowchart, which also catches removing a step other steps point to;
- a decision has fewer than two choices;
- a step cannot be reached from step 1;
- no path from step 1 ends.

[Using the block](Using-the-block.md#fix-what-the-notice-lists) quotes each message.

## The step editor

The Control Panel edits the steps as a list of cards with buttons, never a diagram. [Using the block](Using-the-block.md) describes every field, menu and button, the templates, and each message the notice and the save show.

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

Above the list, the block shows a chart of the steps as an image. The list carries every step, so the chart is hidden from screen readers, and the stylesheet hides it where it cannot be read: on a block narrower than 600px, measured on the block rather than the window, and in forced colors mode. The chart is drawn once for each set of steps and kept in the application cache, so editing a step draws it again on the next view. A chart that cannot be drawn, or one over 200 KB, is left out, and the log holds a warning naming its cache key.

The section carries the page builder's background class, and `aether-fc--wide` or `aether-fc--content` from `content_width`, which caps the steps at 1020px or 630px. The block's stylesheet, `public/vendor/aether-flowchart/css/flowchart.css`, is linked once per page; see [Installation (README)](https://github.com/UAMS-Web/aether-flowchart#installation) for publishing it.
