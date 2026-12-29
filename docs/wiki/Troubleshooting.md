One entry per symptom, as you meet it: the message or behavior, its cause, and the fix.

- [The save is refused with a message about a step](#the-save-is-refused-with-a-message-about-a-step)
- [The page shows nothing where the block is](#the-page-shows-nothing-where-the-block-is)
- [The steps show without the block's styles](#the-steps-show-without-the-blocks-styles)
- [The chart does not show above the steps](#the-chart-does-not-show-above-the-steps)
- [Fixed](#fixed)

## The save is refused with a message about a step

The save fails, and the **Steps** field shows one or more messages such as:

```text
Choice 2 of step 2, 'Do you have a referral?', does not go to a step. Choose one.
Step 5, 'Call the clinic', cannot be reached from step 1. Point a choice or a next step to it, or remove it.
No path from step 1 ends. Make at least one step the last step.
```

**Cause:** a check failed: a step has no title, a choice has no label or goes nowhere, a step goes to a step that is not in the flowchart (removing a step other steps went to does this), a decision has fewer than two choices, a step cannot be reached from step 1, or no path ends. The notice above the steps lists the same messages before you save.

**Fix:** do what each message says, until the notice reads **No problems found.**, then save. [Using the block](Using-the-block.md#fix-what-the-notice-lists) explains every message.

## The page shows nothing where the block is

The other blocks print, and the Flowchart block prints nothing.

**Cause:** the block has no steps, or its stored steps fail a check, as steps saved outside the Control Panel (imported, or written by hand) can.

**Fix:** edit the page in the Control Panel: the notice above the steps names each problem. Fix them and save.

## The steps show without the block's styles

The steps print as a plain numbered list, and the browser cannot load `/vendor/aether-flowchart/css/flowchart.css`.

**Cause:** the block's stylesheet was not copied to the host, or an upgrade left an older copy.

**Fix:** run `php artisan vendor:publish --tag=aether-flowchart --force` on the host.

## The chart does not show above the steps

The numbered steps print, and no chart sits above them.

**Cause:** the chart is hidden on a block narrower than 600px and in forced colors mode, where the steps alone are easier to read. Otherwise it was left out: the log holds the warning "The flowchart chart could not be drawn" or "The flowchart chart is too large to send", with the chart's cache key.

**Fix:** widen the window, or view the page without forced colors. A chart too large to send stays out until a step changes; for a chart that could not be drawn, [report a problem](https://github.com/UAMS-Web/aether-flowchart/issues) with the warning's text.

## Fixed

Problems fixed in a release stay here, with the release that fixed them, instead of being deleted.

### Adding the block shows "Something went wrong"

With `aether-page-builder` 0.9, choosing **Flowchart** in the page builder's set picker shows "Something went wrong", and no block is added. The log holds:

```text
local.ERROR: Statamic\Http\Controllers\CP\Fieldtypes\ReplicatorSetController::flattenSets(): Argument #1 ($sets) must be of type array, null given
```

**Cause:** a page builder defect that affected every block a page builder field offers through its registry, not only this one: [`UAMS-Web/aether-page-builder#176`](https://github.com/UAMS-Web/aether-page-builder/issues/176). `aether-page-builder` 0.10.0 fixes it, and the add-on accepts 0.9 or later.

**Fix:** update `uams-web/aether-page-builder` to 0.10.0 or later. A Flowchart block already on a page edits and saves as usual on either release.
