By the end of this page you will have a page with a Flowchart block whose steps include a decision, and you will have seen its text version on the page.

It assumes the add-on is installed (see [Installation (README)](https://github.com/UAMS-Web/aether-flowchart#installation)) on a site whose pages use the Aether page builder.

## 1. Add the block

Edit a page in the Control Panel, open its page builder field, and choose **Flowchart** from the **Interactive** group. Fill in **Block Heading**, which is required and names the flowchart for screen reader users, and set **Heading Level** to the level below the heading the block sits under. **Introduction** is optional: one paragraph shown above the steps.

## 2. Write the steps

Under **Steps**, choose a template under **Start from a template** to begin from example steps, then replace their wording; or choose **Add a step** for each step. Focus moves to the new step's **Title**; give each step a title of a few words, and add **Details** where the reader needs more. The count under each field shows how many characters are used.

A new step goes to the step below it. To send it elsewhere, choose another step, or **The end**, in **Then go to**. The menu lists the other steps by their current number and title.

## 3. Add a decision

On a step that asks a question, set **Type** to **Decision**. Two choices appear: give each a label, such as "Yes" or "No", and choose the step it goes to. **Add a choice** adds up to four.

Use **Move up** and **Move down** to reorder steps: a choice or a **Then go to** that names a step keeps following that step. **Remove** takes a step out at once, unless other steps go to it; then it names those steps and asks first.

The notice above the steps lists what the save would be refused for, such as a choice that does not go to a step, in the same words the save uses. Fix each one until it says **No problems found.**

## 4. Save and view the page

Save the entry and view the page. The block shows its heading, the introduction, and the steps as a numbered list. A step that jumps says "Then go to step 4: …", the last step says "This is the last step.", and each choice of a decision is a link, such as "If yes, go to step 4: …", that moves to that step.

**Note:** a save with a problem left is refused with the same message the notice showed; see [Troubleshooting](Troubleshooting.md).

## Go further

- [Using the block](Using-the-block.md): every field, menu and button, and what each message means.
- [Writing good steps](Writing-good-steps.md): how to turn a process into steps people can follow.
- [Reference](Reference.md): the stored values, the limits and the checks.
