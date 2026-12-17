// Development heuristics only: thresholds and orientation require device calibration.
export const POSITIONS = ['front', 'left', 'right'];

export function yawFromMatrix(matrix) {
    const values = matrix?.data;
    if (!values || values.length !== 16 || !Array.from(values).every(Number.isFinite)) return null;
    return Math.atan2(-values[2], Math.hypot(values[0], values[1])) * 180 / Math.PI;
}

export function assessFrame(result, luminance, edgeScore, position) {
    const faces = result?.faceLandmarks ?? [];
    if (faces.length !== 1) return faces.length === 0 ? 'no-face' : 'multiple-faces';
    if (!Number.isFinite(luminance) || luminance < 45) return 'lighting';
    if (!Number.isFinite(edgeScore) || edgeScore < 5) return 'clarity';
    const points = faces[0];
    if (!points?.length || points.some((point) => !Number.isFinite(point.x) || !Number.isFinite(point.y))) return 'position';
    const xs = points.map((point) => point.x), ys = points.map((point) => point.y);
    const minX = Math.min(...xs), maxX = Math.max(...xs), minY = Math.min(...ys), maxY = Math.max(...ys);
    if (minX < .15 || maxX > .85 || minY < .08 || maxY > .92 || maxX - minX < .22) return 'position';
    const yaw = yawFromMatrix(result.facialTransformationMatrixes?.[0]);
    if (yaw === null) return 'position';
    // Pose estimates are approximate; round to whole degrees before applying the guidance bands.
    const angle = Math.sign(yaw) * Math.round(Math.abs(yaw));
    const valid = position === 'front' ? Math.abs(angle) <= 10 : position === 'left' ? angle >= 25 && angle <= 40 : position === 'right' && angle <= -25 && angle >= -40;
    return valid ? 'ready' : 'angle';
}

export class StabilityGate {
    constructor(duration = 1500) { this.duration = duration; this.started = null; }
    reset() { this.started = null; }
    update(valid, now) {
        if (!valid || !Number.isFinite(now)) { this.reset(); return false; }
        if (this.started === null || now < this.started) { this.started = now; return false; }
        return now - this.started >= this.duration;
    }
}
