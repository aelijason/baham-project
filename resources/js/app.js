import './bootstrap';
document.querySelectorAll('[data-alert-dismiss]').forEach(button => button.addEventListener('click', () => button.closest('[data-dismissible-alert]')?.remove()));
const initializeToast = toast => {
    let timer, startedAt, remaining = ({ success: 5000, info: 5000, warning: 7000, error: 0 })[toast.dataset.toastType] || 5000;
    const progress = toast.querySelector('.baham-toast-progress');
    const close = () => { toast.dataset.leaving = ''; window.setTimeout(() => toast.remove(), 250); };
    const persistent = toast.hasAttribute('data-toast-persistent') || toast.dataset.toastType === 'error';
    const start = () => { if (persistent || timer || remaining <= 0) return; startedAt = performance.now(); toast.style.setProperty('--toast-duration', `${remaining}ms`); timer = window.setTimeout(close, remaining); };
    const stop = () => { if (!timer) return; window.clearTimeout(timer); timer = null; remaining = Math.max(0, remaining - (performance.now() - startedAt)); toast.style.animationPlayState = 'paused'; if (progress) progress.style.animationPlayState = 'paused'; };
    toast.addEventListener('mouseenter', stop); toast.addEventListener('mouseleave', () => { toast.style.animationPlayState = ''; if (progress) progress.style.animationPlayState = ''; start(); });
    toast.addEventListener('focusin', stop); toast.addEventListener('focusout', event => { if (!toast.contains(event.relatedTarget)) { toast.style.animationPlayState = ''; if (progress) progress.style.animationPlayState = ''; start(); } });
    toast.querySelector('[data-toast-dismiss]')?.addEventListener('click', close); start();
};
document.querySelectorAll('[data-toast]').forEach(initializeToast);
window.addEventListener('baham:toast', event => {
    const { type = 'success', title = '', message = '' } = event.detail || {};
    const region = document.querySelector('[data-toast-region]');
    if (!region || !['success', 'error', 'warning', 'info'].includes(type) || typeof message !== 'string' || !message.trim()) return;
    const toast = document.createElement('div');
    toast.className = `baham-toast baham-toast-${type}`;
    toast.dataset.toast = '';
    toast.dataset.toastType = type;
    toast.setAttribute('role', type === 'error' ? 'alert' : 'status');
    const icon = document.createElement('span');
    icon.className = 'baham-alert-icon';
    icon.setAttribute('aria-hidden', 'true');
    icon.textContent = ({ success: '✓', error: '×', warning: '!', info: 'i' })[type];
    const copy = document.createElement('div');
    copy.className = 'baham-alert-copy';
    const heading = document.createElement('p');
    heading.className = 'baham-alert-title';
    heading.textContent = title || region.dataset[`toastTitle${type[0].toUpperCase()}${type.slice(1)}`] || '';
    const description = document.createElement('div');
    description.className = 'baham-alert-description';
    description.textContent = message;
    copy.append(heading, description);
    const dismiss = document.createElement('button');
    dismiss.className = 'baham-alert-dismiss baham-interactive';
    dismiss.type = 'button';
    dismiss.dataset.toastDismiss = '';
    dismiss.setAttribute('aria-label', region.dataset.toastDismissLabel || 'Dismiss notification');
    dismiss.textContent = '×';
    toast.append(icon, copy, dismiss);
    if (type !== 'error') {
        const progress = document.createElement('span');
        progress.className = 'baham-toast-progress';
        progress.setAttribute('aria-hidden', 'true');
        toast.append(progress);
    }
    region.append(toast);
    initializeToast(toast);
});
document.querySelectorAll('form').forEach(form => form.addEventListener('submit', event => {
    if (!event.isTrusted || !form.checkValidity()) return;
    const button = event.submitter;
    if (!button?.matches('[data-loading-label]') || button.disabled) return;
    const label = document.documentElement.dir === 'rtl' ? button.dataset.loadingLabelUr : button.dataset.loadingLabel;
    if (label) { button.dataset.originalLabel = button.innerHTML; button.textContent = label; }
    button.classList.add('is-loading'); button.setAttribute('aria-busy', 'true'); button.disabled = true;
}));
const invalidField = document.querySelector('[aria-invalid="true"]');
if (invalidField && document.querySelector('.baham-alert-error,[role="alert"]')) invalidField.focus({ preventScroll: true });
const searchDrawer = document.querySelector('[data-search-drawer]');
const searchDrawerTrigger = document.querySelector('[data-search-drawer-open]');
const searchFormHome = document.querySelector('[data-search-form-home]');
const searchFilterForm = document.querySelector('[data-search-filter-form]');
if (searchFilterForm) import('./search-choices');
const searchLoading = document.querySelector('[data-search-loading]');
const showSearchLoading = () => {
    if (!searchLoading) return;
    searchLoading.hidden = false;
    if (searchDrawer?.open) searchDrawer.querySelector('[data-search-drawer-loading]').hidden = false;
    document.querySelector('.profile-search-results')?.setAttribute('aria-busy', 'true');
};
if (searchFilterForm) {
    document.querySelectorAll('[form="profile-search-filter-form"][name="sort"], [form="profile-search-filter-form"][name="view"], [form="profile-search-filter-form"][name="per_page"]').forEach(control => {
        control.addEventListener('change', () => searchFilterForm.requestSubmit());
    });
}
const searchAdvanced = document.querySelector('[data-search-advanced]');
const basicSearchTab = document.querySelector('[data-basic-search-tab]');
const advancedSearchTab = document.querySelector('[data-open-search-advanced]');
const updateSearchTabState = () => {
    if (!searchAdvanced || !basicSearchTab || !advancedSearchTab) return;
    basicSearchTab.classList.toggle('is-active', !searchAdvanced.open);
    advancedSearchTab.classList.toggle('is-active', searchAdvanced.open);
    if (searchAdvanced.open) basicSearchTab.removeAttribute('aria-current');
    else basicSearchTab.setAttribute('aria-current', 'true');
    advancedSearchTab.setAttribute('aria-expanded', String(searchAdvanced.open));
};
searchAdvanced?.classList.add('is-enhanced');
searchAdvanced?.addEventListener('toggle', updateSearchTabState);
basicSearchTab?.addEventListener('click', event => {
    if (!searchAdvanced) return;
    event.preventDefault();
    searchAdvanced.open = false;
    updateSearchTabState();
});
updateSearchTabState();
document.querySelector('[data-open-search-advanced]')?.addEventListener('click', event => {
    const advanced = document.querySelector('#profile-search-advanced');
    if (!advanced) return;
    event.preventDefault();
    advanced.open = !advanced.open;
    updateSearchTabState();
});
document.querySelectorAll('[data-age-range]').forEach(picker => {
    const minInput = picker.querySelector('[data-age-number="min"]');
    const maxInput = picker.querySelector('[data-age-number="max"]');
    const minSlider = picker.querySelector('[data-age-slider="min"]');
    const maxSlider = picker.querySelector('[data-age-slider="max"]');
    const summary = picker.querySelector('[data-age-summary]');
    const reset = picker.querySelector('[data-age-reset]');
    const apply = picker.querySelector('[data-age-apply]');
    const update = (source, clamp = true) => {
        let min = minInput.value === '' ? 18 : Number(minInput.value);
        let max = maxInput.value === '' ? 80 : Number(maxInput.value);
        if (clamp && min > max) {
            if (source === 'min') max = min;
            else min = max;
        }
        minInput.value = minInput.value === '' && source !== 'min' ? '' : String(min);
        maxInput.value = maxInput.value === '' && source !== 'max' ? '' : String(max);
        minSlider.value = String(min);
        maxSlider.value = String(max);
        summary.textContent = minInput.value === '' && maxInput.value === ''
            ? summary.dataset.anyAge
            : `${minInput.value || '18'} – ${maxInput.value || '80'} ${summary.dataset.years}`;
    };
    picker.addEventListener('search-age-sync', () => update(null, false));
    summary.dataset.anyAge = picker.dataset.anyAge;
    summary.dataset.years = picker.dataset.years;
    [minInput, maxInput].forEach(input => input.addEventListener('input', () => update(input.dataset.ageNumber)));
    minSlider.addEventListener('input', () => { minInput.value = minSlider.value; update('min'); });
    maxSlider.addEventListener('input', () => { maxInput.value = maxSlider.value; update('max'); });
    reset.addEventListener('click', () => {
        minInput.value = '';
        maxInput.value = '';
        update(null, false);
        minSlider.value = '18';
        maxSlider.value = '80';
    });
    apply.addEventListener('click', () => { picker.open = false; summary.focus(); });
});
if (searchFilterForm && searchLoading) {
    searchFilterForm.addEventListener('submit', () => {
        showSearchLoading();
        const submit = searchFilterForm.querySelector('[type="submit"]');
        if (submit) submit.disabled = true;
    });
    document.querySelector('[data-search-pagination]')?.addEventListener('click', event => {
        if (event.target.closest('a') && event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) showSearchLoading();
    });
    window.addEventListener('pageshow', () => {
        searchLoading.hidden = true;
        if (searchDrawer) searchDrawer.querySelector('[data-search-drawer-loading]').hidden = true;
        document.querySelector('.profile-search-results')?.removeAttribute('aria-busy');
        const submit = searchFilterForm.querySelector('[type="submit"]');
        if (submit) submit.disabled = false;
    });
}
if (searchDrawer && searchDrawerTrigger && searchFormHome && searchFilterForm && typeof searchDrawer.showModal === 'function') {
    searchFormHome.dataset.drawerReady = 'true';
    const mobileFilters = window.matchMedia('(max-width: 600px)');
    const closeButton = searchDrawer.querySelector('[data-search-drawer-close]');
    const syncSearchDrawer = () => {
        searchDrawerTrigger.hidden = !mobileFilters.matches;
        if (!mobileFilters.matches && searchDrawer.open) searchDrawer.close();
    };
    searchDrawerTrigger.addEventListener('click', () => {
        searchDrawer.querySelector('[data-search-drawer-content]').append(searchFilterForm);
        searchDrawer.showModal();
        closeButton.focus();
    });
    closeButton.addEventListener('click', () => searchDrawer.close());
    searchDrawer.addEventListener('close', () => {
        searchFormHome.append(searchFilterForm);
        if (mobileFilters.matches) searchDrawerTrigger.focus();
    });
    mobileFilters.addEventListener('change', syncSearchDrawer);
    syncSearchDrawer();
}

