// Presentation only. The staff middleware is the authoritative permission check.
const policyElement = document.getElementById('admin-access-rules');
if (policyElement) {
    const rules = JSON.parse(policyElement.textContent).map((rule) => ({ ...rule, match: new RegExp(rule.pattern) }));
    const allowed = (url, method) => {
        const target = new URL(url, window.location.href);
        if (target.origin !== window.location.origin || !/^\/admin(?:\/|$)/.test(target.pathname)) return true;
        const rule = rules.find((entry) => entry.methods.includes(method) && entry.match.test(target.pathname));
        return Boolean(rule?.allowed);
    };
    const hide = (element) => {
        element.hidden = true;
        element.setAttribute('data-admin-denied', '');
        if ('disabled' in element) element.disabled = true;
    };
    const update = () => {
        document.querySelectorAll('a[href]').forEach((anchor) => {
            if (!allowed(anchor.href, 'GET')) hide(anchor);
        });
        document.querySelectorAll('form[action]').forEach((form) => {
            const method = (form.querySelector('[name="_method"]')?.value || form.method || 'GET').toUpperCase();
            const url = new URL(form.action, window.location.href);
            const rule = rules.find((entry) => entry.methods.includes(method) && entry.match.test(url.pathname));
            if (rule?.bulk_choices) {
                const select = form.querySelector('select[name="bulk_action"], select[name="action"]');
                select?.querySelectorAll('option').forEach((option) => {
                    if (option.value && !rule.bulk_choices.includes(option.value)) {
                        option.disabled = true;
                        option.hidden = true;
                        if (option.selected) option.selected = false;
                    }
                });
            }
            if (!allowed(form.action, method)) {
                // Bulk forms often contain a read-only table. Keep the rows.
                form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"], select[name="bulk_action"]').forEach(hide);
                if (!form.querySelector('table') && rule?.bulk_choices === null) hide(form);
            }
        });
        // Inline table/card editors can attach controls to a separate form.
        document.querySelectorAll('button[form], input[form], select[form], textarea[form]').forEach((control) => {
            const form = control.form;
            if (!form) return;
            const method = (form.querySelector('[name="_method"]')?.value || form.method || 'GET').toUpperCase();
            if (!allowed(form.action, method)) hide(control);
        });
    };
    update();
    document.addEventListener('submit', (event) => {
        const form = event.target;
        const method = (form.querySelector('[name="_method"]')?.value || form.method || 'GET').toUpperCase();
        if (!allowed(form.action, method)) event.preventDefault();
    }, true);
    document.querySelectorAll('[data-admin-permissions-select]').forEach((button) => {
        button.addEventListener('click', () => {
            document.querySelectorAll('input[name="permissions[]"]:not(:disabled)').forEach((input) => {
                input.checked = button.dataset.adminPermissionsSelect === 'all';
            });
        });
    });
}
