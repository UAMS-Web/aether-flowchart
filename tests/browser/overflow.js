/**
 * Every line of text in a drawn chart that reaches outside its shape, and every label out of place,
 * as the browser lays them out.
 *
 * Runs in the page. A step's text must sit inside its box, stadium or diamond, and a choice
 * label's inside its white ground. Each line's box is tested at its four corners, against the
 * shape's real outline: rounded corners and the diamond's edges count. Each label's ground must
 * then sit inside the chart, clear of the other labels and of every step.
 *
 * @returns {{ lines: number, overflows: string[] }} How many lines were measured, and each problem.
 */
export function overflows() {
    const tolerance = 0.5;
    const inside = (shape, x, y) => {
        const box = shape.getBBox();
        if (shape.tagName === 'polygon') {
            const cx = box.x + box.width / 2;
            const cy = box.y + box.height / 2;

            return Math.abs(x - cx) / (box.width / 2 + tolerance) + Math.abs(y - cy) / (box.height / 2 + tolerance) <= 1;
        }

        const r = Math.min(Number(shape.getAttribute('rx')) || 0, box.height / 2, box.width / 2);
        if (x < box.x - tolerance || x > box.x + box.width + tolerance || y < box.y - tolerance || y > box.y + box.height + tolerance) {
            return false;
        }

        const nx = Math.min(Math.max(x, box.x + r), box.x + box.width - r);
        const ny = Math.min(Math.max(y, box.y + r), box.y + box.height - r);

        return Math.hypot(x - nx, y - ny) <= r + tolerance;
    };

    let lines = 0;
    const found = [];
    for (const group of document.querySelectorAll('g.step, g.label')) {
        const shape = group.firstElementChild;
        for (const span of group.querySelectorAll('tspan')) {
            lines++;
            const b = span.getBBox();
            const corners = [[b.x, b.y], [b.x + b.width, b.y], [b.x, b.y + b.height], [b.x + b.width, b.y + b.height]];
            const out = corners.find(([x, y]) => !inside(shape, x, y));
            if (out) {
                found.push(`${JSON.stringify(span.textContent)} reaches ${out[0].toFixed(1)},${out[1].toFixed(1)} outside its ${shape.tagName}`);
            }
        }
    }

    // Each label's ground must sit inside the chart, clear of the other labels and of every step
    const svg = document.querySelector('svg');
    const width = Number(svg.getAttribute('width'));
    const height = Number(svg.getAttribute('height'));
    const grounds = [...document.querySelectorAll('g.label')].map((group) => group.firstElementChild.getBBox());
    const steps = [...document.querySelectorAll('g.step')].map((group) => group.firstElementChild.getBBox());
    const overlap = (a, b) => a.x < b.x + b.width && b.x < a.x + a.width && a.y < b.y + b.height && b.y < a.y + a.height;
    grounds.forEach((ground, number) => {
        if (ground.x < 0 || ground.y < 0 || ground.x + ground.width > width || ground.y + ground.height > height) {
            found.push(`label ${number} leaves the ${width}x${height} chart`);
        }

        grounds.slice(number + 1).forEach((other, offset) => {
            if (overlap(ground, other)) {
                found.push(`labels ${number} and ${number + offset + 1} overlap`);
            }
        });
        steps.forEach((step, index) => {
            if (overlap(ground, step)) {
                found.push(`label ${number} covers step ${index}`);
            }
        });
    });

    return { lines, overflows: found };
}