const photoReviewPage = document.querySelector('[data-photo-review-page]');
if (photoReviewPage) {
    const decisionForm = photoReviewPage.querySelector('[data-photo-review-decision-form]');
    const rejectionFields = decisionForm?.querySelector('[data-rejection-fields]');
    const decisionInputs = decisionForm?.querySelectorAll('[data-review-decision]');
    const memberReason = decisionForm?.querySelector('[data-member-reason]');
    const reasonPreset = decisionForm?.querySelector('[data-rejection-preset]');
    const syncReason = () => {
        if (!rejectionFields || !memberReason) return;
        const rejected = decisionForm.querySelector('[data-review-decision]:checked')?.value === 'rejected';
        rejectionFields.hidden = !rejected;
        memberReason.required = rejected;
        if (!rejected) { memberReason.value = ''; if (reasonPreset) reasonPreset.value = ''; }
    };
    decisionInputs?.forEach(input => input.addEventListener('change', syncReason));
    syncReason();
    reasonPreset?.addEventListener('change', () => {
        if (!memberReason) return;
        const selected = reasonPreset.selectedOptions[0];
        memberReason.value = reasonPreset.value && reasonPreset.value !== 'other' ? selected.textContent.trim() : '';
        if (reasonPreset.value === 'other') memberReason.focus();
    });

    const confirmDialog = document.querySelector('[data-photo-review-confirm]');
    const confirmAction = confirmDialog?.querySelector('[data-photo-review-confirm-action]');
    const cancelAction = confirmDialog?.querySelector('[data-photo-review-cancel]');
    let pendingForm, pendingSubmitter;
    photoReviewPage.querySelectorAll('[data-photo-review-action-form]').forEach(form => form.addEventListener('submit', event => {
        if (form.dataset.confirmed === 'true') { delete form.dataset.confirmed; return; }
        if (!confirmDialog || typeof confirmDialog.showModal !== 'function') {
            if (!window.confirm(confirmDialog?.querySelector('#admin-photo-confirm-description')?.textContent || 'Save this photo decision?')) event.preventDefault();
            return;
        }
        event.preventDefault();
        pendingForm = form;
        pendingSubmitter = event.submitter;
        confirmDialog.showModal();
    }));
    cancelAction?.addEventListener('click', () => confirmDialog.close());
    confirmAction?.addEventListener('click', () => {
        if (!pendingForm) return;
        const form = pendingForm, submitter = pendingSubmitter;
        pendingForm = pendingSubmitter = null;
        confirmDialog.close();
        form.dataset.confirmed = 'true';
        form.requestSubmit(submitter || undefined);
    });

    const zoomDialog = document.querySelector('[data-photo-review-zoom]');
    const zoomImage = zoomDialog?.querySelector('[data-photo-review-zoom-image]');
    photoReviewPage.querySelector('[data-photo-review-enlarge]')?.addEventListener('click', event => {
        const button = event.currentTarget;
        if (!zoomDialog || !zoomImage) return;
        zoomImage.src = button.dataset.imageUrl;
        zoomImage.alt = button.dataset.imageAlt || '';
        if (typeof zoomDialog.showModal === 'function') zoomDialog.showModal();
        else zoomDialog.setAttribute('open', '');
    });
    const closeZoom = () => {
        if (zoomDialog?.open && typeof zoomDialog.close === 'function') zoomDialog.close();
        else zoomDialog?.removeAttribute('open');
        if (zoomImage) zoomImage.removeAttribute('src');
    };
    zoomDialog?.querySelector('[data-photo-review-zoom-close]')?.addEventListener('click', closeZoom);
    zoomDialog?.addEventListener('click', event => { if (event.target === zoomDialog) closeZoom(); });
    zoomDialog?.addEventListener('close', () => { if (zoomImage) zoomImage.removeAttribute('src'); });
}
const reportDialog = document.querySelector('[data-report-dialog]');
const reportTrigger = document.querySelector('[data-report-open]');
const reportFallback = document.querySelector('[data-report-fallback]');
const reportForm = document.querySelector('[data-report-form]');
if (reportDialog && reportTrigger && reportFallback && reportForm && typeof reportDialog.showModal === 'function' && !reportFallback.open) {
    reportFallback.hidden = true;
    reportTrigger.hidden = false;
    reportTrigger.addEventListener('click', () => {
        reportDialog.querySelector('[data-report-content]').append(reportForm);
        reportDialog.showModal();
        reportForm.querySelector('select').focus();
    });
    reportDialog.querySelector('[data-report-close]').addEventListener('click', () => reportDialog.close());
    reportDialog.addEventListener('close', () => {
        reportFallback.append(reportForm);
        reportTrigger.focus();
    });
    reportForm.addEventListener('submit', () => {
        reportForm.querySelector('[type="submit"]').disabled = true;
    });
}
for (const form of document.querySelectorAll('.profile-search-page form[method="post"]')) {
    form.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        if (form.dataset.pending === 'true') {
            event.preventDefault();
            return;
        }
        form.dataset.pending = 'true';
        form.setAttribute('aria-busy', 'true');
        const status = document.createElement('p');
        status.setAttribute('role', 'status');
        status.dataset.pendingStatus = 'true';
        status.textContent = form.closest('[data-pending-message]')?.dataset.pendingMessage || '';
        form.append(status);
    });
    window.addEventListener('pageshow', () => {
        delete form.dataset.pending;
        form.removeAttribute('aria-busy');
        form.querySelector('[data-pending-status]')?.remove();
        if (form.matches('[data-report-form]')) {
            const submit = form.querySelector('[type="submit"]');
            if (submit) submit.disabled = false;
        }
    });
}
for (const [index, details] of [...document.querySelectorAll('[data-enhance-dialog]')].entries()) {
    const summary = details.querySelector(':scope > summary');
    const container = details.closest('[data-dialog-close-label]');
    const dialog = document.createElement('dialog');
    if (!summary || !container || typeof dialog.showModal !== 'function') continue;
    dialog.className = 'profile-search-report-dialog';
    if (details.id === 'profile-search-save-form') dialog.classList.add('profile-search-save-dialog');
    const title = document.createElement('h2');
    title.id = `search-action-title-${index}`;
    title.textContent = summary.textContent.trim();
    dialog.setAttribute('aria-labelledby', title.id);
    dialog.id = `search-action-dialog-${index}`;
    summary.setAttribute('aria-haspopup', 'dialog');
    summary.setAttribute('aria-controls', dialog.id);
    const body = document.createElement('div');
    const cancel = document.createElement('button');
    cancel.type = 'button';
    cancel.className = 'baham-button baham-interactive baham-button--secondary baham-button--sm';
    cancel.textContent = container.dataset.dialogCloseLabel;
    dialog.append(title, body, cancel);
    container.append(dialog);
    const content = [...details.children].filter(child => child !== summary);
    summary.addEventListener('click', event => {
        event.preventDefault();
        body.append(...content);
        dialog.showModal();
        (body.querySelector('input:not([type="hidden"]), select, textarea, button') || cancel).focus();
    });
    cancel.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        details.append(...content);
        details.open = false;
        summary.focus();
    });
}
const openSettingsAnchor = () => {
    const anchor = decodeURIComponent(window.location.hash.slice(1));
    const legacySections = { 'privacy-settings': 'privacy', 'notification-settings': 'notifications', 'account-security': 'security', 'password': 'security', 'delete-account': 'management' };
    if (document.querySelector('[data-settings-section]') && !new URLSearchParams(window.location.search).has('section') && legacySections[anchor]) {
        const url = new URL(window.location.href);
        url.searchParams.set('section', legacySections[anchor]);
        if (anchor === 'password') url.searchParams.set('action', 'password');
        window.location.replace(url.href);
        return;
    }
    const target = anchor ? document.getElementById(anchor) : document.querySelector('.settings-section [aria-invalid="true"]');
    const section = target?.closest('.settings-section');
    if (section) section.open = true;
};
if (document.querySelector('.settings-section, [data-settings-section]')) {
    openSettingsAnchor();
    window.addEventListener('hashchange', openSettingsAnchor);
}
for (const trigger of document.querySelectorAll('[data-settings-dialog-trigger]')) {
    const dialog = document.getElementById(trigger.dataset.settingsDialogTrigger);
    if (!dialog || typeof dialog.showModal !== 'function') continue;
    if (dialog.open) dialog.close();
    trigger.hidden = false;
    const cancel = dialog.querySelector('[data-settings-dialog-close]');
    if (cancel) {
        cancel.hidden = false;
        cancel.addEventListener('click', () => dialog.close());
    }
    trigger.addEventListener('click', () => dialog.showModal());
    dialog.addEventListener('close', () => trigger.focus());
    if (document.querySelector('[data-settings-dialog-errors]')?.dataset.settingsDialogErrors === dialog.id.replace('settings-', '').replace('-dialog', '')) dialog.showModal();
}
const adminEmailVerification = document.querySelector('[data-admin-email-verification]');
const adminPhotoForm = document.querySelector('[data-admin-photo-form]');
if (adminPhotoForm) {
    const fileInput = adminPhotoForm.querySelector('input[type="file"]');
    const preview = document.querySelector('[data-admin-photo-preview]');
    const current = document.querySelector('[data-admin-photo-current]');
    let previewUrl;
    fileInput.addEventListener('change', () => {
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        const file = fileInput.files?.[0];
        const valid = file && ['image/jpeg', 'image/png', 'image/webp'].includes(file.type) && file.size <= 2 * 1024 * 1024;
        preview.hidden = !valid;
        current.hidden = !!valid;
        if (valid) {
            previewUrl = URL.createObjectURL(file);
            preview.src = previewUrl;
        }
    });
}
if (adminEmailVerification) {
    const token = window.location.hash.slice(1);
    window.history.replaceState(null, '', window.location.pathname + window.location.search);
    if (/^[a-f0-9]{64}$/.test(token)) {
        adminEmailVerification.elements.token.value = token;
        adminEmailVerification.querySelector('button[type="submit"]').disabled = false;
    } else {
        adminEmailVerification.querySelector('[data-admin-email-link-error]').hidden = false;
    }
}
if (document.querySelector('[data-profile-editor]')) import('./profile-editor');
if (document.querySelector('[data-profile-choices]')) import('./preferences-editor');

