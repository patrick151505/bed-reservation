import './bootstrap';
import TomSelect from 'tom-select';
import { initQuotationForm } from './quotation-form';
import { initAutoLock } from './auto-lock';

// Searchable dropdowns: add data-searchable to any <select>. The original select keeps
// its value and still fires "change", so existing listeners keep working.
document.querySelectorAll('select[data-searchable]').forEach((select) => {
    new TomSelect(select, {
        create: false,
        allowEmptyOption: false,
        maxOptions: null,
        placeholder: select.dataset.placeholder ?? 'Search…',
        searchField: ['text'],
        render: {
            no_results: (data, escape) => `<div class="no-results">No match for "${escape(data.input)}"</div>`,
        },
    });
});

const quoteForm = document.querySelector('[data-quote-form]');
if (quoteForm) initQuotationForm(quoteForm.closest('form'));

// Mobile sidebar toggle
const sidebar = document.querySelector('[data-sidebar]');
const backdrop = document.querySelector('[data-sidebar-backdrop]');

function setSidebar(open) {
    sidebar?.classList.toggle('-translate-x-full', !open);
    backdrop?.classList.toggle('hidden', !open);
}

document.querySelector('[data-sidebar-toggle]')?.addEventListener('click', () => setSidebar(true));
backdrop?.addEventListener('click', () => setSidebar(false));

// Boxed (default) ⇄ fullscreen layout, remembered per browser
document.querySelector('[data-layout-toggle]')?.addEventListener('click', () => {
    const full = document.documentElement.classList.toggle('layout-full');
    localStorage.setItem('layout', full ? 'full' : 'boxed');
});

// Light (default) ⇄ dark mode, remembered per browser
document.querySelector('[data-theme-toggle]')?.addEventListener('click', () => {
    const dark = document.documentElement.classList.toggle('dark');
    localStorage.setItem('theme', dark ? 'dark' : 'light');
});

// Show / hide password
document.querySelectorAll('[data-toggle-password]').forEach((button) => {
    button.addEventListener('click', () => {
        const input = document.getElementById(button.dataset.togglePassword);
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        button.classList.toggle('text-[#9b7fe0]', show);
    });
});

// 6-digit PIN boxes: one digit per box, moves forward/back, accepts paste, fills the hidden input.
document.querySelectorAll('[data-pin-input]').forEach((group) => {
    const boxes = [...group.querySelectorAll('[data-pin-digit]')];
    const hidden = group.querySelector('[data-pin-value]');
    const sync = () => {
        hidden.value = boxes.map((b) => b.value).join('');
        if (group.hasAttribute('data-autosubmit') && /^\d{6}$/.test(hidden.value)) {
            group.closest('form')?.requestSubmit();
        }
    };
    const fill = (from, digits) => {
        digits.slice(0, boxes.length - from).forEach((d, i) => { boxes[from + i].value = d; });
        boxes[Math.min(from + digits.length, boxes.length - 1)].focus();
        sync();
    };

    boxes.forEach((box, i) => {
        box.addEventListener('input', () => {
            const digits = box.value.replace(/\D/g, '').split('');
            box.value = '';
            if (digits.length) fill(i, digits); else sync();
        });
        box.addEventListener('keydown', (e) => {
            if (e.key === 'Backspace' && !box.value && i > 0) {
                boxes[i - 1].value = '';
                boxes[i - 1].focus();
                sync();
                e.preventDefault();
            } else if (e.key === 'ArrowLeft' && i > 0) {
                boxes[i - 1].focus();
            } else if (e.key === 'ArrowRight' && i < boxes.length - 1) {
                boxes[i + 1].focus();
            }
        });
        box.addEventListener('paste', (e) => {
            e.preventDefault();
            fill(i, (e.clipboardData?.getData('text') ?? '').replace(/\D/g, '').split(''));
        });
        box.addEventListener('focus', () => box.select());
    });
});

