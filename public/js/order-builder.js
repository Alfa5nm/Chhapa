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

    function updateRowEstimate(card, { clampMin = true } = {}) {
        const select = card.querySelector('.order-variant-select');
        const qtyInput = card.querySelector('.order-qty-input');
        const rangeEl = card.querySelector('.order-qty-range');
        const warningEl = card.querySelector('.order-qty-warning');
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

        const clearWarning = () => {
            if (warningEl) {
                warningEl.hidden = true;
                warningEl.textContent = '';
            }
        };

        if (!variant) {
            clearWarning();
            if (rangeEl) rangeEl.textContent = bulk ? '(Bulk mode enabled)' : '';
            if (qtyInput) {
                qtyInput.min = '1';
                qtyInput.max = bulk ? String(BULK_MAX_QUANTITY) : '';
                qtyInput.setCustomValidity('');
                if (qtyInput.value && Number(qtyInput.value) > BULK_MAX_QUANTITY) {
                    qtyInput.value = String(BULK_MAX_QUANTITY);
                }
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

        let capped = false;
        if (qtyInput) {
            qtyInput.min = String(variant.min_quantity);
            qtyInput.max = String(effectiveMax);

            const parsed = Number(qtyInput.value);
            if ((!qtyInput.value || Number.isNaN(parsed) || parsed < variant.min_quantity) && clampMin) {
                qtyInput.value = String(variant.min_quantity);
            } else if (!Number.isNaN(parsed) && parsed > effectiveMax) {
                qtyInput.value = String(effectiveMax);
                capped = true;
            }

            const finalQty = Number(qtyInput.value);
            if (!qtyInput.value || Number.isNaN(finalQty) || finalQty < variant.min_quantity) {
                qtyInput.setCustomValidity(`Minimum quantity is ${variant.min_quantity.toLocaleString()}.`);
            } else {
                qtyInput.setCustomValidity('');
            }
        }

        if (warningEl) {
            if (capped) {
                warningEl.hidden = false;
                warningEl.textContent = bulk
                    ? `Maximum bulk order limit is ${effectiveMax.toLocaleString()} units.`
                    : `Regular order limit is ${effectiveMax.toLocaleString()} units. Check "Bulk / Business Owner Order" above for larger quantities.`;
            } else {
                clearWarning();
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

    function updateOrderEstimate(options = { clampMin: true }) {
        if (!totalEstimateEl) return;
        let total = 0;
        let anyQuote = false;
        let anySelected = false;

        itemsWrap.querySelectorAll('.order-item-card').forEach((card) => {
            const select = card.querySelector('.order-variant-select');
            if (select?.value) anySelected = true;
            const res = updateRowEstimate(card, options);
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

    function syncSpecRadiosFromInput(card) {
        const input = card.querySelector('.order-specs-input');
        if (!input) return;
        const parts = input.value.split(',').map((part) => part.trim().toLowerCase()).filter(Boolean);
        const byCategory = new Map();
        card.querySelectorAll('.order-spec-option').forEach((radio) => {
            radio.checked = false;
            const cat = radio.dataset.specCategory || '';
            if (!byCategory.has(cat)) byCategory.set(cat, []);
            byCategory.get(cat).push(radio);
        });
        byCategory.forEach((radios) => {
            const match = radios.find((radio) => parts.includes(radio.value.toLowerCase()));
            if (match) match.checked = true;
        });
    }

    function applyCategorySelectionToInput(card, targetRadio) {
        const input = card.querySelector('.order-specs-input');
        if (!input) return;
        const cat = targetRadio.dataset.specCategory || '';
        const catValues = new Set(
            Array.from(card.querySelectorAll(`.order-spec-option[data-spec-category="${cat}"]`))
                .map((radio) => radio.value.toLowerCase())
        );

        const parts = input.value
            .split(',')
            .map((part) => part.trim())
            .filter((part) => part !== '' && !catValues.has(part.toLowerCase()));

        if (targetRadio.checked) {
            parts.push(targetRadio.value);
        }
        input.value = parts.join(', ');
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
            qtyInput.addEventListener('input', () => updateOrderEstimate({ clampMin: false }));
            qtyInput.addEventListener('change', () => updateOrderEstimate({ clampMin: true }));
        }
        if (specsInput && !specsInput.dataset.bound) {
            specsInput.dataset.bound = '1';
            specsInput.addEventListener('input', () => syncSpecRadiosFromInput(card));
        }

        card.querySelectorAll('.order-spec-option').forEach((radio) => {
            if (!radio.dataset.bound) {
                radio.dataset.bound = '1';
                radio.addEventListener('pointerdown', () => {
                    radio.dataset.wasChecked = radio.checked ? '1' : '0';
                });
                radio.addEventListener('change', () => {
                    applyCategorySelectionToInput(card, radio);
                });
                radio.addEventListener('click', () => {
                    if (radio.dataset.wasChecked === '1') {
                        radio.checked = false;
                        radio.dataset.wasChecked = '0';
                        applyCategorySelectionToInput(card, radio);
                    }
                });
            }
        });

        syncSpecRadiosFromInput(card);
        populateVariants(card, true);
    }

    function reindexItems() {
        const cards = itemsWrap.querySelectorAll('.order-item-card');
        cards.forEach((card, index) => {
            card.dataset.index = String(index);
            const legend = card.querySelector('legend');
            if (legend) legend.textContent = `Item ${index + 1}`;

            card.querySelectorAll('[data-field], [name]').forEach((field) => {
                if (field.classList.contains('order-spec-option')) {
                    field.name = `spec_choice_${index}_${field.dataset.specCategory || 'general'}`;
                    return;
                }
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