const dashboard = document.querySelector('.dashboard-layout');
if (dashboard) {
    const collapse = document.querySelector('[data-sidebar-collapse]');
    const setCollapsed = (value) => {
        dashboard.classList.toggle('sidebar-collapsed', value);
        collapse.setAttribute('aria-expanded', String(!value));
        collapse.setAttribute('aria-label', value ? collapse.dataset.expandLabel : collapse.dataset.collapseLabel);
        if (!dashboard.dataset.adminSidebarUrl) {
            try { sessionStorage.setItem('baham-sidebar-collapsed', String(value)); } catch {}
        }
    };
    collapse.hidden = false;
    if (dashboard.dataset.adminSidebarUrl) {
        setCollapsed(dashboard.dataset.adminSidebarCollapsed === '1');
        let saveQueue = Promise.resolve();
        collapse.addEventListener('click', () => {
            const value = !dashboard.classList.contains('sidebar-collapsed');
            setCollapsed(value);
            saveQueue = saveQueue.catch(() => {}).then(async () => {
                const response = await fetch(dashboard.dataset.adminSidebarUrl, {
                    method: 'PUT', credentials: 'same-origin', redirect: 'error', keepalive: true,
                    headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content},
                    body: JSON.stringify({sidebar_collapsed: value}),
                });
                if (!response.ok) throw new Error('Preference could not be saved');
                document.querySelector('[data-sidebar-save-status]').textContent = 'Sidebar preference saved.';
            }).catch(() => { document.querySelector('[data-sidebar-save-status]').textContent = 'Sidebar preference could not be saved. Try again.'; });
        });
    } else {
        try { setCollapsed(sessionStorage.getItem('baham-sidebar-collapsed') === 'true'); } catch {}
        collapse.addEventListener('click', () => setCollapsed(!dashboard.classList.contains('sidebar-collapsed')));
    }

    const drawer = document.querySelector('.dashboard-drawer');
    const opener = document.querySelector('[data-sidebar-open]');
    if (typeof drawer.showModal === 'function') {
        dashboard.classList.add('dashboard-enhanced');
        opener.hidden = false;
        opener.addEventListener('click', () => { drawer.showModal(); document.body.classList.add('dashboard-drawer-open'); opener.setAttribute('aria-expanded', 'true'); });
        document.querySelector('[data-sidebar-close]').addEventListener('click', () => drawer.close());
        drawer.addEventListener('click', event => { if (event.target === drawer || event.target.closest('a')) drawer.close(); });
        drawer.addEventListener('close', () => { document.body.classList.remove('dashboard-drawer-open'); opener.setAttribute('aria-expanded', 'false'); opener.focus(); });
        matchMedia('(min-width: 901px)').addEventListener('change', event => { if (event.matches && drawer.open) drawer.close(); });
    }
    const search = document.querySelector('[data-workspace-search]');
    if (search && !search.dataset.adminMemberSearch) search.addEventListener('input', () => {
        const term = search.value.trim().toLocaleLowerCase();
        const links = [...document.querySelectorAll('[data-workspace-results] a')];
        links.forEach(link => { link.hidden = !link.textContent.toLocaleLowerCase().includes(term); });
        document.querySelector('[data-workspace-empty]').hidden = links.some(link => !link.hidden);
    });
    search?.closest('details').addEventListener('toggle', event => { if (event.target.open) search.focus(); });
}