// Table row actions: hovering the row shows them; the "⋯" button keeps them shown until it is clicked
// again, another row's "⋯" is clicked, the user clicks elsewhere, or presses Escape.
const closeRowActions = (except = null) => {
    document.querySelectorAll('[data-row-actions][data-open]').forEach((box) => {
        if (box === except) return;
        delete box.dataset.open;
        box.querySelector('[data-row-actions-toggle]')?.setAttribute('aria-expanded', 'false');
    });
};
document.addEventListener('click', (event) => {
    const toggle = event.target.closest('[data-row-actions-toggle]');
    if (!toggle) {
        if (!event.target.closest('[data-row-actions]')) closeRowActions();
        return;
    }
    const box = toggle.closest('[data-row-actions]');
    const open = !('open' in box.dataset);
    closeRowActions(box);
    if (open) box.dataset.open = ''; else delete box.dataset.open;
    toggle.setAttribute('aria-expanded', String(open));
});
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') closeRowActions();
});

// Repeatable client address rows
document.querySelectorAll('[data-address-list]').forEach((list) => {
    const rows = list.querySelector('[data-address-rows]');
    const empty = list.querySelector('[data-address-empty]');
    const template = list.querySelector('[data-address-template]');
    let counter = 0;

    const refresh = () => {
        const all = rows.querySelectorAll('[data-address-row]');
        empty.classList.toggle('hidden', all.length > 0);
        // Keep exactly one default selected when rows exist.
        if (all.length && !rows.querySelector('input[name="default_address"]:checked')) {
            all[0].querySelector('input[name="default_address"]').checked = true;
        }
    };

    list.querySelector('[data-add-address]').addEventListener('click', () => {
        const key = `new${Date.now()}${counter++}`;
        rows.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__KEY__', key));
        refresh();
        rows.lastElementChild.querySelector('input[name$="[label]"]').focus();
    });

    rows.addEventListener('click', (event) => {
        const button = event.target.closest('[data-remove-address]');
        if (!button) return;
        button.closest('[data-address-row]').remove();
        refresh();
    });

    refresh();
});

// List filters: show custom date inputs only for "Custom range"; "Clear" unticks checkboxes
document.querySelectorAll('[data-filter-form]').forEach((form) => {
    const custom = form.querySelector('[data-custom-range]');
    form.querySelectorAll('[data-date-preset]').forEach((radio) =>
        radio.addEventListener('change', () => custom?.classList.toggle('hidden', radio.value !== 'custom' || !radio.checked)));

    form.querySelectorAll('[data-uncheck]').forEach((button) =>
        button.addEventListener('click', () =>
            form.querySelectorAll(`input[name="${button.dataset.uncheck}"]`).forEach((box) => (box.checked = false))));

    // Don't send empty custom dates when another preset is chosen.
    form.addEventListener('submit', () => {
        if (form.querySelector('[data-date-preset]:checked')?.value !== 'custom') {
            form.querySelectorAll('[data-custom-range] input').forEach((input) => (input.disabled = true));
        }
    });
});

// Close the user dropdown when clicking outside of it
document.addEventListener('click', (event) => {
    document.querySelectorAll('details[open]:not([data-keep-open])').forEach((details) => {
        if (!details.contains(event.target)) details.removeAttribute('open');
    });
});

// Show / hide a panel: <button data-toggle="#panel-id">
document.querySelectorAll('[data-toggle]').forEach((button) =>
    button.addEventListener('click', () => {
        const panel = document.querySelector(button.dataset.toggle);
        if (!panel) return;
        panel.classList.toggle('hidden');
        if (!panel.classList.contains('hidden')) {
            panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            panel.querySelector('input:not([type=hidden]):not([type=file])')?.focus({ preventScroll: true });
        }
    }));

// File pickers: list the chosen file names under the drop zone
document.querySelectorAll('[data-file-input]').forEach((input) =>
    input.addEventListener('change', () => {
        const label = input.closest('label')?.querySelector('[data-file-names]');
        if (!label) return;
        const names = [...input.files].map((file) => file.name);
        label.textContent = names.length ? names.join(', ') : 'PDF or image · max 10 MB';
        label.classList.toggle('text-ink', names.length > 0);
    }));

