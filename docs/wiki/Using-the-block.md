Every field, menu and button of the Flowchart block in the Control Panel, and what each message means. For a first block from start to finish, follow the [Walkthrough](Walkthrough.md).

## Insert the block

Edit a page, open its page builder field, and choose **Flowchart** from the **Interactive** group. The block has these fields:

| Field | What to put in it |
| --- | --- |
| **Block Heading** | The name of the process, such as "Getting a referral to the Spine Clinic". Required: screen reader users find the flowchart by it. |
| **Heading Level** | **Heading 2** to **Heading 5**: the level below the heading the block sits under, and Heading 2 on a page with no other headings. |
| **Introduction** | Optional. One paragraph shown above the steps, such as who the process is for, up to 300 characters. |
| **Steps** | The steps, edited as a list of cards (below). |
| **Background Color** | The page builder's background choice, as on the other blocks. |
| **Content Width** | **Wide** (1020px) or **Content** (630px). The background runs the full width either way. |

A collapsed block shows the number of steps and the first step's title.

## Start from a template

On an empty flowchart, **Start from a template** offers three sets of example steps to replace with your own:

- **Simple process**: three steps, one after another.
- **Yes or no decision**: a question with two answers, each leading to its own last step.
- **Referral path**: a question whose "no" answer leads to an extra step and back to the main path.

Each passes the checks as it is. On a flowchart that has steps, **Replace with a template** opens the same choices, and choosing one asks "Replace the 3 steps in this flowchart with the “Simple process” template? The steps you have now will be removed." first: **Replace my steps** goes ahead, and **Keep my steps** changes nothing.

## Write a step

Each step is a card with:

- **Title**: what the reader does or decides, in a few words, up to 80 characters.
- **Details (optional)**: anything the reader needs to finish the step, in plain text, up to 300 characters. Details show in the numbered list and not in the chart.
- **Type**: **Next step**, which goes to one place, or **Decision**, which asks a question with two to four answers.

Under each text field a count shows the characters used against the limit, such as "52 of 80 characters". Past the limit it says "92 of 80 characters: the page shows the first 80", and the page shows only that many.

**Add a step** adds a card at the end, up to 20 steps, and moves focus to its **Title**. At 20 it is disabled and says "A flowchart can have up to 20 steps. Remove one to add another."

## Choose where a step goes

A next step has **Then go to**, a menu of:

- **The step below**, which follows the list. On the last step it reads **Nothing below: this is the last step**.
- **The end**, which makes the step a last step wherever it is in the list.
- Every other step, by its current number and title.

A decision has **Choices** instead: each choice has a **Choice 1 label**, such as "Yes" or "No", up to 40 characters, and **Choice 1 goes to**, a menu of the steps that starts at **Choose a step**. A new decision has two empty choices. **Add a choice** adds one, up to 4 ("A decision can have up to 4 choices."), and **Remove choice** stops at two.

A step a menu names is stored by its id, not its number, so it keeps following that step when the steps are reordered.

## Reorder and remove steps

**Move up** and **Move down** move a step one place; focus stays on the button. Each button names its step to a screen reader, such as "Move up step 3, 'Ask for a referral'".

**Remove** takes a step out at once when nothing goes to it, and focus moves to the title of the step before it, or to **Add a step**. When other steps go to it, it asks first, naming them: "Step 2 goes to this step. Remove it anyway? It will be listed above as a problem to fix." **Keep** changes nothing. After a removal, a choice that went to the step has no target, and a next step that went to it is named as going to a step that is not in this flowchart; both show in the notice until a new target is chosen.

## Fix what the notice lists

The notice above the steps lists every problem the save would be refused for, in the same words the save uses, and updates as you type. It reads **No problems found.** when there are none. Screen readers hear only its first line, the number of problems.

| Message | What it means |
| --- | --- |
| Add a title. Screen reader users find the flowchart by it. | The block heading is empty. |
| Add a step. | The flowchart has no steps. |
| Step 3 has no title. Add one. | A step's title is empty. |
| Choice 2 of step 4, 'Do you have a referral?', has no label. Add one. | A decision's choice has no label. |
| Choice 2 of step 4, 'Do you have a referral?', does not go to a step. Choose one. | A choice's menu is still on **Choose a step**, or its step was removed. |
| Step 3, 'Ask for a referral', goes to a step that is not in this flowchart. Choose another. | **Then go to** named a step that was removed. |
| Step 4, 'Do you have a referral?', is a decision with fewer than two choices. Add a choice, or make it a step. | A decision needs two to four choices. |
| Step 5, 'Call the clinic', cannot be reached from step 1. Point a choice or a next step to it, or remove it. | No path from step 1 leads to the step. |
| No path from step 1 ends. Make at least one step the last step. | Every path loops. Set a step's **Then go to** to **The end**, or leave the last step on the step below. |

A step with no title is named by its number alone ("Step 3"). Fix each problem until the notice reads **No problems found.**, then save. A save with a problem left is refused with the same messages, under **Steps**.

## Reference

- [Writing good steps](Writing-good-steps.md): turning a process into steps people can follow.
- [Reference](Reference.md): the stored values, the limits and the checks.
- [Accessibility](Accessibility.md): what the page gives readers, and what has been checked.
- [Troubleshooting](Troubleshooting.md): messages and behavior, with causes and fixes.