const adminGlobal = document.querySelector('[data-admin-global-search]');
if (adminGlobal) {
    const input = adminGlobal.querySelector('[data-global-input]');
    const dropdown = adminGlobal.querySelector('[data-global-dropdown]');
    const groups = adminGlobal.querySelector('[data-global-groups]');
    const moreResults = adminGlobal.querySelector('[data-global-more]');
    const status = adminGlobal.querySelector('[data-global-status]');
    const retry = adminGlobal.querySelector('[data-global-retry]');
    const clear = adminGlobal.querySelector('[data-global-clear]');
    const shortcut = adminGlobal.querySelector('[data-global-shortcut]');
    if (/Mac|iPhone|iPad/i.test(navigator.userAgentData?.platform || navigator.platform)) { shortcut.textContent = '⌘ K'; shortcut.setAttribute('aria-label', 'Command K'); }
    const csrf = adminGlobal.querySelector('input[name="_token"]').value;
    const iconPaths = { page: ['M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z'], person: ['M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM4 21a8 8 0 0 1 16 0'], identity: ['M12 2 4 5v6c0 5 3 8 8 11 5-3 8-6 8-11V5l-8-3Zm-3 10 2 2 4-4'], photo: ['M4 5h16v14H4zM4 16l5-5 4 4 3-3 4 4M15 9h.01'], report: ['M5 21V4m0 0c5-3 9 3 14 0v10c-5 3-9-3-14 0'], deletion: ['M3 6h18M8 6V4h8v2m-1 0-.5 14h-5L9 6m2 4v7m2-7v7'], audit: ['M5 3h14v18H5zM8 8h8M8 12h8M8 16h5'], settings: ['M12 3v3m0 12v3M3 12h3m12 0h3M5.6 5.6l2.1 2.1m8.6 8.6 2.1 2.1M18.4 5.6l-2.1 2.1m-8.6 8.6-2.1 2.1M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8'] };
    let timer, controller, sequence = 0, active = -1, suppressOpen = false;
    const close = () => { clearTimeout(timer); controller?.abort(); sequence++; dropdown.hidden = true; input.setAttribute('aria-expanded', 'false'); input.removeAttribute('aria-activedescendant'); active = -1; };
    const restoreFocus = () => { suppressOpen = true; input.focus(); suppressOpen = false; };
    const highlighted = (element, value, term) => {
        const index = term ? value.toLocaleLowerCase().indexOf(term.toLocaleLowerCase()) : -1;
        if (index < 0) { element.textContent = value; return; }
        element.append(document.createTextNode(value.slice(0, index)));
        const mark = document.createElement('mark'); mark.textContent = value.slice(index, index + term.length); element.append(mark, document.createTextNode(value.slice(index + term.length)));
    };
    const render = (data, term) => {
        groups.replaceChildren(); moreResults.replaceChildren(); active = -1;
        status.dataset.state = data.groups.length ? 'ready' : 'empty';
        status.textContent = data.groups.length ? (term ? 'Search results' : 'Page shortcuts') : 'No matching results found. Try a different name, ID or keyword.';
        data.groups.forEach(group => {
            const section = document.createElement('section'); section.setAttribute('role', 'group'); section.setAttribute('aria-label', group.label); const heading = document.createElement('strong'); heading.textContent = group.label; section.append(heading);
            const list = document.createElement('div');
            group.items.forEach(item => {
                const link = document.createElement('a'); link.href = item.url; link.setAttribute('role', 'option'); link.setAttribute('aria-selected', 'false'); link.id = `admin-search-option-${groups.querySelectorAll('[role=option]').length + list.childElementCount}`;
                const icon = document.createElement('span'); icon.className = 'admin-global-icon'; icon.setAttribute('aria-hidden', 'true');
                const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg'); svg.setAttribute('viewBox', '0 0 24 24'); svg.setAttribute('fill', 'none'); svg.setAttribute('stroke', 'currentColor'); svg.setAttribute('stroke-width', '1.7'); svg.setAttribute('stroke-linecap', 'round'); svg.setAttribute('stroke-linejoin', 'round');
                (iconPaths[item.icon] || iconPaths.page).forEach(path => { const shape = document.createElementNS('http://www.w3.org/2000/svg', 'path'); shape.setAttribute('d', path); svg.append(shape); }); icon.append(svg);
                const content = document.createElement('span'); const title = document.createElement('strong'); highlighted(title, item.title, term); content.append(title);
                if (item.detail) { const detail = document.createElement('small'); highlighted(detail, item.detail, term); content.append(detail); }
                link.append(icon, content); list.append(link);
            });
            section.append(list);
            if (group.more && group.key !== 'pages') {
                const form = document.createElement('form'); form.method = 'POST'; form.action = adminGlobal.dataset.resultsUrl;
                for (const [name, value] of [['_token', csrf], ['q', term], ['category', group.key]]) { const field = document.createElement('input'); field.type = 'hidden'; field.name = name; field.value = value; form.append(field); }
                const button = document.createElement('button'); button.type = 'submit'; button.className = 'baham-button baham-button--secondary baham-button--sm baham-interactive admin-global-more'; button.textContent = `View all ${group.label} results →`; form.append(button); moreResults.append(form);
            }
            groups.append(section);
        });
    };
    const load = (immediate = false) => {
        const term = input.value.trim(); clearTimeout(timer); controller?.abort(); const id = ++sequence;
        dropdown.hidden = false; input.setAttribute('aria-expanded', 'true'); input.removeAttribute('aria-activedescendant'); active = -1; clear.hidden = !input.value; retry.hidden = true; groups.replaceChildren(); moreResults.replaceChildren();
        if (term.length === 1) { status.dataset.state = 'hint'; status.textContent = 'Enter at least two characters.'; return; }
        status.dataset.state = 'loading'; status.textContent = 'Searching…';
        timer = setTimeout(async () => {
            controller = new AbortController();
            try {
                const response = await fetch(adminGlobal.dataset.url, { method: 'POST', signal: controller.signal, headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify({ q: term || null }) });
                if (!response.ok) throw new Error('Search failed');
                const data = await response.json(); if (id === sequence) render(data, term);
            } catch (error) { if (error.name !== 'AbortError' && id === sequence) { status.dataset.state = 'error'; status.textContent = 'Unable to search right now. Please try again.'; retry.hidden = false; } }
        }, immediate ? 0 : 300);
    };
    input.addEventListener('focus', () => { if (dropdown.hidden && !suppressOpen) load(true); });
    input.addEventListener('click', () => { if (dropdown.hidden) load(true); });
    input.addEventListener('input', () => load());
    input.addEventListener('keydown', event => {
        if (event.key === 'Escape') { event.preventDefault(); close(); restoreFocus(); return; }
        const options = [...groups.querySelectorAll('[role=option]')];
        if (['ArrowDown', 'ArrowUp'].includes(event.key) && options.length) {
            event.preventDefault(); active = event.key === 'ArrowDown' ? (active + 1) % options.length : (active <= 0 ? options.length - 1 : active - 1);
            options.forEach((option, index) => option.setAttribute('aria-selected', String(index === active)));
            input.setAttribute('aria-activedescendant', options[active].id); options[active].scrollIntoView({ block: 'nearest' });
        } else if (event.key === 'Enter' && active >= 0 && options[active]) { event.preventDefault(); options[active].click(); }
    });
    clear.addEventListener('click', () => { input.value = ''; input.focus(); load(true); });
    retry.addEventListener('click', () => load(true));
    adminGlobal.addEventListener('keydown', event => { if (event.key === 'Escape' && event.target !== input) { event.preventDefault(); close(); restoreFocus(); } });
    document.addEventListener('click', event => { if (!adminGlobal.contains(event.target)) close(); });
    document.addEventListener('keydown', event => { if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') { event.preventDefault(); input.focus(); if (dropdown.hidden) load(true); } });
}

document.querySelectorAll('[data-header-disclosure]').forEach(disclosure => {
    if (disclosure.classList.contains('account-menu')) {
        let hoverClose;
        const hoverAvailable = matchMedia('(hover: hover) and (pointer: fine)');
        disclosure.addEventListener('pointerenter', event => {
            clearTimeout(hoverClose);
            if (event.pointerType === 'mouse' && hoverAvailable.matches) disclosure.open = true;
        });
        disclosure.addEventListener('pointerleave', event => {
            if (event.pointerType !== 'mouse' || !hoverAvailable.matches) return;
            hoverClose = setTimeout(() => {
                if (!disclosure.querySelector(':focus-visible')) disclosure.open = false;
            }, 180);
        });
        disclosure.addEventListener('focusin', () => clearTimeout(hoverClose));
        disclosure.addEventListener('focusout', () => {
            setTimeout(() => {
                if (!disclosure.matches(':hover') && !disclosure.contains(document.activeElement)) disclosure.open = false;
            }, 0);
        });
    }
    disclosure.addEventListener('toggle', () => {
        if (disclosure.open) document.querySelectorAll('[data-header-disclosure]').forEach(other => { if (other !== disclosure) other.open = false; });
    });
    document.addEventListener('click', event => { if (!disclosure.contains(event.target)) disclosure.open = false; });
    disclosure.addEventListener('keydown', event => { if (event.key === 'Escape') { disclosure.open = false; disclosure.querySelector('summary').focus(); } });
});

document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    const input = document.getElementById(button.dataset.passwordToggle);
    if (!input) return;
    button.hidden = false;
    button.addEventListener('click', () => {
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.setAttribute('aria-pressed', String(show));
        const nextLabel = show ? button.dataset.hideLabel : button.dataset.showLabel;
        button.setAttribute('aria-label', nextLabel);
        const label = button.querySelector('[data-password-toggle-label]');
        if (label) label.textContent = nextLabel;
    });
});

