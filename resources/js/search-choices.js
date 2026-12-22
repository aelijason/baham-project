import { enhanceProfileChoices } from './profile-choices';

const form = document.querySelector('[data-search-filter-form]');
if (!form) throw new Error('Search filter form is unavailable.');

enhanceProfileChoices(form);

const pairs = {
    country: 'country_values[]',
    sect: 'sect_values[]',
    education: 'education_values[]',
    profession: 'profession_values[]',
};

const advanced = form.querySelector('[data-search-advanced]');
const countBadges = form.querySelectorAll('[data-advanced-count]');
const advancedOpenField = form.querySelector('[data-advanced-open-field]');
advanced?.addEventListener('toggle', () => { if (advancedOpenField) advancedOpenField.value = advanced.open ? '1' : ''; });
const updateAdvancedCount = () => {
    let count = 0;
    advanced?.querySelectorAll('[data-profile-choice]').forEach(select => {
        const selected = select.selectedOptions.length;
        if (selected && (!Object.hasOwn(pairs, select.dataset.syncBasic) || selected > 1)) count++;
    });
    ['city', 'profile_id', 'residence_country', 'review_status', 'children_status', 'accept_children', 'accept_overseas'].forEach(name => {
        if (form.elements.namedItem(name)?.value) count++;
    });
    if (['height_min', 'height_max'].some(name => form.elements.namedItem(name)?.value)) count++;
    countBadges.forEach(badge => {
        badge.textContent = String(count);
        badge.hidden = count === 0;
    });
};

Object.entries(pairs).forEach(([basicName, advancedName]) => {
    const basic = form.elements.namedItem(basicName);
    const choices = form.querySelector(`[name="${advancedName}"]`);
    if (!basic || !choices) return;
    const defaultLabel = basic.dataset.defaultLabel || basic.options[0]?.textContent || '';
    basic.addEventListener('change', () => {
        [...choices.options].forEach(option => { option.selected = option.value === basic.value && Boolean(basic.value); });
        basic.options[0].textContent = defaultLabel;
        choices.dispatchEvent(new Event('change', { bubbles: true }));
    });
    const syncBasic = () => {
        const selected = [...choices.selectedOptions];
        basic.value = selected.length === 1 ? selected[0].value : '';
        basic.options[0].textContent = selected.length > 1 ? (choices.dataset.multipleLabel || defaultLabel) : defaultLabel;
        updateAdvancedCount();
    };
    choices.addEventListener('change', syncBasic);
    syncBasic();
});

const agePicker = form.querySelector('[data-age-range]');
const ageRange = form.querySelector('[data-dual-range][data-range-name="age"]');
const heightRange = form.querySelector('[data-dual-range][data-range-name="height"]');
const syncRange = (range, namedMin, namedMax, units = false) => {
    if (!range) return;
    const low = range.querySelector('[data-range-min]');
    const high = range.querySelector('[data-range-max]');
    const lowNumber = range.querySelector('[data-range-number-min]');
    const highNumber = range.querySelector('[data-range-number-max]');
    const output = range.querySelector('[data-range-output]');
    const primaryLow = namedMin ? form.elements.namedItem(namedMin) : null;
    const primaryHigh = namedMax ? form.elements.namedItem(namedMax) : null;
    const showValue = value => units ? `${Math.floor(value / 12)} ft ${value % 12} in` : `${value}`;
    const update = source => {
        let min = Number(low.value), max = Number(high.value);
        if (min > max) {
            if (source === 'min' || source === 'min-number') {
                max = min;
                highNumber.value = String(max);
            } else {
                min = max;
                lowNumber.value = String(min);
            }
        }
        low.value = String(min); high.value = String(max);
        const span = Number(high.max) - Number(low.min);
        range.style.setProperty('--range-start', `${((min - Number(low.min)) / span) * 100}%`);
        range.style.setProperty('--range-end', `${((max - Number(low.min)) / span) * 100}%`);
        if (source === 'min') lowNumber.value = min === Number(low.min) ? '' : String(min);
        else if (source === 'min-number') lowNumber.value = lowNumber.value === '' ? '' : String(min);
        if (source === 'max') highNumber.value = String(max);
        else if (source === 'max-number') highNumber.value = highNumber.value === '' ? '' : String(max);
        if (primaryLow) primaryLow.value = lowNumber.value;
        if (primaryHigh) primaryHigh.value = highNumber.value;
        if (range === ageRange && source !== 'sync') agePicker?.dispatchEvent(new Event('search-age-sync'));
        output.textContent = `${showValue(min)} – ${showValue(max)}${units ? '' : ` ${range.dataset.suffix}`}`;
        range.dispatchEvent(new CustomEvent('search-filter-change', { bubbles: true }));
    };
    const initial = () => {
        const min = Number(lowNumber.value || low.min), max = Number(highNumber.value || high.max);
        low.value = String(min); high.value = String(max);
        const span = Number(high.max) - Number(low.min);
        range.style.setProperty('--range-start', `${((min - Number(low.min)) / span) * 100}%`);
        range.style.setProperty('--range-end', `${((max - Number(low.min)) / span) * 100}%`);
        output.textContent = `${showValue(min)} – ${showValue(max)}${units ? '' : ` ${range.dataset.suffix}`}`;
    };
    low.addEventListener('input', () => update('min'));
    high.addEventListener('input', () => update('max'));
    lowNumber.addEventListener('input', () => { low.value = lowNumber.value || low.min; update('min-number'); });
    highNumber.addEventListener('input', () => { high.value = highNumber.value || high.max; update('max-number'); });
    initial();
    return update;
};

