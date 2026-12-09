function optionLabel(option) {
    return (option?.textContent || '').trim();
}

function buildOptions(select, list, trigger, close) {
    list.innerHTML = '';

    Array.from(select.options).forEach((option, index) => {
        if (option.hidden) {
            return;
        }

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'modern-select-option';
        button.setAttribute('role', 'option');
        button.tabIndex = -1;
        button.dataset.value = option.value;
        button.dataset.index = String(index);
        button.textContent = optionLabel(option);
        button.disabled = option.disabled;

        if (option.selected) {
            button.classList.add('is-selected');
            button.setAttribute('aria-selected', 'true');
            trigger.querySelector('.modern-select-value').textContent = optionLabel(option) || 'Select';
        } else {
            button.setAttribute('aria-selected', 'false');
        }

        button.addEventListener('click', (event) => {
            event.preventDefault();
            if (option.disabled) {
                return;
            }

            select.value = option.value;
            select.dispatchEvent(new Event('input', { bubbles: true }));
            select.dispatchEvent(new Event('change', { bubbles: true }));
            syncFromSelect(select, trigger, list);
            close();
            trigger.focus();
        });

        list.appendChild(button);
    });
}

function syncFromSelect(select, trigger, list) {
    const selected = select.options[select.selectedIndex];
    const label = optionLabel(selected) || 'Select';
    trigger.querySelector('.modern-select-value').textContent = label;
    trigger.classList.toggle('is-placeholder', !select.value);

    list.querySelectorAll('.modern-select-option').forEach((item) => {
        const isSelected = item.dataset.value === select.value;
        item.classList.toggle('is-selected', isSelected);
        item.setAttribute('aria-selected', isSelected ? 'true' : 'false');
    });
}

function positionPanel(panel, trigger) {
    const rect = trigger.getBoundingClientRect();
    const gap = 8;
    const viewportPadding = 12;
    const maxHeight = Math.min(288, window.innerHeight - viewportPadding * 2);
    const spaceBelow = window.innerHeight - rect.bottom - gap - viewportPadding;
    const spaceAbove = rect.top - gap - viewportPadding;
    const openUp = spaceBelow < 160 && spaceAbove > spaceBelow;
    const available = Math.max(120, openUp ? spaceAbove : spaceBelow);

    panel.style.position = 'fixed';
    panel.style.left = `${Math.max(viewportPadding, Math.min(rect.left, window.innerWidth - rect.width - viewportPadding))}px`;
    panel.style.width = `${rect.width}px`;
    panel.style.zIndex = '200';
    panel.style.maxHeight = `${Math.min(maxHeight, available)}px`;

    if (openUp) {
        panel.style.top = 'auto';
        panel.style.bottom = `${window.innerHeight - rect.top + gap}px`;
    } else {
        panel.style.bottom = 'auto';
        panel.style.top = `${rect.bottom + gap}px`;
    }
}

function closeAllExcept(except = null) {
    document.querySelectorAll('.modern-select.is-open').forEach((item) => {
        if (item !== except) {
            item._modernSelectClose?.();
        }
    });
}