if (document.querySelector('[data-registration-phone]')) {
    import('./registration-phone').catch(() => {
        // The ordinary international-number input still submits to server validation.
    });
}

const searchDialog = document.querySelector('.search-dialog');
const searchDialogOpen = document.querySelector('[data-search-dialog-open]');
if (searchDialog && searchDialogOpen && typeof searchDialog.showModal === 'function') {
    searchDialogOpen.addEventListener('click', (event) => {
        event.preventDefault();
        searchDialog.showModal();
    });
    searchDialog.querySelector('[data-search-dialog-close]').addEventListener('click', () => searchDialog.close());
    searchDialog.addEventListener('click', (event) => {
        if (event.target === searchDialog) searchDialog.close();
    });
    searchDialog.addEventListener('close', () => searchDialogOpen.focus());
}

const syntheticChat = document.querySelector('[data-synthetic-chat]');
if (syntheticChat) {
    let polling = true;
    const poll = async () => {
        if (!polling) return;
        try {
            const response = await fetch(syntheticChat.dataset.pollUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!response.ok) throw new Error('poll-unavailable');
            const data = await response.json();
            const list = syntheticChat.querySelector('[data-chat-messages]');
            list.replaceChildren(...data.messages.map((message) => { const item = document.createElement('li'); item.textContent = message.body; return item; }));
        } catch {
            polling = false;
            syntheticChat.querySelector('[data-chat-error]').hidden = false;
        }
        if (polling) setTimeout(poll, 10000);
    };
    const timer = setTimeout(poll, 10000);
    window.addEventListener('pagehide', () => { polling = false; clearTimeout(timer); }, { once: true });
}

