// Run by tests/Feature/HeroFieldTest.php, or on its own: node --test tests/js/rate-field.test.mjs
import assert from 'node:assert/strict';
import test from 'node:test';
import { rateField } from '../../resources/js/rate-field.js';

const rates = [17, 18, 19, 20, 21, 21, 22, 23, 24, 25, 25.5, 27];
const colors = ['c1', 'c2', 'c3', 'c4', 'c5'];
const pointers = [null, { column: 40.5, row: 9.2 }, { column: 42, row: 9.4 }, { column: 95, row: 12 }];

// A canvas that remembers what stands in each cell and counts how often it is asked to paint or clear.
const canvas = (ratio = 2) => {
    const cells = new Map();
    const context = {
        count: 0,
        cells,
        save() {},
        beginPath() {},
        rect() {},
        clip() {},
        restore() {},
        clearRect(x, y, width, height) {
            context.count++;
            width === 8 && height === 16 ? cells.delete(`${x},${y}`) : cells.clear();
        },
        fillText(glyph, x, y) {
            context.count++;
            assert.ok(!cells.has(`${x},${y}`), 'a glyph is never painted over another one');
            cells.set(`${x},${y}`, glyph + context.fillStyle);
        },
    };
    const field = rateField(context, rates);
    field.resize(1200, 640, ratio);

    return { context, field, picture: () => [...cells].sort().join() };
};

test('a frame paints only the cells that change and shows the same picture', () => {
    const moving = canvas();
    const whole = canvas();
    const frames = 200;

    for (let frame = 0; frame < frames; frame++) {
        const pointer = pointers[Math.floor(frame / 10) % pointers.length];
        moving.field.draw(frame * 0.035, pointer, colors, false);
        whole.field.draw(frame * 0.035, pointer, colors, true);
        assert.equal(moving.picture(), whole.picture(), `frame ${frame}`);
    }

    assert.ok(whole.context.cells.size > 1000);
    assert.ok(moving.context.count < whole.context.count / 10, `${moving.context.count} operations instead of ${whole.context.count}`);
});

test('a frame is painted whole when cells share a device pixel', () => {
    for (const [ratio, whole] of [[1, false], [1.1, true], [1.25, false], [1.5, false], [1.8, true], [2, false]]) {
        const { context, field } = canvas(ratio);
        field.draw(0, null, colors, true);
        context.count = 0;
        field.draw(0, null, colors, false);
        assert.equal(context.count > 0, whole, `ratio ${ratio}`);
    }
});

test('no rates and no room', () => {
    const { context, field, picture } = canvas();
    field.resize(0, 0, 2);
    field.draw(0, null, colors, true);
    assert.equal(picture(), '');

    const waves = rateField(context, []);
    waves.resize(1200, 640, 2);
    waves.draw(0, null, colors, true);
    assert.ok(context.cells.size > 0);
});