// Availability calendar: click a day to see which quotations hold the beds
document.querySelectorAll('[data-availability]').forEach((root) => {
    const panel = root.querySelector('[data-day-panel]');
    if (!panel) return;

    const entries = JSON.parse(root.querySelector('[data-availability-entries]').textContent || '{}');
    const { createUrl } = JSON.parse(root.querySelector('[data-availability-config]').textContent);
    const kinds = {
        booked: ['Booked', 'bg-brand/15 text-brand-dark dark:text-brand'],
        buffer: ['Buffer', 'bg-peach/25 text-amber-600 dark:text-peach'],
        overdue: ['Overdue return', 'bg-coral/15 text-coral'],
        pending: ['Open quote', 'bg-lavender/15 text-indigo dark:text-lavender'],
    };
    const escape = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
    const number = (value) => Number(value).toLocaleString();
    const chip = (text, classes) => `<span class="rounded-full px-2.5 py-1 font-medium ${classes}">${text}</span>`;
    let active = null;

    const close = () => {
        panel.classList.add('hidden');
        active?.classList.remove('ring-2', 'ring-brand');
        active = null;
    };

    root.querySelectorAll('[data-cell]').forEach((cell) =>
        cell.addEventListener('click', () => {
            if (active === cell) return close();
            active?.classList.remove('ring-2', 'ring-brand');
            active = cell;
            cell.classList.add('ring-2', 'ring-brand');

            const d = cell.dataset;
            const free = Number(d.free);
            panel.querySelector('[data-day-title]').textContent = `${d.productName} · ${d.dateLabel}`;
            panel.querySelector('[data-day-stats]').innerHTML = [
                chip(free < 0 ? `Overbooked by ${number(-free)}` : `${number(free)} free of ${number(d.rentable)}`,
                    free <= 0 ? 'bg-coral/15 text-coral' : 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-300'),
                Number(d.booked) ? chip(`${number(d.booked)} booked`, kinds.booked[1]) : '',
                Number(d.buffer) ? chip(`${number(d.buffer)} in buffer`, kinds.buffer[1]) : '',
                Number(d.overdue) ? chip(`${number(d.overdue)} overdue, not returned`, kinds.overdue[1]) : '',
                Number(d.pending) ? chip(`${number(d.pending)} in open quotes`, kinds.pending[1]) : '',
            ].join('');

            const rows = (entries[d.product]?.[d.date] ?? [])
                .sort((a, b) => Object.keys(kinds).indexOf(a.kind) - Object.keys(kinds).indexOf(b.kind));
            panel.querySelector('[data-day-list]').innerHTML = rows.length
                ? rows.map((row) => `
                    <li class="flex flex-wrap items-center gap-3 rounded-xl bg-surface px-4 py-3">
                        ${chip(kinds[row.kind][0], kinds[row.kind][1] + ' text-xs')}
                        <a href="${escape(row.url)}" class="font-mono text-sm font-medium hover:text-brand-dark">${escape(row.quote_no)}</a>
                        <span class="min-w-0 flex-1 truncate text-sm">${escape(row.client)}</span>
                        <span class="text-xs text-muted">${escape(row.dates)}</span>
                        <span class="w-20 text-right text-sm font-semibold">${number(row.qty)} ${row.qty === 1 ? 'bed' : 'beds'}</span>
                    </li>`).join('')
                : '<li class="rounded-xl bg-surface px-4 py-6 text-center text-sm text-muted">No bookings or open quotes on this day. All beds are free.</li>';

            const quoteLink = panel.querySelector('[data-day-quote]');
            if (quoteLink) quoteLink.href = `${createUrl}?start=${d.date}&end=${d.date}`;
            panel.classList.remove('hidden');
            panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }));

    panel.querySelector('[data-day-close]').addEventListener('click', close);

    // Phones: a date strip and one card per bed type for the chosen date. Uses the (hidden) table cells,
    // so tapping a card opens the same day details as clicking the cell on a computer.
    const mobile = root.querySelector('[data-mobile-availability]');
    if (!mobile) return;
    const list = mobile.querySelector('[data-mobile-list]');
    const title = mobile.querySelector('[data-mobile-title]');
    const dayButtons = [...mobile.querySelectorAll('[data-mobile-day]')];

    const tone = (free, rentable, used) => {
        if (free <= 0) return { bar: 'bg-coral', text: 'text-coral', badge: 'bg-coral/15 text-coral' };
        if (rentable > 0 && free / rentable < 0.2) return { bar: 'bg-peach', text: 'text-amber-600 dark:text-peach', badge: 'bg-peach/25 text-amber-600 dark:text-peach' };
        if (used > 0) return { bar: 'bg-brand', text: 'text-ink', badge: 'bg-brand/10 text-brand-dark dark:text-brand' };
        return { bar: 'bg-emerald-400', text: 'text-ink', badge: 'bg-emerald-50 text-emerald-600 dark:bg-emerald-500/15 dark:text-emerald-300' };
    };

    const showDay = (date) => {
        close();
        dayButtons.forEach((b) => b.toggleAttribute('data-selected', b.dataset.mobileDay === date));
        const selected = dayButtons.find((b) => b.dataset.mobileDay === date);
        title.textContent = selected?.dataset.label ?? '';
        if (selected) { // centre it in the strip without scrolling the page
            const strip = selected.parentElement;
            strip.scrollTo({ left: selected.offsetLeft - strip.offsetLeft - (strip.clientWidth - selected.clientWidth) / 2, behavior: 'smooth' });
        }

        const cells = [...root.querySelectorAll(`[data-cell][data-date="${date}"]`)];
        list.innerHTML = cells.map((cell) => {
            const d = cell.dataset;
            const free = Number(d.free);
            const rentable = Number(d.rentable);
            const used = Number(d.booked) + Number(d.buffer) + Number(d.overdue);
            const t = tone(free, rentable, used);
            const pct = rentable > 0 ? Math.min(100, Math.round((used / rentable) * 100)) : 100;
            const details = [
                Number(d.booked) ? `${number(d.booked)} booked` : '',
                Number(d.buffer) ? `${number(d.buffer)} in buffer` : '',
                Number(d.overdue) ? `<span class="text-coral">${number(d.overdue)} overdue</span>` : '',
                Number(d.pending) ? `<span class="text-indigo dark:text-lavender">${number(d.pending)} quoted</span>` : '',
            ].filter(Boolean).join(' · ');

            return `
                <button type="button" data-mobile-card="${escape(d.product)}"
                        class="block w-full rounded-2xl border border-line bg-surface p-4 text-left transition active:scale-[0.99]">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate font-medium">${escape(d.productName)}</p>
                            <p class="text-xs text-muted">of ${number(rentable)} rentable</p>
                        </div>
                        <div class="shrink-0 rounded-xl px-3 py-1.5 text-right ${t.badge}">
                            <span class="block text-xl font-semibold leading-none tabular-nums">${free < 0 ? free : number(free)}</span>
                            <span class="text-[10px] font-medium uppercase tracking-wide">${free < 0 ? 'overbooked' : 'free'}</span>
                        </div>
                    </div>
                    <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-panel">
                        <div class="h-full rounded-full ${t.bar}" style="width: ${pct}%"></div>
                    </div>
                    <p class="mt-2 text-xs text-muted">${details || 'All beds free'}</p>
                </button>`;
        }).join('') || '<p class="rounded-2xl bg-panel px-4 py-6 text-center text-sm text-muted">No bed types.</p>';

        list.querySelectorAll('[data-mobile-card]').forEach((card) => card.addEventListener('click', () => {
            root.querySelector(`[data-cell][data-product="${card.dataset.mobileCard}"][data-date="${date}"]`)?.click();
            panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }));
    };

    dayButtons.forEach((b) => b.addEventListener('click', () => showDay(b.dataset.mobileDay)));
    showDay((dayButtons.find((b) => b.hasAttribute('data-selected')) ?? dayButtons[0])?.dataset.mobileDay);
});

// Stock adjustment: "Move to another warehouse" shows the destination picker
document.querySelectorAll('[data-adjust-type]').forEach((select) => {
    const form = select.closest('form');
    const target = form.querySelector('[data-transfer-only]');
    const fromLabel = form.querySelector('[data-from-label]');
    const sync = () => {
        const transfer = select.value === 'transfer';
        target?.classList.toggle('hidden', !transfer);
        target?.querySelector('select')?.toggleAttribute('disabled', !transfer);
        if (fromLabel) fromLabel.textContent = transfer ? 'Move from' : 'Warehouse';
    };
    select.addEventListener('change', sync);
    sync();
});

// Chart tooltips: any [data-tip] inside a [data-chart] ("Title|line|line"), plus the crosshair on area charts
(() => {
    const charts = document.querySelectorAll('[data-chart]');
    if (!charts.length) return;

    const tip = document.createElement('div');
    tip.className = 'viz-tip hidden';
    tip.setAttribute('role', 'tooltip');
    document.body.appendChild(tip);

    const place = (x, y) => {
        const { width, height } = tip.getBoundingClientRect();
        const left = Math.min(window.innerWidth - width - 8, x + 14);
        const top = y - height - 12 < 8 ? y + 16 : y - height - 12;
        tip.style.left = `${Math.max(8, left)}px`;
        tip.style.top = `${top}px`;
    };

    const show = (target, x, y) => {
        const [title, ...lines] = target.dataset.tip.split('|');
        tip.replaceChildren();
        const strong = document.createElement('p');
        strong.className = 'font-semibold';
        strong.textContent = title;
        tip.append(strong, ...lines.map((line) => Object.assign(document.createElement('p'), { textContent: line, className: 'text-muted' })));
        tip.classList.remove('hidden');
        place(x, y);

        const svg = target.closest('svg');
        if (svg && target.dataset.cx) {
            const hair = svg.querySelector('[data-crosshair]');
            const dot = svg.querySelector('[data-dot]');
            hair?.setAttribute('x1', target.dataset.cx);
            hair?.setAttribute('x2', target.dataset.cx);
            dot?.setAttribute('cx', target.dataset.cx);
            dot?.setAttribute('cy', target.dataset.cy);
            hair?.classList.remove('hidden');
            dot?.classList.remove('hidden');
        }
    };

    const hide = (target) => {
        tip.classList.add('hidden');
        const svg = target.closest('svg');
        svg?.querySelector('[data-crosshair]')?.classList.add('hidden');
        svg?.querySelector('[data-dot]')?.classList.add('hidden');
    };

    charts.forEach((chart) => chart.querySelectorAll('[data-tip]').forEach((el) => {
        el.addEventListener('mouseenter', (e) => show(el, e.clientX, e.clientY));
        el.addEventListener('mousemove', (e) => place(e.clientX, e.clientY));
        el.addEventListener('mouseleave', () => hide(el));
        el.addEventListener('focus', () => {
            const r = el.getBoundingClientRect();
            show(el, r.left + r.width / 2, r.top);
        });
        el.addEventListener('blur', () => hide(el));
    }));
})();

// Pricing tier colour: preset swatches or a custom colour, with a live tag preview
document.querySelectorAll('[data-color-picker]').forEach((picker) => {
    const form = picker.closest('form');
    const custom = picker.querySelector('[data-custom-color]');
    const customRadio = picker.querySelector('[data-custom-radio]');
    const preview = picker.querySelector('[data-color-preview]');
    const previewName = picker.querySelector('[data-color-preview-name]');
    const nameInput = form?.querySelector('input[name="name"]');
    const presets = { gray: '#9ca3af', amber: '#f59e0b', purple: '#6366f1', cyan: '#22b8cf', red: '#ff7b8a', green: '#10b981' };

    const paint = () => {
        const chosen = picker.querySelector('input[name="color"]:checked')?.value;
        const hex = chosen === 'custom' ? custom.value : presets[chosen] ?? presets.gray;
        preview.style.background = `color-mix(in srgb, ${hex} 16%, transparent)`;
        preview.style.color = `color-mix(in srgb, ${hex} 70%, var(--color-ink))`;
    };

    picker.querySelectorAll('input[name="color"]').forEach((radio) => radio.addEventListener('change', paint));
    custom.addEventListener('input', () => { customRadio.checked = true; paint(); });
    custom.addEventListener('click', () => { customRadio.checked = true; paint(); });
    nameInput?.addEventListener('input', () => (previewName.textContent = nameInput.value || 'Tier name'));
    paint();
});

// Pagination shortcuts: ← / → go to the previous / next page (not while typing in a field)
document.addEventListener('keydown', (event) => {
    if (event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
    if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
    const el = document.activeElement;
    if (el && (el.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName))) return;
    if (el?.closest('[data-chart]')) return; // chart tooltips use the keyboard too

    const nav = document.querySelector('[data-pagination]');
    const url = event.key === 'ArrowLeft' ? nav?.dataset.prev : nav?.dataset.next;
    if (url) window.location.href = url;
});

// Modals: close with the × / backdrop / button, or Esc
document.querySelectorAll('[data-modal]').forEach((modal) => {
    const close = () => modal.remove();
    modal.querySelectorAll('[data-modal-close]').forEach((el) => el.addEventListener('click', close));
    document.addEventListener('keydown', (event) => event.key === 'Escape' && close());
});

// Profile photo: preview the chosen image before saving
document.querySelectorAll('[data-avatar-form]').forEach((form) => {
    const input = form.querySelector('[data-avatar-input]');
    const preview = form.querySelector('[data-avatar-new]');
    input?.addEventListener('change', () => {
        const file = input.files[0];
        if (!file) return;
        preview.src = URL.createObjectURL(file);
        preview.classList.remove('hidden');
    });
});

// Record payment: the amount can't go over the chosen booking's balance; "Full balance" fills it in
document.querySelectorAll('[data-payment-form]').forEach((form) => {
    const select = form.querySelector('[data-payment-booking]');
    const amount = form.querySelector('[data-payment-amount]');
    const full = form.querySelector('[data-payment-full]');
    const money = (n) => (window.APP_CURRENCY ?? '₱') + Number(n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const balance = () => (select ? select.selectedOptions[0]?.dataset.balance : amount.max) ?? '';
    const sync = () => {
        amount.max = balance();
        if (full) full.textContent = `Full balance (${money(balance())})`;
    };
    select?.addEventListener('change', sync);
    full?.addEventListener('click', () => { amount.value = balance(); amount.focus(); });
    if (select) sync();
});

// Stop double submits (e.g. a payment saved twice by a double-click): once a POST form is really
// submitting, its buttons are disabled. Runs after inline "return confirm()" handlers, so a
// cancelled confirm leaves the form usable. The server still validates everything.
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (event.defaultPrevented || form.method?.toLowerCase() !== 'post' || form.target === '_blank') return;
    if (form.dataset.submitting) { event.preventDefault(); return; }
    form.dataset.submitting = '1';
    // Disable after the browser has read the clicked button's name/value.
    setTimeout(() => form.querySelectorAll('button[type=submit], button:not([type]), input[type=submit]').forEach((b) => {
        b.disabled = true;
        b.classList.add('opacity-60', 'cursor-wait');
    }), 0);
    // If the page is restored from the back/forward cache, allow submitting again.
    window.addEventListener('pageshow', () => {
        delete form.dataset.submitting;
        form.querySelectorAll('button, input[type=submit]').forEach((b) => { b.disabled = false; b.classList.remove('opacity-60', 'cursor-wait'); });
    }, { once: true });
});