const menuToggle = document.querySelector('[data-menu-toggle]');
const navigation = document.getElementById('site-navigation');
const menuClose = document.querySelector('[data-menu-close]');

if (menuToggle && navigation) {
    menuToggle.hidden = false;
    navigation.dataset.enhanced = 'true';
    navigation.dataset.open = 'false';
    if (menuClose) menuClose.hidden = false;
    const setMenuOpen = (open) => {
        navigation.dataset.open = String(open);
        menuToggle.setAttribute('aria-expanded', String(open));
    };
    menuToggle.addEventListener('click', () => setMenuOpen(menuToggle.getAttribute('aria-expanded') !== 'true'));
    menuClose?.addEventListener('click', () => { setMenuOpen(false); menuToggle.focus(); });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && navigation.dataset.open === 'true') {
            setMenuOpen(false);
            menuToggle.focus();
        }
    });
    document.addEventListener('click', (event) => {
        if (navigation.dataset.open === 'true' && !navigation.contains(event.target) && !menuToggle.contains(event.target)) setMenuOpen(false);
    });
    navigation.addEventListener('click', (event) => {
        if (event.target.closest('a') && navigation.dataset.open === 'true') setMenuOpen(false);
    });
}

document.querySelectorAll('[data-otp-form]').forEach((form) => {
    const full = form.querySelector('[name="code"]');
    const group = form.querySelector('[data-otp-digits]');
    const digits = [...group.querySelectorAll('[data-otp-digit]')];
    const normalize = (value) => value.replace(/[٠-٩۰-۹]/g, character => String(character.charCodeAt(0) - (character <= '٩' ? 0x660 : 0x6f0))).replace(/[^0-9]/g, '');
    const sync = () => { full.value = digits.map(input => input.value).join(''); };
    full.hidden = true;
    full.required = false;
    group.hidden = false;
    digits.forEach((input, index) => {
        input.required = true;
        input.pattern = '[0-9]';
        const distribute = (value) => {
            const text = normalize(value);
            if (!text) { input.value = ''; sync(); return; }
            const start = text.length >= 6 ? 0 : index;
            [...text.slice(0, 6 - start)].forEach((digit, offset) => { digits[start + offset].value = digit; });
            sync();
            digits[Math.min(start + text.length, 5)].focus();
        };
        input.addEventListener('input', () => distribute(input.value));
        input.addEventListener('paste', event => { event.preventDefault(); distribute(event.clipboardData.getData('text')); });
        input.addEventListener('focus', () => input.select());
        input.addEventListener('keydown', event => {
            if (event.key === 'Backspace' && !input.value && index > 0) { event.preventDefault(); digits[index - 1].value = ''; digits[index - 1].focus(); sync(); }
            if (event.key === 'ArrowLeft' && index > 0) { event.preventDefault(); digits[index - 1].focus(); }
            if (event.key === 'ArrowRight' && index < 5) { event.preventDefault(); digits[index + 1].focus(); }
        });
    });
    form.addEventListener('submit', sync);
    window.addEventListener('pageshow', sync);
});

