import { test } from 'node:test';
import assert from 'node:assert/strict';
import { CaptureEngine } from '../../resources/js/verification/capture-engine.js';

test('camera access requires explicit consent and unsupported devices fail closed', async () => {
    const oldWindow = globalThis.window;
    globalThis.window = { isSecureContext: false, addEventListener() {}, removeEventListener() {} };
    const engine = new CaptureEngine({ video: {}, onGuidance() {} });
    try {
        await assert.rejects(engine.start(false), /consent-required/);
        await assert.rejects(engine.start(true), /camera-unavailable/);
    } finally { globalThis.window = oldWindow; }
});

test('stop releases tracks, video and landmarker even when called twice', () => {
    const oldWindow = globalThis.window;
    globalThis.window = { removeEventListener() {} };
    let stopped = 0, closed = 0;
    const video = { srcObject: {} };
    const engine = new CaptureEngine({ video });
    engine.stream = { getTracks: () => [{ stop: () => stopped++ }, { stop: () => stopped++ }] };
    engine.landmarker = { close: () => closed++ };
    try {
        engine.stop(); engine.stop();
        assert.equal(stopped, 2); assert.equal(closed, 1); assert.equal(video.srcObject, null);
    } finally { globalThis.window = oldWindow; }
});
