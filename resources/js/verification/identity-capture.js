import { CaptureEngine } from './capture-engine.js';

document.querySelectorAll('[data-identity-capture]').forEach((panel) => {
    const form = panel.querySelector('form');
    if (!form) return;

    const video = panel.querySelector('[data-face-camera] video');
    const camera = panel.querySelector('[data-face-camera]');
    const intro = panel.querySelector('[data-camera-intro]');
    const active = panel.querySelector('[data-camera-active]');
    const frame = panel.querySelector('[data-camera-frame]');
    const message = panel.querySelector('[data-capture-message]');
    const startButton = panel.querySelector('[data-capture-start]');
    const stopButton = panel.querySelector('[data-capture-stop]');
    const consent = panel.querySelector('[name="consent"]');
    const cameraStartError = panel.querySelector('[data-camera-start-error]');
    const submitButton = panel.querySelector('[data-submit-verification]');
    const consentCopy = panel.querySelector('[data-consent-copy]');
    const formError = panel.querySelector('[data-form-error]');
    const progress = panel.querySelector('[data-capture-progress]');
    const currentStep = panel.querySelector('[data-current-step]');
    const currentInstruction = panel.querySelector('[data-current-instruction]');
    const positions = ['front', 'left', 'right'];
    let replacementPositions = [];
    try { replacementPositions = JSON.parse(panel.dataset.replacementPositions || '[]'); } catch { replacementPositions = []; }
    const requiredFor = (method) => method === panel.dataset.replacementMethod && replacementPositions.length ? replacementPositions : (method === 'cnic' ? ['front', 'back'] : positions);
    const titles = Object.fromEntries(positions.map((position) => [position, panel.querySelector(`[data-step="${position}"]`)?.textContent.replace(/^\d\s*·\s*/, '') || position]));
    if (!video || !camera || !intro || !active || !frame || !message || !startButton || !stopButton || !consent || !submitButton) return;

    let engine;
    let generation = 0;
    let starting = false;
    let capturing = false;
    let requestedPositions = [...positions];

    const isFaceMethod = () => form.querySelector('[name="method"]:checked')?.value === 'face';
    const selectedFile = (position) => form.querySelector(`[data-face-file="${position}"]`)?.files?.[0] || null;
    const fileValid = (input) => {
        if (!input.files?.length) return false;
        const file = input.files[0];
        return ['image/jpeg', 'image/png', 'image/webp'].includes(file.type) && file.size <= 5 * 1024 * 1024;
    };
    const countCaptured = () => positions.filter((position) => selectedFile(position) && fileValid(form.querySelector(`[data-face-file="${position}"]`))).length;
    const updateSubmit = () => {
        const method = form.querySelector('[name="method"]:checked')?.value;
        const cnicValid = requiredFor('cnic').every((position) => fileValid(form.querySelector(`[data-cnic-file][name="cnic_${position}"]`)));
        const faceValid = requiredFor('face').every((position) => fileValid(form.querySelector(`[data-face-file="${position}"]`)));
        submitButton.disabled = !consent.checked || (method === 'cnic' ? !cnicValid : !faceValid) || starting || capturing;
    };
    const updateMethod = () => {
        const method = form.querySelector('[name="method"]:checked')?.value;
        form.querySelectorAll('[data-identity-method]').forEach((section) => {
            section.hidden = section.dataset.identityMethod !== method;
            section.querySelectorAll('[data-cnic-file]').forEach((input) => { input.required = method === 'cnic' && requiredFor('cnic').includes(input.name.replace('cnic_', '')); });
        });
        panel.querySelectorAll('[data-replacement-slot]').forEach((slot) => {
            const [slotMethod, position] = slot.dataset.replacementSlot.split(':');
            const kept = slotMethod === method && !requiredFor(method).includes(position);
            const indicator = slot.querySelector('[data-existing-image]');
            const control = slot.querySelector('[data-replacement-control]');
            const empty = slot.querySelector('[data-photo-empty]');
            const retake = slot.querySelector('[data-retake-photo]');
            const requested = slot.querySelector('[data-requested-image]');
            const marker = slot.querySelector('[data-required-marker]');
            if (indicator) indicator.hidden = !kept;
            if (requested) requested.hidden = slotMethod !== method || method !== panel.dataset.replacementMethod || !replacementPositions.includes(position);
            if (marker) marker.hidden = kept;
            if (control) control.hidden = kept;
            if (empty) empty.hidden = kept;
            if (retake) retake.hidden = kept;
        });
        if (consentCopy?.firstChild) consentCopy.firstChild.textContent = `${method === 'face' ? consentCopy.dataset.faceConsent : consentCopy.dataset.documentConsent} `;
        const privacy = panel.querySelector('[data-method-privacy]');
        if (privacy) privacy.textContent = method === 'face' ? privacy.dataset.facePrivacy : privacy.dataset.documentPrivacy;
        if (!isFaceMethod() && (starting || capturing)) stopCapture();
        updateSubmit();
    };
    const updatePhotoSlot = (position) => {
        const slot = panel.querySelector(`[data-photo-slot="${position}"]`);
        const input = form.querySelector(`[data-face-file="${position}"]`);
        const photo = slot?.querySelector('[data-photo-image]');
        const empty = slot?.querySelector('[data-photo-empty]');
        const retake = slot?.querySelector('[data-retake-photo]');
        const file = input?.files?.[0];
        if (!slot || !input || !photo || !empty || !retake) return;
        if (photo.dataset.objectUrl) {
            URL.revokeObjectURL(photo.dataset.objectUrl);
            delete photo.dataset.objectUrl;
        }
        if (!file || !fileValid(input)) {
            photo.hidden = true;
            photo.removeAttribute('src');
            empty.hidden = false;
            retake.disabled = true;
            return;
        }
        photo.dataset.objectUrl = URL.createObjectURL(file);
        photo.src = photo.dataset.objectUrl;
        photo.hidden = false;
        empty.hidden = true;
        retake.disabled = false;
    };
    const stopCapture = () => {
        generation++;
        starting = false;
        capturing = false;
        active.hidden = true;
        intro.hidden = false;
        frame.hidden = true;
        engine?.stop();
        startButton.disabled = false;
        updateSubmit();
    };

    form.querySelectorAll('[data-upload-file], [data-face-file]').forEach((input) => {
        input.addEventListener('change', () => {
            const file = input.files?.[0];
            const error = input.closest('.identity-upload-field')?.querySelector('[data-file-error]');
            const preview = input.closest('.identity-upload-field')?.querySelector('[data-preview]');
            const image = preview?.querySelector('[data-preview-image]');
            const empty = input.closest('.identity-upload-field')?.querySelector('[data-upload-empty]');
            if (error) error.textContent = '';
            if (file && !['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
                if (error) error.textContent = panel.dataset.uploadInvalidType;
                input.value = '';
            } else if (file && file.size > 5 * 1024 * 1024) {
                if (error) error.textContent = panel.dataset.uploadTooLarge;
                input.value = '';
            }
            const valid = fileValid(input);
            if (input.hasAttribute('data-cnic-file')) {
                if (valid) {
                    const oldUrl = image?.dataset.objectUrl;
                    if (oldUrl) URL.revokeObjectURL(oldUrl);
                    if (image) { image.dataset.objectUrl = URL.createObjectURL(input.files[0]); image.src = image.dataset.objectUrl; }
                    preview?.querySelector('[data-preview-name]') && (preview.querySelector('[data-preview-name]').textContent = input.files[0].name);
                    if (preview) preview.hidden = false;
                    if (empty) empty.hidden = true;
                } else {
                    const oldUrl = image?.dataset.objectUrl;
                    if (oldUrl) URL.revokeObjectURL(oldUrl);
                    if (image) image.removeAttribute('src');
                    if (preview) preview.hidden = true;
                    if (empty) empty.hidden = false;
                }
                const remove = input.closest('.identity-upload-field')?.querySelector('[data-remove-file]');
                if (remove) remove.hidden = !valid;
                const browse = input.closest('.identity-upload-field')?.querySelector('[data-browse-file]');
                if (browse) browse.textContent = valid ? browse.dataset.replaceLabel : browse.dataset.browseLabel;
            } else {
                updatePhotoSlot(input.dataset.faceFile);
                progress && (progress.textContent = panel.dataset.captureProgress?.replace(':count', String(countCaptured())) || `${countCaptured()} of 3 photos captured`);
            }
            updateSubmit();
        });
    });

    form.querySelectorAll('[data-browse-file]').forEach((button) => button.addEventListener('click', () => form.querySelector(`#${CSS.escape(button.dataset.browseFile)}`)?.click()));
    form.querySelectorAll('[data-remove-file]').forEach((button) => button.addEventListener('click', () => {
        const input = button.closest('.identity-upload-field')?.querySelector('input[type="file"]');
        if (!input) return;
        input.value = '';
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }));
    form.querySelectorAll('[data-drop-zone]').forEach((zone) => {
        zone.addEventListener('dragover', (event) => { event.preventDefault(); zone.classList.add('is-dragging'); });
        zone.addEventListener('dragleave', () => zone.classList.remove('is-dragging'));
        zone.addEventListener('drop', (event) => {
            event.preventDefault(); zone.classList.remove('is-dragging');
            const input = zone.querySelector('[data-cnic-file]');
            if (!input || !event.dataTransfer?.files?.length) return;
            const transfer = new DataTransfer(); transfer.items.add(event.dataTransfer.files[0]); input.files = transfer.files;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });
    });
    consent.addEventListener('change', () => {
        if (formError) formError.hidden = true;
        if (cameraStartError) cameraStartError.hidden = true;
        updateSubmit();
    });
    form.querySelectorAll('[name="method"]').forEach((radio) => radio.addEventListener('change', updateMethod));

    engine = new CaptureEngine({
        video,
        wasmPath: panel.dataset.wasm,
        modelPath: panel.dataset.model,
        onGuidance: (state, position) => {
            if (state === 'camera-error') {
                capturing = false;
                starting = false;
                active.hidden = true;
                intro.hidden = false;
                frame.hidden = true;
                startButton.disabled = false;
                if (cameraStartError) {
                    cameraStartError.textContent = panel.dataset.cameraError || panel.dataset.cameraUnavailable;
                    cameraStartError.hidden = false;
                }
                updateSubmit();
            }
            const prompts = {
                'no-face': panel.dataset.guideNoFace,
                'multiple-faces': panel.dataset.guideMultipleFaces,
                lighting: panel.dataset.guideLighting,
                clarity: panel.dataset.guideClarity,
                position: panel.dataset.guidePosition,
                angle: panel.dataset[`guideAngle${position?.[0]?.toUpperCase()}${position?.slice(1)}`],
                ready: panel.dataset.guideHold,
                'camera-error': panel.dataset.cameraError,
            };
            if (currentStep && position) currentStep.textContent = titles[position];
            if (currentInstruction && position) currentInstruction.textContent = panel.dataset[`guideAngle${position[0].toUpperCase()}${position.slice(1)}`];
            panel.querySelectorAll('[data-step]').forEach((step) => step.classList.toggle('is-current', step.dataset.step === position));
            message.textContent = prompts[state] || panel.dataset.cameraReady;
        },
        onCapture: (position, source) => new Promise((resolve, reject) => {
            const captureGeneration = generation;
            const canvas = document.createElement('canvas');
            const scale = Math.min(1, 1600 / Math.max(source.videoWidth, source.videoHeight));
            canvas.width = Math.max(1, Math.round(source.videoWidth * scale));
            canvas.height = Math.max(1, Math.round(source.videoHeight * scale));
            const context = canvas.getContext('2d');
            if (!context) { reject(new Error('capture-canvas-unavailable')); return; }
            context.drawImage(source, 0, 0, canvas.width, canvas.height);
            canvas.toBlob((blob) => {
                if (captureGeneration !== generation) { resolve(); return; }
                if (!blob) { reject(new Error('capture-encoding-failed')); return; }
                if (blob.size > 5 * 1024 * 1024) {
                    if (formError) { formError.textContent = panel.dataset.uploadTooLarge; formError.hidden = false; }
                    reject(new Error('capture-image-too-large'));
                    return;
                }
                const input = form.querySelector(`[data-face-file="${position}"]`);
                if (!input) { reject(new Error('capture-input-unavailable')); return; }
                const transfer = new DataTransfer();
                transfer.items.add(new File([blob], `face-${position}.jpg`, { type: 'image/jpeg' }));
                input.files = transfer.files;
                input.dispatchEvent(new Event('change', { bubbles: true }));
                progress && (progress.textContent = panel.dataset.captureProgress?.replace(':count', String(countCaptured())) || `${countCaptured()} of 3 photos captured`);
                resolve();
            }, 'image/jpeg', .82);
        }),
        onComplete: () => {
            capturing = false;
            active.hidden = true;
            intro.hidden = false;
            startButton.disabled = false;
            message.textContent = panel.dataset.captureComplete;
            updateSubmit();
        },
    });

    startButton.addEventListener('click', async () => {
        requestedPositions = requiredFor('face').filter((position) => !selectedFile(position));
        if (!requestedPositions.length) requestedPositions = [...requiredFor('face')];
        await beginCapture(requestedPositions);
    });
    async function beginCapture(targets) {
        const thisGeneration = ++generation;
        requestedPositions = targets;
        starting = true;
        if (cameraStartError) cameraStartError.hidden = true;
        updateSubmit();
        startButton.disabled = true;
        intro.hidden = true;
        active.hidden = false;
        frame.hidden = false;
        message.textContent = panel.dataset.cameraStarting;
        try {
            await engine.start(true, targets);
            if (thisGeneration !== generation) return;
            starting = false;
            capturing = true;
            updateSubmit();
        } catch (error) {
            if (thisGeneration !== generation) return;
            starting = false;
            capturing = false;
            active.hidden = true;
            intro.hidden = false;
            frame.hidden = true;
            startButton.disabled = false;
            if (cameraStartError) {
                cameraStartError.textContent = error.name === 'NotAllowedError' ? panel.dataset.cameraDenied : panel.dataset.cameraUnavailable;
                cameraStartError.hidden = false;
            }
            updateSubmit();
        }
    }
    stopButton.addEventListener('click', () => { stopCapture(); message.textContent = panel.dataset.cameraStopped; });
    form.querySelectorAll('[data-retake-photo]').forEach((button) => button.addEventListener('click', async () => {
        await beginCapture([button.dataset.retakePhoto]);
    }));
    panel.querySelector('[data-retake-all]')?.addEventListener('click', async () => {
        requiredFor('face').forEach((position) => {
            const input = form.querySelector(`[data-face-file="${position}"]`);
            if (input) { input.value = ''; updatePhotoSlot(position); }
        });
        updateSubmit();
        await beginCapture([...requiredFor('face')]);
    });
    form.addEventListener('submit', (event) => {
        updateSubmit();
        if (submitButton.disabled) {
            event.preventDefault();
            if (formError) { formError.textContent = panel.dataset.fileError || 'Please choose valid images and provide consent.'; formError.hidden = false; }
            return;
        }
        stopCapture();
        submitButton.disabled = true;
        submitButton.textContent = panel.dataset.submitting || 'Submitting…';
    });
    form.querySelectorAll('[data-face-file]').forEach((input) => updatePhotoSlot(input.dataset.faceFile));
    updateMethod();
    window.addEventListener('pagehide', stopCapture, { once: true });
    updateSubmit();
});