document.querySelectorAll('[data-otp-resend]').forEach(button => {
    const label = button.querySelector('[data-otp-countdown]');
    const start = performance.now();
    const initial = Number(button.dataset.resendSeconds);
    const update = () => {
        const remaining = Math.max(0, Math.ceil(initial - (performance.now() - start) / 1000));
        button.disabled = remaining > 0;
        label.textContent = remaining ? label.dataset.label.replace(':seconds', String(remaining)) : '';
        return remaining;
    };
    if (update()) {
        const timer = setInterval(() => { if (!update()) clearInterval(timer); }, 1000);
    }
});

document.querySelectorAll('[data-account-form]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (event.defaultPrevented) return;
        const submit = form.querySelector('button[type="submit"]');
        if (submit) {
            submit.disabled = true;
            form.setAttribute('aria-busy', 'true');
        }
    });
});

document.querySelectorAll('[data-identity-review-form]').forEach((form) => {
    const decision = form.querySelector('[data-review-decision]');
    const reason = form.querySelector('[data-review-reason]');
    const textarea = reason?.querySelector('textarea');
    const positions = form.querySelector('[data-review-positions]');
    const syncReason = () => {
        const needsReason = ['resubmission', 'rejected', 'revoked'].includes(decision.value);
        reason.hidden = !needsReason;
        if (textarea) textarea.required = needsReason;
        if (positions) positions.hidden = decision.value !== 'resubmission';
    };
    decision.addEventListener('change', syncReason);
    syncReason();
    const confirmation = document.querySelector('[data-review-confirm]');
    let confirmed = false;
    confirmation?.querySelector('[data-review-cancel]')?.addEventListener('click', () => confirmation.close());
    confirmation?.querySelector('[data-review-confirm-action]')?.addEventListener('click', () => { confirmed = true; confirmation.close(); form.requestSubmit(); });
    form.addEventListener('submit', (event) => {
        if (!confirmed && ['approved', 'rejected', 'revoked'].includes(decision.value)) {
            event.preventDefault();
            if (typeof confirmation?.showModal === 'function') confirmation.showModal();
            else if (window.confirm(confirmation?.querySelector('p')?.textContent || 'Confirm this decision?')) { confirmed = true; form.requestSubmit(); }
            return;
        }
        const button = form.querySelector('button[type="submit"]');
        if (button) button.disabled = true;
        form.setAttribute('aria-busy', 'true');
    });
});

