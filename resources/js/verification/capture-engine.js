import { FaceLandmarker, FilesetResolver } from '@mediapipe/tasks-vision';
import { assessFrame, POSITIONS, StabilityGate } from './capture-logic.js';

// Guided camera capture is used by identity verification. The resulting stills are not proof of liveness.
export class CaptureEngine {
    constructor({ video, wasmPath, modelPath, onGuidance, onCapture, onComplete }) {
        Object.assign(this, { video, wasmPath, modelPath, onGuidance, onCapture, onComplete });
        this.position = 0; this.gate = new StabilityGate(); this.stream = null; this.landmarker = null;
        this.animation = null; this.generation = 0; this.lastVideoTime = -1; this.processingCapture = false;
        this.onPageHide = () => this.stop();
    }

    async start(consent, positions = POSITIONS) {
        if (!consent) throw new Error('consent-required');
        if (!positions.length || positions.some((position) => !POSITIONS.includes(position))) throw new Error('invalid-position');
        if (!navigator.mediaDevices?.getUserMedia || !window.isSecureContext) throw new Error('camera-unavailable');
        this.stop();
        this.positions = [...positions]; this.position = 0; this.lastVideoTime = -1;
        window.addEventListener('pagehide', this.onPageHide, { once: true });
        const generation = this.generation;
        try {
            const vision = await FilesetResolver.forVisionTasks(this.wasmPath);
            const landmarker = await FaceLandmarker.createFromOptions(vision, {
                baseOptions: { modelAssetPath: this.modelPath }, runningMode: 'VIDEO', numFaces: 2,
                outputFacialTransformationMatrixes: true,
            });
            if (generation !== this.generation) { landmarker.close(); return; }
            this.landmarker = landmarker;
            const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'user' } }, audio: false });
            if (generation !== this.generation) { stream.getTracks().forEach((track) => track.stop()); return; }
            this.stream = stream; this.video.srcObject = stream; await this.video.play();
            if (generation === this.generation) this.loop();
        } catch (error) { this.stop(); throw error; }
    }

    loop() {
        if (!this.stream || !this.landmarker || this.processingCapture) return;
        try {
        if (this.video.readyState >= 2 && this.video.currentTime !== this.lastVideoTime) {
            this.lastVideoTime = this.video.currentTime;
            // Raw camera pixels are deliberately not mirrored; mirror only the CSS preview.
            const result = this.landmarker.detectForVideo(this.video, performance.now());
            const canvas = document.createElement('canvas'); canvas.width = 96; canvas.height = 96;
            const context = canvas.getContext('2d', { willReadFrequently: true });
            context.drawImage(this.video, 0, 0, 96, 96);
            const pixels = context.getImageData(0, 0, 96, 96).data;
            let light = 0, edges = 0;
            for (let i = 0; i < pixels.length; i += 4) {
                const value = .299 * pixels[i] + .587 * pixels[i + 1] + .114 * pixels[i + 2];
                light += value;
                if ((i / 4) % 96) edges += Math.abs(value - (.299 * pixels[i - 4] + .587 * pixels[i - 3] + .114 * pixels[i - 2]));
            }
            const guidance = assessFrame(result, light / 9216, edges / (96 * 95), this.positions[this.position]);
            this.onGuidance?.(guidance, this.positions[this.position]);
            if (this.gate.update(guidance === 'ready', performance.now())) {
                this.gate.reset();
                this.processingCapture = true;
                const captureGeneration = this.generation;
                Promise.resolve(this.onCapture?.(this.positions[this.position], this.video)).then(() => {
                    if (captureGeneration !== this.generation) return;
                    this.processingCapture = false;
                    if (++this.position === this.positions.length) { this.stop(); this.onComplete?.(); return; }
                    this.loop();
                }).catch((error) => {
                    if (captureGeneration !== this.generation) return;
                    console.error('Guided camera capture failed:', error);
                    this.stop(); this.onGuidance?.('camera-error', null);
                });
                return;
            }
        }
        this.animation = requestAnimationFrame(() => this.loop());
        } catch (error) { console.error('Guided camera frame failed:', error); this.stop(); this.onGuidance?.('camera-error', null); }
    }

    stop() {
        this.generation++; this.processingCapture = false; if (this.animation !== null) cancelAnimationFrame(this.animation);
        window.removeEventListener('pagehide', this.onPageHide);
        this.stream?.getTracks().forEach((track) => track.stop()); this.stream = null;
        if (this.video) this.video.srcObject = null;
        this.landmarker?.close(); this.landmarker = null; this.animation = null; this.gate.reset();
    }
}
