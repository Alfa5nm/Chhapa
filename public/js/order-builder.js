const orderForm = document.querySelector('#order-builder-form');
const businessSelect = document.querySelector('#order-business-select');
const bulkToggle = document.querySelector('#order-bulk-toggle');
const itemsWrap = document.querySelector('#order-items-wrap');
const addItemBtn = document.querySelector('#order-add-item');
const itemTemplate = document.querySelector('#order-item-template');
const totalEstimateEl = document.querySelector('#order-total-estimate');

if (orderForm && businessSelect && itemsWrap && addItemBtn && itemTemplate) {
    const catalog = JSON.parse(orderForm.dataset.catalog || '{}');
    const BULK_MAX_QUANTITY = 1000000;

    function isBulkMode() {
        return Boolean(bulkToggle?.checked);
    }

    function variantsForSelectedBusiness() {
        const entry = catalog[businessSelect.value];
        return entry ? entry.variants : [];
    }

    function formatMoney(amount) {
        return `৳${amount.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    }

    function updateRowEstimate(card) {
        const select = card.querySelector('.order-variant-select');
        const qtyInput = card.querySelector('.order-qty-input');
        const rangeEl = card.querySelector('.order-qty-range');
        const estEl = card.querySelector('.order-line-estimate');
        const priceEl = card.querySelector('.order-qty-price');
        const unitNoteEl = card.querySelector('.order-qty-unit-note');
        const bulkBoosters = card.querySelector('.order-bulk-boosters');
        const variants = variantsForSelectedBusiness();
        const variant = variants.find((v) => String(v.id) === String(select?.value));
        const bulk = isBulkMode();

        if (bulkBoosters) {
            bulkBoosters.hidden = !bulk;
        }

        if (!variant) {
            if (rangeEl) rangeEl.textContent = bulk ? '(Bulk mode enabled)' : '';
            if (qtyInput) {
                qtyInput.min = '1';
                qtyInput.max = bulk ? String(BULK_MAX_QUANTITY) : '';
            }
            if (priceEl) priceEl.textContent = '—';
            if (unitNoteEl) unitNoteEl.textContent = 'Select a product option';
            if (estEl) estEl.textContent = 'Indicative estimate: —';
            return { amount: 0, hasQuote: false };
        }

        const effectiveMax = bulk ? Math.max(BULK_MAX_QUANTITY, variant.max_quantity) : variant.max_quantity;

        if (rangeEl) {
            rangeEl.textContent = bulk
                ? `(Min ${variant.min_quantity.toLocaleString()} · Bulk up to ${effectiveMax.toLocaleString()})`
                : `(${variant.min_quantity.toLocaleString()}–${variant.max_quantity.toLocaleString()})`;
        }

        if (qtyInput) {
            qtyInput.min = String(variant.min_quantity);
            qtyInput.max = String(effectiveMax);
            if (!qtyInput.value || Number(qtyInput.value) < variant.min_quantity) {
                qtyInput.value = String(variant.min_quantity);
            }
        }

        const qty = Math.max(0, Number(qtyInput?.value || 0));
        if (variant.unit_price === null) {
            if (priceEl) priceEl.textContent = 'Quote required';
            if (unitNoteEl) unitNoteEl.textContent = `${qty.toLocaleString()} units · Custom quote`;
            if (estEl) estEl.textContent = `Quotation required · Printable: ${variant.printable_area}`;
            return { amount: 0, hasQuote: true };
        }

        const subtotal = qty * variant.unit_price;
        if (priceEl) priceEl.textContent = formatMoney(subtotal);
        if (unitNoteEl) unitNoteEl.textContent = `${qty.toLocaleString()} × ${formatMoney(variant.unit_price)}/unit`;
        if (estEl) {
            estEl.textContent = `Indicative estimate: ${formatMoney(subtotal)} (${formatMoney(variant.unit_price)}/unit) · ${variant.printable_area}`;
        }
        return { amount: subtotal, hasQuote: false };
    }

    function updateOrderEstimate() {
        if (!totalEstimateEl) return;
        let total = 0;
        let anyQuote = false;
        let anySelected = false;

        itemsWrap.querySelectorAll('.order-item-card').forEach((card) => {
            const select = card.querySelector('.order-variant-select');
            if (select?.value) anySelected = true;
            const res = updateRowEstimate(card);
            total += res.amount;
            if (res.hasQuote) anyQuote = true;
        });

        if (!anySelected) {
            totalEstimateEl.textContent = 'Select a business and product options to estimate.';
            return;
        }

        const prefix = isBulkMode() ? 'Bulk order total: ' : '';
        totalEstimateEl.textContent = anyQuote
            ? `${prefix}${formatMoney(total)} + quotation-required item(s)`
            : `${prefix}${formatMoney(total)}`;
    }

    function populateVariants(card, keepSelected = true) {
        const select = card.querySelector('.order-variant-select');
        if (!select) return;
        const previous = keepSelected ? select.value : '';
        const variants = variantsForSelectedBusiness();

        if (!businessSelect.value) {
            select.replaceChildren(new Option('Select a printing business first', ''));
        } else if (variants.length === 0) {
            select.replaceChildren(new Option('No published options for this business', ''));
        } else {
            select.replaceChildren(new Option('Choose product option', ''));
            variants.forEach((v) => {
                const priceTag = v.unit_price !== null ? `${formatMoney(v.unit_price)}/unit` : 'Quotation required';
                select.add(new Option(`${v.label} · ${priceTag}`, String(v.id)));
            });
            if (previous && variants.some((v) => String(v.id) === String(previous))) {
                select.value = previous;
            }
        }
        updateRowEstimate(card);
    }

    function syncSpecCheckboxesFromInput(card) {
        const input = card.querySelector('.order-specs-input');
        if (!input) return;
        const parts = input.value.split(',').map((part) => part.trim().toLowerCase()).filter(Boolean);
        card.querySelectorAll('.order-spec-option').forEach((checkbox) => {
            checkbox.checked = parts.includes(checkbox.value.toLowerCase());
        });
    }

    function toggleSpecOptionInInput(card, optionText, checked) {
        const input = card.querySelector('.order-specs-input');
        if (!input) return;
        const parts = input.value.split(',').map((part) => part.trim()).filter(Boolean);
        const filtered = parts.filter((part) => part.toLowerCase() !== optionText.toLowerCase());
        if (checked) {
            filtered.push(optionText);
        }
        input.value = filtered.join(', ');
    }

    function bindCard(card) {
        const select = card.querySelector('.order-variant-select');
        const qtyInput = card.querySelector('.order-qty-input');
        const specsInput = card.querySelector('.order-specs-input');

        if (select && !select.dataset.bound) {
            select.dataset.bound = '1';
            select.addEventListener('change', () => updateOrderEstimate());
        }
        if (qtyInput && !qtyInput.dataset.bound) {
            qtyInput.dataset.bound = '1';
            qtyInput.addEventListener('input', () => updateOrderEstimate());
        }
        if (specsInput && !specsInput.dataset.bound) {
            specsInput.dataset.bound = '1';
            specsInput.addEventListener('input', () => syncSpecCheckboxesFromInput(card));
        }

        card.querySelectorAll('.order-spec-option').forEach((checkbox) => {
            if (!checkbox.dataset.bound) {
                checkbox.dataset.bound = '1';
                checkbox.addEventListener('change', () => {
                    toggleSpecOptionInInput(card, checkbox.value, checkbox.checked);
                });
            }
        });

        syncSpecCheckboxesFromInput(card);
        populateVariants(card, true);
    }

    function reindexItems() {
        const cards = itemsWrap.querySelectorAll('.order-item-card');
        cards.forEach((card, index) => {
            card.dataset.index = String(index);
            const legend = card.querySelector('legend');
            if (legend) legend.textContent = `Item ${index + 1}`;

            card.querySelectorAll('[data-field], [name]').forEach((field) => {
                const key = field.dataset.field || (field.name.match(/\[([^\]]+)\]$/)?.[1]);
                if (key) {
                    field.dataset.field = key;
                    field.name = `items[${index}][${key}]`;
                }
            });

            const removeBtn = card.querySelector('.order-remove-item');
            if (removeBtn) removeBtn.hidden = cards.length <= 1;

            bindCard(card);
        });
        updateOrderEstimate();
    }

    businessSelect.addEventListener('change', () => {
        itemsWrap.querySelectorAll('.order-item-card').forEach((card) => populateVariants(card, false));
        updateOrderEstimate();
    });

    bulkToggle?.addEventListener('change', () => {
        updateOrderEstimate();
    });

    itemsWrap.addEventListener('click', (event) => {
        const presetBtn = event.target.closest('.order-qty-preset');
        if (presetBtn) {
            const card = presetBtn.closest('.order-item-card');
            const qtyInput = card?.querySelector('.order-qty-input');
            const select = card?.querySelector('.order-variant-select');
            const variant = variantsForSelectedBusiness().find((v) => String(v.id) === String(select?.value));
            if (qtyInput) {
                let target = presetBtn.dataset.setQty === 'min'
                    ? (variant?.min_quantity ?? 1)
                    : Number(presetBtn.dataset.setQty || 12);
                if (variant && !isBulkMode()) {
                    target = Math.min(Math.max(target, variant.min_quantity), variant.max_quantity);
                } else if (variant) {
                    target = Math.max(target, variant.min_quantity);
                }
                qtyInput.value = String(target);
                updateOrderEstimate();
            }
            return;
        }

        const boostBtn = event.target.closest('.order-qty-boost');
        if (boostBtn) {
            const card = boostBtn.closest('.order-item-card');
            const qtyInput = card?.querySelector('.order-qty-input');
            if (qtyInput) {
                const add = Number(boostBtn.dataset.addQty || 0);
                const current = Math.max(0, Number(qtyInput.value || 0));
                qtyInput.value = String(Math.min(BULK_MAX_QUANTITY, current + add));
                updateOrderEstimate();
            }
            return;
        }

        const btn = event.target.closest('.order-remove-item');
        if (!btn) return;
        if (itemsWrap.querySelectorAll('.order-item-card').length <= 1) return;
        btn.closest('.order-item-card')?.remove();
        reindexItems();
    });

    addItemBtn.addEventListener('click', () => {
        if (itemsWrap.querySelectorAll('.order-item-card').length >= 25) return;
        const clone = itemTemplate.content.firstElementChild.cloneNode(true);
        itemsWrap.append(clone);
        reindexItems();
    });

    reindexItems();
}
