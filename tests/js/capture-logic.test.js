import { test } from 'node:test';
import assert from 'node:assert/strict';
import { assessFrame, StabilityGate, yawFromMatrix } from '../../resources/js/verification/capture-logic.js';

const matrix = (angle) => {
    const r = angle * Math.PI / 180;
    return { data: [Math.cos(r), 0, -Math.sin(r), 0, 0, 1, 0, 0, Math.sin(r), 0, Math.cos(r), 0, 0, 0, 0, 1] };
};
const face = (angle) => ({ faceLandmarks: [[{x: .3, y: .2}, {x: .7, y: .8}]], facialTransformationMatrixes: [matrix(angle)] });

test('pose guidance fails closed on missing data and rejects wrong conditions', () => {
    assert.equal(yawFromMatrix(null), null);
    assert.equal(assessFrame({}, 100, 20, 'front'), 'no-face');
    assert.equal(assessFrame({faceLandmarks: [[], []]}, 100, 20, 'front'), 'multiple-faces');
    assert.equal(assessFrame(face(0), 20, 20, 'front'), 'lighting');
    assert.equal(assessFrame(face(0), 100, 1, 'front'), 'clarity');
    assert.equal(assessFrame(face(0), 100, 20, 'front'), 'ready');
    assert.equal(assessFrame(face(0), 100, 20, 'left'), 'angle');
    assert.equal(assessFrame(face(30), 100, 20, 'left'), 'ready');
    assert.equal(assessFrame(face(-30), 100, 20, 'right'), 'ready');
});

test('stability requires uninterrupted time and resets after invalid frames', () => {
    const gate = new StabilityGate(1500);
    assert.equal(gate.update(true, 100), false);
    assert.equal(gate.update(true, 1599), false);
    assert.equal(gate.update(false, 1600), false);
    assert.equal(gate.update(true, 2000), false);
    assert.equal(gate.update(true, 3500), true);
});