const updateAdvancedAge = syncRange(ageRange, 'age_min', 'age_max');
syncRange(heightRange, 'height_min', 'height_max', true);
if (agePicker && ageRange) {
    const syncAdvancedAge = () => {
        const min = agePicker.querySelector('[data-age-number="min"]').value;
        const max = agePicker.querySelector('[data-age-number="max"]').value;
        ageRange.querySelector('[data-range-number-min]').value = min;
        ageRange.querySelector('[data-range-number-max]').value = max;
        ageRange.querySelector('[data-range-min]').value = min || '18';
        ageRange.querySelector('[data-range-max]').value = max || '80';
        updateAdvancedAge('sync');
        updateAdvancedCount();
    };
    agePicker.addEventListener('input', syncAdvancedAge);
    ageRange.addEventListener('search-filter-change', updateAdvancedCount);
}

form.addEventListener('change', updateAdvancedCount);
form.addEventListener('input', updateAdvancedCount);
form.addEventListener('reset', () => window.setTimeout(() => {
    form.querySelectorAll('[data-profile-choice]').forEach(select => {
        [...select.options].forEach(option => { option.selected = false; });
        select.dispatchEvent(new Event('change', { bubbles: true }));
    });
    updateAdvancedCount();
}, 0));

form.querySelector('[data-close-search-advanced]')?.addEventListener('click', () => {
    advanced.open = false;
    advanced.querySelector('summary')?.focus();
});

const mobileGroups = window.matchMedia('(max-width: 700px)');
const syncGroupAccordions = () => {
    form.querySelectorAll('.profile-search-advanced-group').forEach((group, index) => {
        const heading = group.querySelector(':scope > h3');
        const fields = group.querySelector(':scope > .profile-search-fields');
        if (mobileGroups.matches && heading && fields) {
            const toggle = document.createElement('button');
            toggle.type = 'button';
            toggle.className = 'profile-search-advanced-group-toggle';
            toggle.setAttribute('aria-expanded', String(index === 0));
            toggle.append(...heading.childNodes);
            const content = document.createElement('div');
            content.className = 'profile-search-advanced-group-content';
            content.hidden = index !== 0;
            content.append(fields);
            toggle.addEventListener('click', () => {
                const expanded = toggle.getAttribute('aria-expanded') !== 'true';
                toggle.setAttribute('aria-expanded', String(expanded));
                content.hidden = !expanded;
            });
            heading.replaceWith(toggle);
            group.append(content);
        } else {
            const toggle = group.querySelector(':scope > .profile-search-advanced-group-toggle');
            const content = group.querySelector(':scope > .profile-search-advanced-group-content');
            if (!toggle || !content) return;
            const restoredHeading = document.createElement('h3');
            restoredHeading.append(...toggle.childNodes);
            const restoredFields = content.querySelector('.profile-search-fields');
            toggle.replaceWith(restoredHeading);
            if (restoredFields) content.replaceWith(restoredFields);
        }
    });
};
mobileGroups.addEventListener('change', syncGroupAccordions);
syncGroupAccordions();