// Report filters: picking a preset submits at once; typing a custom date switches the preset to "Custom".
document.querySelectorAll('[data-report-filters]').forEach((form) => {
    const preset = form.querySelector('[name="range"]');
    const dates = form.querySelectorAll('input[type="date"]');
    preset?.addEventListener('change', () => {
        if (preset.value === 'custom') {
            dates[0]?.focus();
            return;
        }
        dates.forEach((input) => { input.value = ''; input.disabled = true; });
        form.requestSubmit();
    });
    dates.forEach((input) => input.addEventListener('change', () => { if (preset) preset.value = 'custom'; }));
    form.querySelectorAll('select[data-auto-submit]').forEach((s) => s.addEventListener('change', () => form.requestSubmit()));
});
document.querySelectorAll('[data-print]').forEach((btn) => btn.addEventListener('click', () => window.print()));

// "New" marks on What's New until this browser has opened the notes for the current version.
(() => {
    const version = document.body.dataset.appVersion;
    if (!version) return;
    if (document.querySelector('[data-changelog]')) localStorage.setItem('seenVersion', version);
    if (localStorage.getItem('seenVersion') !== version) {
        document.querySelectorAll('[data-new-version-dot]').forEach((dot) => dot.classList.remove('hidden'));
    }
})();

// Users: "Generate password" fills both fields with a strong random password and shows it once to copy.
document.querySelectorAll('[data-generate-password]').forEach((btn) => btn.addEventListener('click', () => {
    const form = btn.closest('form');
    const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    const bytes = crypto.getRandomValues(new Uint32Array(12));
    let pass = Array.from(bytes, (n) => chars[n % chars.length]).join('');
    if (!/\d/.test(pass)) pass = pass.slice(0, -1) + (bytes[0] % 8 + 2);
    if (!/[a-z]/i.test(pass)) pass = 'k' + pass.slice(1);
    form.querySelectorAll('[data-password-field]').forEach((input) => { input.value = pass; });
    form.querySelector('[data-generated-value]').textContent = pass;
    form.querySelector('[data-generated-note]').classList.remove('hidden');
}));

