const RAMP = ' .:-=+*#%@';

/**
 * The picture of the hero ground: an ASCII field on an 8 × 16 cell. Raw, drifting cells on the left resolve into one
 * column per member state on the right, each as tall as its standard rate.
 *
 * Only a few cells change their glyph or colour from one frame to the next, so a frame paints those and leaves the rest.
 */
export function rateField(context, rates) {
    const sorted = [...rates].map(Number).filter((rate) => rate > 0).sort((a, b) => a - b);
    const low = sorted[0] ?? 0;
    const high = sorted[sorted.length - 1] ?? 1;
    let columns = 0;
    let rows = 0;
    let whole = true;
    // One entry per cell, column after column: how strong the waves are, the bar on it, and what the canvas shows.
    let strength = [];
    let bars = [];
    let shown = [];

    // The heavy glyphs can reach a pixel into the next cell, where clearing one would cut the other: they stay in theirs.
    const paint = (glyph, color, x, y) => {
        const clip = whole && '*#%@'.includes(glyph);
        context.fillStyle = color;

        if (clip) {
            context.save();
            context.beginPath();
            context.rect(x, y, 8, 16);
            context.clip();
        }

        context.fillText(glyph, x, y);

        if (clip) {
            context.restore();
        }
    };

    return {
        resize(width, height, ratio) {
            columns = Math.ceil(width / 8);
            rows = Math.ceil(height / 16);
            whole = Number.isInteger(8 * ratio);
            strength = new Float64Array(columns * rows);
            bars = new Float64Array(columns * rows);
            shown = new Uint8Array(columns * rows);

            const start = Math.floor(columns * 0.55);
            const span = (columns - start) / sorted.length;
            const floor = rows - 4;

            for (let column = 0; column < columns; column++) {
                const rate = column >= start ? sorted[Math.min(sorted.length - 1, Math.floor((column - start) / span))] : undefined;
                const top = floor * (1 - (0.3 + ((rate - low) / (high - low || 1)) * 0.55));
                const barred = rate && (column - start) % span < span - 1;

                for (let row = 0; row < rows; row++) {
                    const cell = column * rows + row;
                    strength[cell] = Math.min(1, Math.max(0, (column / columns - 0.3) / 0.4)) * Math.min(1, (rows - row) / (rows * 0.2)) * 0.6;
                    bars[cell] = barred && row >= top && row < floor ? 0.95 - ((row - top) / (floor - top)) * 0.5 : -1;
                }
            }
        },

        draw(time, pointer, colors, all) {
            // A cell that ends inside a device pixel (a zoom of 110 %) shares it with its neighbour and cannot be
            // cleared alone.
            if (all || !whole) {
                context.clearRect(0, 0, columns * 8, rows * 16);
                shown.fill(0);
            }

            const across = Array.from({ length: columns }, (_, column) => Math.sin(column * 0.37 + time * 0.9));
            const down = Array.from({ length: rows }, (_, row) => Math.cos(row * 0.53 - time * 0.6));
            const diagonal = Array.from({ length: columns + rows }, (_, sum) => Math.sin(sum * 0.11 + time * 0.4));

            for (let column = 0; column < columns; column++) {
                const near = pointer && Math.abs(column - pointer.column) < 9;

                for (let row = 0; row < rows; row++) {
                    const cell = column * rows + row;
                    let value = Math.max(((across[column] * down[row] + diagonal[column + row]) * 0.22 + 0.42) * strength[cell], bars[cell]);

                    if (near) {
                        const distance = Math.hypot(column - pointer.column, (row - pointer.row) * 2);
                        value += distance < 9 ? (1 - distance / 9) * 0.3 : 0;
                    }

                    value = Math.min(1, value);
                    const color = value > 0.9 ? 4 : Math.min(3, Math.floor(value * 4));
                    const glyph = value < 0.14 ? 0 : Math.round(value * (RAMP.length - 1));
                    const look = glyph && color * RAMP.length + glyph;

                    if (look === shown[cell]) {
                        continue;
                    }

                    if (shown[cell]) {
                        context.clearRect(column * 8, row * 16, 8, 16);
                    }

                    if (look) {
                        paint(RAMP[glyph], colors[color], column * 8, row * 16);
                    }

                    shown[cell] = look;
                }
            }
        },
    };
}
