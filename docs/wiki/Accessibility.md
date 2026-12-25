The Flowchart block is built to meet WCAG 2.1 AA on the White, Gray and Auto backgrounds. This page says how the page works for readers, what is checked automatically, and the checks a person runs before a release.

## How the block works for readers

- **The numbered list carries everything.** Every step, detail, choice and target is in an ordered list, so the number a reader hears is the number used in "Go to step 4." Each jump is a link that names the step's number and title, and points to a step in the same block.
- **The chart is a picture of the same steps.** It is an image with empty alt text inside a figure hidden from assistive technology, placed before the list, so a screen reader reads the list and not the chart. It is never inline SVG.
- **The chart gives way where it would not help.** On a block narrower than 600 pixels, measured on the block rather than the window, and in forced colors mode (Windows Contrast themes), the chart is hidden and the list remains.
- **The block is a section labeled by its heading,** at the level the editor chose, from Heading 2 to Heading 5. Steps are not headings, so a long flowchart does not flood the page outline.
- **Color carries nothing on its own.** Shape and text mark a decision in the chart, and the list says it in words. Text is #212121, details #5D5B5C and links #9D2235, which meet the AA minimum on white and on the theme gray (at least 6.4:1).
- **The page needs no JavaScript,** nothing moves, and a long word wraps rather than pushing the page sideways.

## The editor

- Every field is labeled and has help text. **Add**, **Remove**, **Move up** and **Move down** are buttons whose names include the step, such as "Move up step 3, 'Ask for a referral'".
- The **Then go to** and **goes to** menus name steps by number and title.
- After a move, focus stays on the moved step's button; after a remove, it moves to the previous step's title, or to **Add a step**.
- The notice above the steps lists every problem the save would be refused for; a screen reader hears only its first line, the number of problems, so typing does not repeat a message on every key.

[Using the block](Using-the-block.md) describes each control.

## Checked automatically

These run on every pull request:

| Check | What it covers |
| --- | --- |
| The block view's tests (`FlowchartBlockViewTest`) | The section and its label, the list's order, links only to steps in the same block, every value printed as text, unique ids with two flowcharts on a page, the chart as an image in a hidden figure before the list, and never as inline SVG |
| The chart in Chromium (`tests/browser/chart.spec.js`) | Every title and label inside its shape on every fixture, with planted overflows reported |
| The page in Chromium (`tests/browser/page.spec.js`) | No sideways scrolling at 320 pixels; the chart hidden at 320 pixels, in a 500-pixel column and in forced colors; each check failing with its hiding rule removed |
| The block with axe-core in Chromium (`tests/browser/a11y.spec.js`) | Every fixture printed through the block view, on the White, Gray and Auto backgrounds, at full width and at 320 pixels: no WCAG 2.0, 2.1 or 2.2 A or AA violation, no text whose contrast axe could not measure, and no sideways scrolling; with the text spacing of WCAG 1.4.12, no text cut off; a planted low-contrast color, a planted wide element and a planted clipped box each reported |
| The editor's tests (`FlowchartFieldtype.test.js`) | A visible label and help text on every field, step names in every button, and where focus goes after each add, move and remove |

## Checked by hand before a release

These need a person, and a test page on the UAMS theme with a real process from one department, at both content widths and on all three backgrounds. Record each result in this table, with the release it was run against.

| Check | What passes | Release | Result |
| --- | --- | --- | --- |
| NVDA or JAWS (Windows) | The heading, the intro, each step, its details and choices, and each "Go to step" link are read in order, and the chart is not read | Not yet run | Not yet run |
| VoiceOver (macOS or iOS) | The same, with the rotor's headings and links lists naming the flowchart and its steps | Not yet run | Not yet run |
| 200 percent zoom | Nothing cut off or overlapping, and the chart still readable or hidden | Not yet run | Not yet run |
| 400 percent zoom | The list alone, with no sideways scrolling | Not yet run | Not yet run |
| Forced colors (Windows Contrast themes) | The chart hidden; the text, links and focus outline visible in the theme's colors | Not yet run | Not yet run |

## Report a problem

Open an [issue](https://github.com/UAMS-Web/aether-flowchart/issues) with the page, the browser and any screen reader, what happened, and what you expected.
