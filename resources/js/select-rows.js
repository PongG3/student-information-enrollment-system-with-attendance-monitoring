// Tick several rows of a list and act on them together (form[data-select-rows], e.g. User Management).
// Row boxes: [data-select-item][form="<form id>"], with data-active="1|0". The "select all" box: [data-select-all].
// Buttons: [data-select-button="Deactivate"] (and "Activate"): each counts only the rows it would change, and asks
// in the system's own confirmation window before sending. Works again after a live filter replaces the list.

const plural = (n, word) => `${n} ${word}${n === 1 ? '' : 's'}`;

const parts = (form) => {
    const items = [...document.querySelectorAll(`[data-select-item][form="${form.id}"]`)];
    const ticked = items.filter((box) => box.checked);
    return { items, ticked, active: ticked.filter((b) => b.dataset.active === '1').length, inactive: ticked.filter((b) => b.dataset.active !== '1').length };
};

const update = (form) => {
    const { items, ticked, active, inactive } = parts(form);
    const count = form.querySelector('[data-select-count]');
    count.textContent = ticked.length ? `${plural(ticked.length, 'account')} selected` : count.dataset.idle;

    form.querySelectorAll('[data-select-button]').forEach((button) => {
        const n = button.value === 'deactivate' ? active : inactive;
        button.disabled = n === 0;
        button.textContent = `${button.dataset.selectButton} ${n ? n : 'selected'}`;
    });

    const all = document.querySelector('[data-select-all]');
    if (all) {
        all.checked = ticked.length > 0 && ticked.length === items.length;
        all.indeterminate = ticked.length > 0 && ticked.length < items.length;
    }
};

const formOf = (el) => (el.form ?? el.closest('[data-live-region], body').querySelector('form[data-select-rows]'));

document.addEventListener('change', (event) => {
    const target = event.target;
    if (target.matches('[data-select-all]')) {
        const form = document.querySelector('form[data-select-rows]');
        if (!form) return;
        parts(form).items.forEach((box) => { box.checked = target.checked; });
        update(form);
    } else if (target.matches('[data-select-item]')) {
        const form = formOf(target);
        if (form) update(form);
    }
});

// Ask before sending, and only send the rows the pressed button changes.
document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!form.matches('form[data-select-rows]') || form.dataset.confirmed) return;
    event.preventDefault();

    const button = event.submitter;
    const deactivate = button?.value === 'deactivate';
    const { active, inactive } = parts(form);
    const n = deactivate ? active : inactive;
    if (!n) return;

    const ok = await window.siesConfirm({
        title: `${deactivate ? 'Deactivate' : 'Activate'} ${plural(n, 'account')}?`,
        message: deactivate ? form.dataset.confirmDeactivate : form.dataset.confirmActivate,
        button: deactivate ? 'Deactivate' : 'Activate',
        variant: deactivate ? 'danger' : 'warning',
    });
    if (!ok) return;

    form.dataset.confirmed = '1';
    button.classList.add('is-busy');   // the same spinner as every other save button
    form.querySelector('input[name="bulk_action"]')?.remove();
    const action = document.createElement('input');
    Object.assign(action, { type: 'hidden', name: 'bulk_action', value: button.value });
    form.append(action);
    form.submit();
});

document.addEventListener('live-filter:updated', () => document.querySelectorAll('form[data-select-rows]').forEach(update));
