import { enhanceProfileChoices } from './profile-choices';

const editor = document.querySelector('[data-profile-choices]');
if (editor) {
    editor.querySelectorAll('select[multiple]').forEach(select => {
        let previous = new Set([...select.selectedOptions].map(option => option.value));
        select.addEventListener('change', () => {
            const values = [...select.selectedOptions].map(option => option.value);
            const addedAny = values.includes('any') && !previous.has('any');
            if (values.includes('any') && values.length > 1) {
                [...select.options].forEach(option => {
                    if (addedAny) option.selected = option.value === 'any';
                    else if (option.value === 'any') option.selected = false;
                });
            }
            previous = new Set([...select.selectedOptions].map(option => option.value));
        });
    });
    enhanceProfileChoices(editor);

    const form = editor.querySelector('[data-profile-section-form="partner"]');
    if (form) {
        const snapshot = () => JSON.stringify([...new FormData(form).entries()].filter(([key]) => !key.startsWith('_') && key !== 'intent'));
        const original = snapshot();
        let submitting = false;
        const saved = editor.querySelector('[data-preferences-saved]');
        const religions = form.querySelector('[name="religions[]"]');
        const sects = form.querySelector('[name="sects[]"]');
        const sectField = sects.closest('[data-profile-field]');
        const notice = form.querySelector('[data-sect-cleared]');
        const updateSect = (clear) => {
            const applicable = [...religions.selectedOptions].some(option => option.value === 'Islam');
            if (!applicable && clear && sects.selectedOptions.length) {
                [...sects.options].forEach(option => { option.selected = false; });
                sects.dispatchEvent(new Event('change', { bubbles: true }));
                notice.hidden = false;
            }
            sectField.hidden = !applicable && !sects.selectedOptions.length;
        };
        religions.addEventListener('change', () => updateSect(true));
        updateSect(false);
        const onEdit = () => {
            const changed = snapshot() !== original;
            if (saved) saved.hidden = changed;
        };
        form.addEventListener('input', onEdit);
        form.addEventListener('change', onEdit);
        const text = form.querySelector('[name="expectations"]');
        const counter = form.querySelector(`[data-length-for="${text.id}"]`);
        const updateCounter = () => { if (counter) counter.textContent = `${Array.from(text.value).length} / 1000`; };
        text.addEventListener('input', updateCounter);
        const resetButton = form.querySelector('[data-preferences-reset]');
        const resetDialog = editor.querySelector('[data-preference-reset-dialog]');
        const resetPreferences = () => {
            form.querySelectorAll('select').forEach(select => { [...select.options].forEach(option => { option.selected = false; }); if (!select.multiple) select.value = ''; select.dispatchEvent(new Event('change', { bubbles: true })); });
            form.querySelectorAll('input[type="radio"]').forEach(input => { input.checked = input.value === 'any'; });
            text.value = ''; text.dispatchEvent(new Event('input', { bubbles: true }));
            updateCounter(); updateSect(true);
            notice.hidden = true;
            if (saved) saved.hidden = snapshot() !== original;
            window.dispatchEvent(new CustomEvent('baham:toast', { detail: { type: 'success', title: editor.dataset.resetToastTitle, message: editor.dataset.resetToastMessage } }));
        };
        resetButton.addEventListener('click', () => {
            if (typeof resetDialog.showModal === 'function') resetDialog.showModal();
            else if (window.confirm(resetButton.dataset.confirm)) resetPreferences();
        });
        resetDialog.querySelector('[data-preference-reset-cancel]').addEventListener('click', () => resetDialog.close());
        resetDialog.querySelector('[data-preference-reset-confirm]').addEventListener('click', () => { resetPreferences(); resetDialog.close(); });
        resetDialog.addEventListener('close', () => resetButton.focus());
        form.addEventListener('submit', () => { submitting = true; form.querySelector('[type="submit"]').disabled = true; });
        window.addEventListener('beforeunload', event => { if (!submitting && snapshot() !== original) { event.preventDefault(); event.returnValue = ''; } });
    }
}
