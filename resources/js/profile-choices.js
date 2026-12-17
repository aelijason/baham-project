export function enhanceProfileChoices(editor) {
    editor.querySelectorAll('[data-profile-choice]').forEach(select => {
        const field = select.closest('.profile-editor-field');
        const multiple = select.multiple;
        const custom = select.dataset.customChoice === 'true';
        const widget = document.createElement('div');
        widget.className = 'profile-choice';
        widget.dataset.choiceFor = select.id;
        const tags = document.createElement('div');
        tags.className = 'profile-choice-tags';
        const row = document.createElement('div');
        row.className = 'profile-choice-row';
        const input = document.createElement('input');
        input.id = `${select.id}-combobox`;
        input.type = 'text';
        input.autocomplete = 'off';
        input.maxLength = custom && multiple ? 80 : 120;
        input.placeholder = select.dataset.choiceSearch;
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-expanded', 'false');
        input.setAttribute('aria-label', select.dataset.choiceLabel);
        input.setAttribute('aria-describedby', select.getAttribute('aria-describedby'));
        if (select.getAttribute('aria-invalid')) input.setAttribute('aria-invalid', 'true');
        const list = document.createElement('div');
        list.className = 'profile-choice-list';
        list.id = `${select.id}-listbox`;
        list.setAttribute('role', 'listbox');
        list.setAttribute('aria-label', select.dataset.choiceLabel);
        if (multiple) list.setAttribute('aria-multiselectable', 'true');
        list.hidden = true;
        input.setAttribute('aria-controls', list.id);
        const clear = document.createElement('button');
        clear.type = 'button';
        clear.className = 'profile-choice-clear baham-interactive';
        clear.textContent = '×';
        clear.setAttribute('aria-label', `${select.dataset.choiceRemove}: ${select.dataset.choiceLabel}`);
        const toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.className = 'profile-choice-toggle baham-interactive';
        const chevron = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        chevron.setAttribute('viewBox', '0 0 24 24');
        chevron.setAttribute('fill', 'none');
        chevron.setAttribute('stroke', 'currentColor');
        chevron.setAttribute('stroke-width', '2');
        chevron.setAttribute('stroke-linecap', 'round');
        chevron.setAttribute('stroke-linejoin', 'round');
        chevron.setAttribute('aria-hidden', 'true');
        chevron.setAttribute('focusable', 'false');
        const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        path.setAttribute('d', 'm6 9 6 6 6-6');
        chevron.append(path);
        toggle.append(chevron);
        toggle.setAttribute('aria-label', select.dataset.choiceLabel);
        toggle.setAttribute('aria-controls', list.id);
        toggle.setAttribute('aria-expanded', 'false');
        const count = document.createElement('span');
        count.className = 'profile-choice-count';
        count.setAttribute('aria-live', 'polite');
        count.hidden = true;
        const clearMultiple = document.createElement('button');
        clearMultiple.type = 'button';
        clearMultiple.className = 'profile-choice-clear-all baham-interactive';
        clearMultiple.textContent = select.dataset.choiceClear || select.dataset.choiceRemove;
        clearMultiple.hidden = true;
        clearMultiple.setAttribute('aria-label', `${select.dataset.choiceClear || select.dataset.choiceRemove}: ${select.dataset.choiceLabel}`);
        widget.append(count, clearMultiple);
        row.append(input, clear, toggle);
        widget.append(tags, row, list);
        select.after(widget);
        select.hidden = true;
        field.querySelector(`label[for="${select.id}"]`)?.setAttribute('for', input.id);
        const fallback = field.querySelector('[data-choice-fallback]');
        if (fallback) { fallback.hidden = true; fallback.querySelector('input').disabled = true; }
        const helper = field.querySelector('[data-choice-help]');
        if (helper) helper.textContent = editor.dataset.choiceHelp;
        const selected = () => [...select.selectedOptions].filter(option => option.value && option.value !== '__custom__');
        let buttons = [], active = -1, open = false, typing = false;
        const setActive = index => {
            active = index;
            buttons.forEach((button, i) => button.classList.toggle('is-active', i === index));
            if (buttons[index]) {
                input.setAttribute('aria-activedescendant', buttons[index].id);
                buttons[index].scrollIntoView({ block: 'nearest' });
            } else input.removeAttribute('aria-activedescendant');
        };
        const close = () => {
            open = false; typing = false; list.hidden = true;
            input.setAttribute('aria-expanded', 'false'); toggle.setAttribute('aria-expanded', 'false');
            setActive(-1);
            input.value = multiple ? '' : (selected()[0]?.textContent ?? '');
        };
        const notify = () => {
            select.dispatchEvent(new Event('input', { bubbles: true }));
            select.dispatchEvent(new Event('change', { bubbles: true }));
        };
        const choose = value => {
            if (select.disabled) return;
            let option = [...select.options].find(option => option.value === value);
            if (!option && custom) { option = new Option(value, value); select.add(option); }
            if (!option) return;
            if (multiple) {
                option.selected = !option.selected;
                if (option.selected) {
                    const exclusive = ['Prefer not to say', 'No specific preference'];
                    [...select.options].forEach(other => { if (other !== option && (exclusive.includes(value) || exclusive.includes(other.value))) other.selected = false; });
                }
            } else select.value = value;
            typing = false; input.value = '';
            notify();
            if (!multiple) close();
            input.focus();
        };
        const renderOptions = () => {
            list.replaceChildren(); buttons = []; active = -1;
            input.removeAttribute('aria-activedescendant');
            const query = typing ? input.value.trim().toLocaleLowerCase() : '';
            const options = [...select.options].filter(option => option.value && option.value !== '__custom__' && !option.disabled && option.textContent.toLocaleLowerCase().includes(query));
            const addButton = (value, label, isSelected = false) => {
                const button = document.createElement('button');
                button.type = 'button'; button.tabIndex = -1; button.className = 'baham-choice-option baham-interactive';
                button.id = `${list.id}-${buttons.length}`;
                button.setAttribute('role', 'option');
                button.setAttribute('aria-selected', String(isSelected));
                if (multiple) {
                    const checkbox = document.createElement('span');
                    checkbox.className = 'profile-choice-checkbox';
                    checkbox.setAttribute('aria-hidden', 'true');
                    checkbox.textContent = isSelected ? '✓' : '';
                    button.append(checkbox);
                }
                const text = document.createElement('span');
                text.textContent = label;
                button.append(text);
                button.addEventListener('mousedown', event => event.preventDefault());
                button.addEventListener('click', () => choose(value));
                buttons.push(button); list.append(button);
            };
            options.forEach(option => addButton(option.value, option.textContent, option.selected));
            const value = typing ? input.value.trim() : '';
            if (custom && value && ![...select.options].some(option => option.value.toLocaleLowerCase() === value.toLocaleLowerCase())) {
                addButton(value, `${select.dataset.choiceAdd}: ${value}`);
            }
            if (!buttons.length) { const empty = document.createElement('p'); empty.textContent = select.dataset.choiceEmpty; list.append(empty); }
        };
        const render = () => {
            tags.replaceChildren();
            if (multiple) selected().forEach(option => {
                const tag = document.createElement('span'); tag.className = 'profile-choice-tag';
                const label = document.createElement('span'); label.textContent = option.textContent;
                const remove = document.createElement('button'); remove.type = 'button'; remove.className = 'baham-interactive'; remove.textContent = '×';
                remove.setAttribute('aria-label', `${select.dataset.choiceRemove}: ${option.textContent}`);
                remove.addEventListener('click', () => { option.selected = false; notify(); input.focus(); });
                tag.append(label, remove); tags.append(tag);
            });
            tags.hidden = !multiple || selected().length === 0;
            clear.hidden = multiple || selected().length === 0;
            count.hidden = !multiple || selected().length === 0;
            count.textContent = selected().length ? `${selected().length} ${select.dataset.choiceSelected || ''}`.trim() : '';
            clearMultiple.hidden = !multiple || selected().length === 0;
            if (!typing) input.value = multiple ? '' : (selected()[0]?.textContent ?? '');
            if (open) renderOptions();
        };
        const show = () => {
            if (select.disabled) return;
            editor.dispatchEvent(new CustomEvent('profile-choice-open', { detail: widget }));
            open = true; list.hidden = false;
            input.setAttribute('aria-expanded', 'true'); toggle.setAttribute('aria-expanded', 'true');
            renderOptions();
        };
        input.addEventListener('focus', () => { show(); if (!multiple) input.select(); });
        input.addEventListener('click', show);
        input.addEventListener('input', () => { typing = true; show(); });
        input.addEventListener('keydown', event => {
            if (event.key === 'Escape') { event.preventDefault(); close(); }
            if (['ArrowDown', 'ArrowUp'].includes(event.key)) {
                event.preventDefault(); if (!open) show();
                if (buttons.length) setActive(active < 0 ? (event.key === 'ArrowDown' ? 0 : buttons.length - 1) : (active + (event.key === 'ArrowDown' ? 1 : -1) + buttons.length) % buttons.length);
            }
            if (event.key === 'Enter') { event.preventDefault(); if (!open) show(); else if (buttons[active >= 0 ? active : 0]) buttons[active >= 0 ? active : 0].click(); }
            if (event.key === 'Backspace' && multiple && !input.value && selected().length) {
                const last = selected().at(-1); last.selected = false; notify();
            }
            if (event.key === 'Tab') close();
        });
        clear.addEventListener('click', () => { select.value = ''; notify(); close(); input.focus(); });
        clearMultiple.addEventListener('click', () => { [...select.options].forEach(option => { option.selected = false; }); notify(); input.focus(); });
        toggle.addEventListener('click', () => { if (open) close(); else { input.focus(); show(); } });
        widget.addEventListener('focusout', event => { if (!widget.contains(event.relatedTarget)) close(); });
        document.addEventListener('pointerdown', event => { if (!widget.contains(event.target)) close(); });
        editor.addEventListener('profile-choice-open', event => { if (event.detail !== widget) close(); });
        editor.addEventListener('keydown', event => { if (event.key === 'Escape') close(); });
        const syncDisabled = () => {
            [input, clear, toggle].forEach(control => { control.disabled = select.disabled; });
            tags.querySelectorAll('button').forEach(button => { button.disabled = select.disabled; });
            if (select.disabled) close();
        };
        select.addEventListener('change', () => { render(); syncDisabled(); });
        new MutationObserver(syncDisabled).observe(select, { attributes: true, attributeFilter: ['disabled'] });
        render(); syncDisabled();
    });
}