form.querySelector('.profile-search-advanced-heading a[href="#profile-search-save-form"]')?.addEventListener('click', event => {
    event.preventDefault();
    const saveDetails = document.querySelector('#profile-search-save-form');
    const trigger = saveDetails?.querySelector(':scope > summary');
    if (trigger && !saveDetails.open) trigger.click();
});

document.querySelector('#profile-search-save-form form')?.addEventListener('submit', event => {
    const saveForm = event.currentTarget;
    saveForm.querySelectorAll('input[name^="filters["]:not([name="filters[_present]"])').forEach(input => input.remove());
    const allowed = new Set([
        'profile_id', 'gender', 'age_min', 'age_max', 'height_min', 'height_max', 'country', 'residence_country', 'city',
        'marital_status', 'education', 'profession', 'employment_status', 'religion', 'sect', 'ethnicity_values[]',
        'review_status', 'children_status', 'accept_children', 'accept_overseas', 'country_values[]', 'marital_status_values[]',
        'education_values[]', 'profession_values[]', 'employment_status_values[]', 'religion_values[]', 'sect_values[]',
        'sort', 'view', 'per_page',
    ]);
    new FormData(form).forEach((value, name) => {
        if (!allowed.has(name) || typeof value !== 'string' || value === '') return;
        const isMultiple = name.endsWith('[]');
        const key = isMultiple ? name.slice(0, -2) : name;
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = `filters[${key}]${isMultiple ? '[]' : ''}`;
        input.value = value;
        saveForm.append(input);
    });
});

const preview = form.querySelector('[data-search-match-count]');
let previewTimer, previewController, previewVersion = 0, lastPreviewQuery = '', lastPreviewCount, retryPreviewAfter = 0;
const previewCount = () => {
    if (!preview) return;
    window.clearTimeout(previewTimer);
    previewController?.abort();
    preview.closest('.profile-search-advanced-footer')?.removeAttribute('aria-busy');
    const version = ++previewVersion;
    previewTimer = window.setTimeout(async () => {
        if (!form.checkValidity() || Date.now() < retryPreviewAfter) return;
        previewController = new AbortController();
        preview.closest('.profile-search-advanced-footer')?.setAttribute('aria-busy', 'true');
        const url = new URL(form.action, window.location.origin);
        new FormData(form).forEach((value, key) => { if (key !== 'page' && key !== 'apply_filters') url.searchParams.append(key, value); });
        url.searchParams.set('preview_count', '1');
        if (url.search === lastPreviewQuery) {
            preview.value = String(lastPreviewCount);
            preview.closest('.profile-search-advanced-footer')?.removeAttribute('aria-busy');
            return;
        }
        try {
            const response = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, signal: previewController.signal, credentials: 'same-origin' });
            if (response.status === 429) retryPreviewAfter = Date.now() + (Number(response.headers.get('Retry-After')) || 60) * 1000;
            if (!response.ok) throw new Error('preview_unavailable');
            const result = await response.json();
            if (version === previewVersion && Number.isInteger(result.count)) {
                lastPreviewQuery = url.search;
                lastPreviewCount = result.count;
                preview.value = String(result.count);
            }
        } catch (error) {
            if (error.name !== 'AbortError' && version === previewVersion) preview.value = preview.dataset.errorLabel || '—';
        } finally {
            if (version === previewVersion) preview.closest('.profile-search-advanced-footer')?.removeAttribute('aria-busy');
        }
    }, 1500);
};
form.addEventListener('input', previewCount);
form.addEventListener('change', previewCount);
form.addEventListener('reset', () => window.setTimeout(previewCount, 0));
updateAdvancedCount();
