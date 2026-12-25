/**
 * Every line of text in a drawn chart that reaches outside its shape, as the browser lays it out.
 *
 * Runs in the page. A step's text must sit inside its box, stadium or diamond, and a choice
 * label's inside its white ground. Each line's box is tested at its four corners, against the
 * shape's real outline: rounded corners and the diamond's edges count.
 *
 * @returns {{ lines: number, overflows: string[] }} How many lines were measured, and each overflow.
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

    return { lines, overflows: found };
}