function enhanceSelect(select) {
    if (select.dataset.modernized === '1' || select.multiple) {
        return;
    }

    select.dataset.modernized = '1';

    const wrapper = document.createElement('div');
    wrapper.className = 'modern-select';
    if (select.classList.contains('w-auto')) {
        wrapper.classList.add('modern-select--auto');
    }
    if (select.className.match(/\bmd:max-w-/)) {
        wrapper.classList.add('modern-select--constrained');
        const max = Array.from(select.classList).find((item) => item.startsWith('md:max-w-'));
        if (max) {
            wrapper.classList.add(max);
        }
    }

    select.parentNode.insertBefore(wrapper, select);
    wrapper.appendChild(select);
    select.classList.add('modern-select-native');
    select.setAttribute('tabindex', '-1');
    select.setAttribute('aria-hidden', 'true');

    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.className = [
        'modern-select-trigger',
        ...Array.from(select.classList).filter((item) => !['field', 'modern-select-native', 'w-auto'].includes(item) && !item.startsWith('md:max-w-')),
    ].join(' ');
    trigger.setAttribute('aria-haspopup', 'listbox');
    trigger.setAttribute('aria-expanded', 'false');
    if (select.id) {
        trigger.id = `${select.id}-trigger`;
    }
    if (select.disabled) {
        trigger.disabled = true;
    }

    trigger.innerHTML = `
        <span class="modern-select-value"></span>
        <span class="modern-select-chevron" aria-hidden="true">
            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none">
                <rect x="3" y="3" width="18" height="18" rx="6" fill="currentColor" opacity="0.12"/>
                <path d="M8.5 10.25l3.5 3.5 3.5-3.5" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </span>
    `;

    const panel = document.createElement('div');
    panel.className = 'modern-select-panel';
    panel.hidden = true;

    const list = document.createElement('div');
    list.className = 'modern-select-list';
    list.setAttribute('role', 'listbox');
    panel.appendChild(list);

    const onReposition = () => {
        if (wrapper.classList.contains('is-open')) {
            positionPanel(panel, trigger);
        }
    };

    const close = () => {
        wrapper.classList.remove('is-open');
        panel.hidden = true;
        trigger.setAttribute('aria-expanded', 'false');
        panel.style.top = '';
        panel.style.bottom = '';
        panel.style.left = '';
        panel.style.width = '';
        panel.style.maxHeight = '';
        window.removeEventListener('resize', onReposition);
        window.removeEventListener('scroll', onReposition, true);
        if (panel.parentElement === document.body) {
            wrapper.appendChild(panel);
        }
    };

    const open = () => {
        closeAllExcept(wrapper);
        buildOptions(select, list, trigger, close);
        document.body.appendChild(panel);
        wrapper.classList.add('is-open');
        panel.hidden = false;
        trigger.setAttribute('aria-expanded', 'true');
        positionPanel(panel, trigger);
        window.addEventListener('resize', onReposition);
        window.addEventListener('scroll', onReposition, true);

        const selected = list.querySelector('.modern-select-option.is-selected');
        const focusTarget = selected || list.querySelector('.modern-select-option:not(:disabled)');
        focusTarget?.scrollIntoView({ block: 'nearest' });
        focusTarget?.focus();
    };

    const toggle = () => {
        if (select.disabled || trigger.disabled) {
            return;
        }
        if (wrapper.classList.contains('is-open')) {
            close();
        } else {
            open();
        }
    };

    trigger.addEventListener('click', (event) => {
        event.preventDefault();
        toggle();
    });

    trigger.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown' || event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            if (!wrapper.classList.contains('is-open')) {
                open();
            }
        }
        if (event.key === 'Escape') {
            close();
        }
    });

    list.addEventListener('keydown', (event) => {
        const options = Array.from(list.querySelectorAll('.modern-select-option:not(:disabled)'));
        const active = document.activeElement;
        const index = options.indexOf(active);

        if (event.key === 'ArrowDown') {
            event.preventDefault();
            options[Math.min(index + 1, options.length - 1)]?.focus();
        }
        if (event.key === 'ArrowUp') {
            event.preventDefault();
            options[Math.max(index - 1, 0)]?.focus();
        }
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
            trigger.focus();
        }
        if (event.key === 'Home') {
            event.preventDefault();
            options[0]?.focus();
        }
        if (event.key === 'End') {
            event.preventDefault();
            options[options.length - 1]?.focus();
        }
    });

    select.addEventListener('change', () => syncFromSelect(select, trigger, list));

    const observer = new MutationObserver(() => {
        buildOptions(select, list, trigger, close);
        syncFromSelect(select, trigger, list);
        trigger.disabled = select.disabled;
    });
    observer.observe(select, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled', 'selected'] });

    wrapper.appendChild(trigger);
    wrapper.appendChild(panel);
    buildOptions(select, list, trigger, close);
    syncFromSelect(select, trigger, list);

    wrapper._modernSelectClose = close;
    wrapper._modernSelectPanel = panel;
}

export function initModernSelects(root = document) {
    root.querySelectorAll('select.field').forEach((select) => enhanceSelect(select));
}

document.addEventListener('click', (event) => {
    document.querySelectorAll('.modern-select.is-open').forEach((wrapper) => {
        const panel = wrapper._modernSelectPanel;
        if (wrapper.contains(event.target) || panel?.contains(event.target)) {
            return;
        }
        wrapper._modernSelectClose?.();
    });
});

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') {
        return;
    }
    closeAllExcept();
});