const identityViewer = document.querySelector('[data-identity-viewer]');
if (identityViewer && typeof identityViewer.showModal === 'function') {
    const image = identityViewer.querySelector('[data-viewer-image]');
    let scale = 1, rotation = 0, opener;
    const render = () => { image.style.transform = `scale(${scale}) rotate(${rotation}deg)`; };
    document.querySelectorAll('[data-identity-image-viewer]').forEach(link => link.addEventListener('click', event => {
        event.preventDefault(); opener = link; scale = 1; rotation = 0; render();
        image.alt = link.querySelector('img')?.alt || ''; image.src = link.href; identityViewer.showModal();
    }));
    identityViewer.querySelector('[data-viewer-zoom-in]').addEventListener('click', () => { scale = Math.min(3, scale + .25); render(); });
    identityViewer.querySelector('[data-viewer-zoom-out]').addEventListener('click', () => { scale = Math.max(.5, scale - .25); render(); });
    identityViewer.querySelector('[data-viewer-rotate]').addEventListener('click', () => { rotation = (rotation + 90) % 360; render(); });
    identityViewer.querySelector('[data-viewer-reset]').addEventListener('click', () => { scale = 1; rotation = 0; render(); });
    identityViewer.querySelector('[data-viewer-close]').addEventListener('click', () => identityViewer.close());
    identityViewer.addEventListener('close', () => { image.removeAttribute('src'); opener?.focus(); });
}
