// Quotation create/edit form: dynamic bed & add-on lines, client pricing, live availability and totals.
// The server recalculates everything on save; this is only for instant feedback.

export function initQuotationForm(root) {
    const config = JSON.parse(document.getElementById('quote-config').textContent);
    const $ = (sel, el = root) => el.querySelector(sel);
    const $$ = (sel, el = root) => [...el.querySelectorAll(sel)];

    const money = (n) => config.currency + (Number(n) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

    const productById = Object.fromEntries(config.products.map((p) => [p.id, p]));
    const catalogById = Object.fromEntries(config.catalog.map((a) => [a.id, a]));

    let prices = {};        // product_id -> {price, source, tier_price}
    let availability = {};  // product_id -> {available, rentable, booked}
    let addresses = [];     // selected client's saved addresses
    let counter = 0;
    let firstClientLoad = true;

    const els = {
        client: $('[data-client]'),
        tier: $('[data-client-tier]'),
        addressCards: $('[data-address-cards]'),
        addressHint: $('[data-address-hint]'),
        newAddress: $('[data-new-address]'),
        addressText: $('[data-address-text]'),
        saveAddress: $('[data-save-address]'),
        saveAddressToggle: $('[data-save-address-toggle]'),
        saveAddressFields: $('[data-save-address-fields]'),
        start: $('[data-start]'),
        end: $('[data-end]'),
        days: $('[data-days]'),
        items: $('[data-items]'),
        itemsEmpty: $('[data-items-empty]'),
        addons: $('[data-addons]'),
        addonsEmpty: $('[data-addons-empty]'),
        discount: $('[data-discount]'),
        tax: $('[data-tax]'),
        shortBanner: $('[data-short-banner]'),
        paymentTerms: $('[data-payment-terms]'),
        terms: $('[data-terms]'),
    };

    const inputClass = 'w-full rounded-lg border border-line bg-surface px-3 py-2 text-sm outline-none focus:border-brand focus:ring-4 focus:ring-brand/15';
    const sourceLabels = { special: 'Special price', tier: 'Tier price', base: 'Base price', manual: 'Manual' };

    // ---------- helpers ----------
    function days() {
        const s = new Date(els.start.value);
        const e = new Date(els.end.value);
        if (isNaN(s) || isNaN(e) || e < s) return 0;
        return Math.round((e - s) / 86400000) + 1;
    }

    function defaultPrice(productId) {
        return prices[productId]?.price ?? productById[productId]?.base_price ?? 0;
    }

    // ---------- bed lines ----------
    function addItem(data = {}) {
        const i = counter++;
        const options = config.products.map((p) =>
            `<option value="${p.id}" ${String(p.id) === String(data.product_id) ? 'selected' : ''}>${esc(p.name)} (${esc(p.sku)})</option>`).join('');

        els.items.insertAdjacentHTML('beforeend', `
            <tr data-item ${data.manual ? 'data-manual="1"' : ''}>
                <td><select name="items[${i}][product_id]" data-product required class="${inputClass} min-w-48">
                    <option value="">— Select —</option>${options}</select></td>
                <td><input type="number" name="items[${i}][quantity]" data-qty min="1" required value="${esc(data.quantity ?? 1)}" class="${inputClass} min-w-20"></td>
                <td>
                    <input type="number" name="items[${i}][unit_price]" data-price min="0" step="0.01" value="${esc(data.unit_price ?? '')}" class="${inputClass} min-w-28">
                    <span data-source class="mt-1 block text-[11px] text-muted"></span>
                </td>
                <td data-avail class="text-xs text-muted">—</td>
                <td data-line class="whitespace-nowrap text-right font-medium">—</td>
                <td><button type="button" data-remove class="text-lg leading-none text-muted hover:text-coral" aria-label="Remove">&times;</button></td>
            </tr>`);

        const row = els.items.lastElementChild;
        if (data.product_id && (data.unit_price === undefined || data.unit_price === '' || data.unit_price === null)) {
            applyPrice(row);
        }
        return row;
    }

    function applyPrice(row, force = false) {
        const pid = $('[data-product]', row).value;
        const input = $('[data-price]', row);
        if (!pid) return;
        if (force || !row.dataset.manual) {
            input.value = Number(defaultPrice(pid)).toFixed(2);
            delete row.dataset.manual;
        }
        updateSource(row);
    }

    function updateSource(row) {
        const pid = $('[data-product]', row).value;
        const label = $('[data-source]', row);
        if (!pid) return (label.textContent = '');
        if (row.dataset.manual) {
            label.innerHTML = `Manual · <button type="button" data-reset-price class="text-brand-dark hover:underline">reset</button>`;
        } else {
            label.textContent = sourceLabels[prices[pid]?.source ?? 'base'];
        }
    }

    // ---------- add-on lines ----------
    function addAddon(data = {}) {
        const i = counter++;
        const options = config.catalog.map((a) =>
            `<option value="${a.id}" ${String(a.id) === String(data.addon_id) ? 'selected' : ''}>${esc(a.name)}</option>`).join('');
        const charge = data.charge_type ?? 'flat';

        els.addons.insertAdjacentHTML('beforeend', `
            <tr data-addon>
                <td class="space-y-2">
                    <select name="addons[${i}][addon_id]" data-addon-select class="${inputClass}">
                        <option value="">Custom fee…</option>${options}</select>
                    <input name="addons[${i}][name]" data-addon-name required maxlength="100" placeholder="Fee name" value="${esc(data.name ?? '')}" class="${inputClass}">
                </td>
                <td><select name="addons[${i}][charge_type]" data-charge class="${inputClass}">
                    <option value="flat" ${charge === 'flat' ? 'selected' : ''}>Per booking</option>
                    <option value="per_day" ${charge === 'per_day' ? 'selected' : ''}>Per day</option>
                </select></td>
                <td><input type="number" name="addons[${i}][quantity]" data-qty min="1" required value="${esc(data.quantity ?? 1)}" class="${inputClass} min-w-20"></td>
                <td><input type="number" name="addons[${i}][unit_price]" data-price min="0" step="0.01" required value="${esc(data.unit_price ?? '')}" class="${inputClass} min-w-28"></td>
                <td data-line class="whitespace-nowrap text-right font-medium">—</td>
                <td><button type="button" data-remove class="text-lg leading-none text-muted hover:text-coral" aria-label="Remove">&times;</button></td>
            </tr>`);
        return els.addons.lastElementChild;
    }

    function pickCatalog(row) {
        const addon = catalogById[$('[data-addon-select]', row).value];
        if (!addon) return;
        $('[data-addon-name]', row).value = addon.name;
        $('[data-charge]', row).value = addon.charge_type;
        $('[data-price]', row).value = addon.price.toFixed(2);
    }

    // ---------- totals ----------
    function recalc() {
        const d = days();
        els.days.textContent = d ? `${d} day${d > 1 ? 's' : ''}` : 'invalid dates';

        let items = 0;
        let anyShort = false;
        $$('[data-item]', els.items).forEach((row) => {
            const pid = $('[data-product]', row).value;
            const qty = parseInt($('[data-qty]', row).value) || 0;
            const price = parseFloat($('[data-price]', row).value) || 0;
            const line = qty * price * d;
            items += line;
            $('[data-line]', row).textContent = pid ? money(line) : '—';

            const cell = $('[data-avail]', row);
            const a = availability[pid];
            if (!pid || !a) {
                cell.innerHTML = pid ? '<span class="text-muted">checking…</span>' : '—';
            } else if (qty > a.available) {
                anyShort = true;
                cell.innerHTML = `<span class="font-semibold text-coral">Short by ${qty - a.available}</span><br><span class="text-muted">${a.available} of ${a.rentable} free</span>`;
            } else {
                cell.innerHTML = `<span class="font-medium text-emerald-600 dark:text-emerald-400">${a.available} free</span><span class="text-muted"> of ${a.rentable}</span>`;
            }
        });

        let addons = 0;
        $$('[data-addon]', els.addons).forEach((row) => {
            const qty = parseInt($('[data-qty]', row).value) || 0;
            const price = parseFloat($('[data-price]', row).value) || 0;
            const perDay = $('[data-charge]', row).value === 'per_day';
            const line = qty * price * (perDay ? d : 1);
            addons += line;
            $('[data-line]', row).textContent = money(line);
        });

        const discount = Math.min(parseFloat(els.discount.value) || 0, items + addons);
        const taxable = items + addons - discount;
        const tax = taxable * (parseFloat(els.tax.value) || 0) / 100;

        $('[data-sum-items]').textContent = money(items);
        $('[data-sum-addons]').textContent = money(addons);
        $('[data-sum-discount]').textContent = discount ? '− ' + money(discount) : money(0);
        $('[data-sum-tax]').textContent = money(tax);
        $('[data-sum-total]').textContent = money(taxable + tax);

        els.itemsEmpty.classList.toggle('hidden', els.items.children.length > 0);
        els.addonsEmpty.classList.toggle('hidden', els.addons.children.length > 0);
        els.shortBanner.classList.toggle('hidden', !anyShort);
        els.shortBanner.classList.toggle('flex', anyShort);
    }

    // ---------- server lookups ----------
    let availTimer;
    function refreshAvailability() {
        clearTimeout(availTimer);
        availTimer = setTimeout(async () => {
            const ids = [...new Set($$('[data-product]', els.items).map((s) => s.value).filter(Boolean))];
            if (!ids.length || !days()) { availability = {}; return recalc(); }

            const params = new URLSearchParams({ start: els.start.value, end: els.end.value });
            ids.forEach((id) => params.append('products[]', id));
            (config.exclude ?? []).forEach((id) => params.append('exclude[]', id));

            try {
                const res = await fetch(`${config.urls.availability}?${params}`, { headers: { Accept: 'application/json' } });
                availability = res.ok ? await res.json() : {};
            } catch { availability = {}; }
            recalc();
        }, 250);
    }

    async function loadClient() {
        const id = els.client.value;
        els.tier.classList.add('hidden');
        addresses = [];
        if (!id) {
            renderAddressCards(null);
            prices = {};
            clientTerms = null;
            termFields().forEach(([field, key]) => updateTermsHint(field, key));
            return refreshPrices();
        }

        const res = await fetch(config.urls.clientData.replace('__ID__', id), { headers: { Accept: 'application/json' } });
        if (!res.ok) return;
        const data = await res.json();
        prices = data.prices;
        addresses = data.addresses;

        if (data.tier) {
            els.tier.textContent = `Pricing tier: ${data.tier}`;
            els.tier.classList.remove('hidden');
        }

        renderAddressCards(pickAddress());

        // Client terms: fill only fields the user hasn't typed in. Typed text is never overwritten.
        clientTerms = { payment_terms: data.payment_terms ?? '', terms: data.terms ?? '' };
        termFields().forEach(([field, key]) => {
            if (firstClientLoad && field.value.trim()) {
                // Existing quotation / form re-shown after an error: keep what's there.
                if (field.value.trim() !== clientTerms[key].trim()) field.dataset.edited = '1';
            } else if (!field.dataset.edited) {
                field.value = clientTerms[key];
            }
            updateTermsHint(field, key);
        });

        refreshPrices();
        firstClientLoad = false;
    }

    // ---------- terms ----------
    let clientTerms = null; // saved terms of the selected client

    function termFields() {
        return [[els.paymentTerms, 'payment_terms'], [els.terms, 'terms']].filter(([field]) => field);
    }

    function updateTermsHint(field, key) {
        const hint = root.querySelector(`[data-terms-hint="${key}"]`);
        if (!hint) return;
        const saved = clientTerms?.[key]?.trim() ?? '';

        if (!clientTerms) {
            hint.textContent = 'Select a client to load their saved terms, or type terms for this quotation.';
        } else if (field.dataset.edited) {
            hint.innerHTML = saved
                ? 'Edited for this quotation · <button type="button" data-use-client-terms="' + key + '" class="font-medium text-brand-dark hover:underline">Use client\'s terms</button>'
                : 'Typed for this quotation (client has no saved terms).';
        } else {
            hint.textContent = saved
                ? "From client's saved terms. You can edit it for this quotation."
                : 'Client has no saved terms. Type terms for this quotation.';
        }
    }

    // ---------- delivery location ----------
    // Which card starts selected: the saved one on edit (unless its text was changed for this quote),
    // a typed address after a validation error, otherwise the client's default address.
    function pickAddress() {
        const typed = els.addressText.value.trim();
        if (firstClientLoad) {
            const kept = addresses.find((a) => String(a.id) === String(config.addressId));
            if (kept && (!typed || typed === kept.address.trim())) return kept.id;
            if (typed) return '';
        }
        return (addresses.find((a) => a.is_default) ?? addresses[0])?.id ?? '';
    }

    function renderAddressCards(selectedId) {
        const card = (value, checked, body) => `
            <label class="flex cursor-pointer gap-3 rounded-xl border border-line p-3.5 text-sm transition hover:border-brand/40 has-[:checked]:border-brand has-[:checked]:bg-brand/5">
                <input type="radio" name="client_address_id" value="${value}" data-address-radio ${checked ? 'checked' : ''} class="mt-0.5 size-4 shrink-0 accent-brand">
                <span class="min-w-0 flex-1">${body}</span>
            </label>`;

        const saved = addresses.map((a) => card(a.id, String(a.id) === String(selectedId), `
            <span class="flex items-center gap-2 font-medium">${esc(a.label)}
                ${a.is_default ? '<span class="rounded-full bg-brand/10 px-2 py-0.5 text-[11px] font-medium text-brand-dark">Default</span>' : ''}</span>
            <span class="mt-1 block whitespace-pre-line text-muted">${esc(a.address)}</span>
            ${a.contact_person || a.phone ? `<span class="mt-1 block text-xs text-muted">${esc([a.contact_person, a.phone].filter(Boolean).join(' · '))}</span>` : ''}
            <a href="https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(a.address)}" target="_blank" rel="noopener"
               class="mt-1.5 inline-block text-xs font-medium text-brand-dark hover:underline">View on map ↗</a>`));

        const other = card('', selectedId === '' || selectedId === null, `
            <span class="block font-medium">+ New address</span>
            <span class="mt-1 block text-muted">Deliver somewhere else${els.client.value ? '; you can save it to the client' : ''}.</span>`);

        els.addressCards.innerHTML = saved.join('') + other;
        els.addressHint.textContent = !els.client.value
            ? 'Select a client to see their saved addresses, or type a new one below.'
            : (addresses.length ? 'Pick one of the client\'s saved addresses, or add a new one.' : 'This client has no saved addresses yet. Type one below and tick "Save" to keep it.');
        onAddressChange();
    }

    function onAddressChange() {
        const id = $('[data-address-radio]:checked')?.value ?? '';
        const found = addresses.find((a) => String(a.id) === id);
        const isNew = !found;

        if (found) {
            els.addressText.value = found.address;
        } else if (els.newAddress.dataset.wasSaved) {
            // Switching from a saved card to "New address": start with an empty box.
            els.addressText.value = '';
        }
        els.newAddress.dataset.wasSaved = found ? '1' : '';
        els.newAddress.classList.toggle('hidden', !isNew);
        // The textarea still posts while hidden, so a saved card also sends its address text.
        els.saveAddressToggle.classList.toggle('hidden', !els.client.value);
        if (!isNew || !els.client.value) els.saveAddress.checked = false;
        els.saveAddressFields.classList.toggle('hidden', !els.saveAddress.checked);
    }

    function refreshPrices() {
        $$('[data-item]', els.items).forEach((row) => {
            const pid = $('[data-product]', row).value;
            if (firstClientLoad && pid && !row.dataset.manual) {
                // Existing lines: keep saved price, mark manual if it differs from today's rule.
                const saved = parseFloat($('[data-price]', row).value);
                if (!isNaN(saved) && Math.abs(saved - defaultPrice(pid)) > 0.004) row.dataset.manual = '1';
            }
            applyPrice(row);
        });
        recalc();
    }

    // ---------- events ----------
    $('[data-add-item]').addEventListener('click', () => { const row = addItem(); $('[data-product]', row).focus(); recalc(); });
    $('[data-add-addon]').addEventListener('click', () => { const row = addAddon(); $('[data-addon-select]', row).focus(); recalc(); });

    els.client.addEventListener('change', loadClient);
    els.addressCards.addEventListener('change', onAddressChange);
    els.saveAddress.addEventListener('change', onAddressChange);
    [els.start, els.end].forEach((el) => el.addEventListener('change', () => { recalc(); refreshAvailability(); }));

    root.addEventListener('click', (e) => {
        if (e.target.closest('[data-remove]')) {
            e.target.closest('tr').remove();
            recalc();
            refreshAvailability();
        }
        const useTerms = e.target.closest('[data-use-client-terms]');
        if (useTerms && clientTerms) {
            const key = useTerms.dataset.useClientTerms;
            const field = key === 'terms' ? els.terms : els.paymentTerms;
            field.value = clientTerms[key];
            delete field.dataset.edited;
            updateTermsHint(field, key);
        }
        if (e.target.closest('[data-reset-price]')) {
            applyPrice(e.target.closest('tr'), true);
            recalc();
        }
    });

    root.addEventListener('change', (e) => {
        const row = e.target.closest('tr');
        if (e.target.matches('[data-product]')) { applyPrice(row, true); refreshAvailability(); }
        if (e.target.matches('[data-addon-select]')) pickCatalog(row);
        recalc();
    });

    root.addEventListener('input', (e) => {
        const termField = termFields().find(([field]) => field === e.target);
        if (termField) {
            const [field, key] = termField;
            if (clientTerms && field.value.trim() === clientTerms[key].trim()) delete field.dataset.edited;
            else field.dataset.edited = '1';
            updateTermsHint(field, key);
        }
        if (e.target.matches('[data-item] [data-price]')) {
            const row = e.target.closest('tr');
            row.dataset.manual = '1';
            updateSource(row);
        }
        recalc();
    });

    // ---------- start ----------
    config.items.forEach((item) => addItem(item));
    config.addons.forEach((addon) => addAddon(addon));
    if (!config.items.length) addItem();
    if (els.client.value) {
        loadClient();
    } else {
        renderAddressCards(null);
        termFields().forEach(([field, key]) => {
            if (field.value.trim()) field.dataset.edited = '1';
            updateTermsHint(field, key);
        });
        refreshPrices();
    }
    refreshAvailability();
}