// Phone tables: copy each column's header text onto its cells (shown as a label when rows stack)
const labelTable = (table) => {
    const names = [];
    table.querySelectorAll(':scope > thead > tr:first-child > th').forEach((th) => {
        const name = th.textContent.replace(/\s+/g, ' ').trim();
        for (let i = 0; i < (th.colSpan || 1); i++) names.push(name);
    });
    if (!names.length) return;
    table.querySelectorAll(':scope > tbody > tr, :scope > tfoot > tr').forEach((tr) => {
        let col = 0;
        [...tr.children].forEach((td) => {
            const name = (td.colSpan || 1) === 1 ? names[col] : '';
            if (name && !td.hasAttribute('data-label')) td.setAttribute('data-label', name);
            col += td.colSpan || 1;
        });
    });
};
document.querySelectorAll('table.table:not(.table-scroll)').forEach((table) => {
    labelTable(table);
    new MutationObserver(() => labelTable(table)).observe(table, { childList: true, subtree: true });
});

// Scrolling tab bars: bring the current tab into view on phones
document.querySelectorAll('.scroll-tabs').forEach((bar) => {
    const current = bar.querySelector('[aria-current="page"]');
    if (current && bar.scrollWidth > bar.clientWidth) {
        bar.scrollLeft = current.offsetLeft - (bar.clientWidth - current.offsetWidth) / 2;
    }
});

// Copy buttons: data-copy="#field" copies that input/textarea's text (works on plain http too)
document.querySelectorAll('[data-copy]').forEach((btn) => btn.addEventListener('click', async () => {
    const field = document.querySelector(btn.dataset.copy);
    if (!field) return;
    const text = field.value ?? field.textContent;
    let ok = false;
    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(text);
            ok = true;
        }
    } catch { /* fall back below */ }
    if (!ok) {
        field.focus();
        field.select?.();
        try { ok = document.execCommand('copy'); } catch { ok = false; }
    }
    const label = btn.querySelector('[data-copy-label]') ?? btn;
    const before = label.dataset.original ?? label.textContent;
    label.dataset.original = before;
    label.textContent = ok ? 'Copied!' : 'Press Ctrl+C to copy';
    clearTimeout(btn._copyTimer);
    btn._copyTimer = setTimeout(() => { label.textContent = before; }, 2000);
}));

// Backups: show progress and stop double clicks while "Back up now" runs
document.querySelector('[data-backup-now]')?.addEventListener('submit', (e) => {
    const button = e.currentTarget.querySelector('button');
    button.disabled = true;
    button.classList.add('opacity-70');
    button.querySelector('span').textContent = 'Backing up…';
});

// Tabs: <div data-tabs data-default-tab="x"> with [data-tab] buttons and [data-tab-panel] sections.
// The open tab is kept in the address (#tab-x) so reload / back keeps it. [data-show-tab="x"] anywhere switches tab.
document.querySelectorAll('[data-tabs]').forEach((root) => {
    const buttons = [...root.querySelectorAll('[data-tab]')];
    const panels = [...root.querySelectorAll('[data-tab-panel]')];
    const show = (name, remember = true) => {
        if (!panels.some((p) => p.dataset.tabPanel === name)) return false;
        buttons.forEach((b) => b.setAttribute('aria-selected', String(b.dataset.tab === name)));
        panels.forEach((p) => p.classList.toggle('hidden', p.dataset.tabPanel !== name));
        if (remember) history.replaceState(null, '', '#tab-' + name);
        return true;
    };
    buttons.forEach((b) => b.addEventListener('click', () => show(b.dataset.tab)));
    document.querySelectorAll('[data-show-tab]').forEach((el) => el.addEventListener('click', () => {
        show(el.dataset.showTab);
        if (!el.dataset.toggle) root.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }, true)); // capture: switch tab before a data-toggle panel opens inside it
    const fromHash = location.hash.startsWith('#tab-') ? location.hash.slice(5) : null;
    if (fromHash) show(fromHash, false);
});

const autoLock = document.querySelector('[data-auto-lock]');
if (autoLock) initAutoLock(autoLock);
