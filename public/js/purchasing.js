const poForm = document.querySelector('#po-create-form');
const poLinesWrap = document.querySelector('#po-lines-wrap');
const poAddLineBtn = document.querySelector('#po-add-line');
const poTemplate = document.querySelector('#po-line-template');

if (poForm && poLinesWrap && poAddLineBtn && poTemplate) {
    const unitPresets = JSON.parse(poForm.dataset.unitPresets || '{}');

    function populateQuantityOptions(row) {
        const materialSelect = row.querySelector('.po-material-select');
        const presetSelect = row.querySelector('.po-qty-preset');
        const qtyInput = row.querySelector('.po-qty-input');
        const unitLabel = row.querySelector('.po-unit-label');

        if (!materialSelect || !presetSelect || !qtyInput) {
            return;
        }

        const selectedOption = materialSelect.options[materialSelect.selectedIndex];
        const unit = selectedOption?.dataset.unit || '';

        if (unitLabel) {
            unitLabel.textContent = unit || 'units';
        }

        if (!unit) {
            presetSelect.replaceChildren(new Option('Select material first', ''));
            return;
        }

        const options = unitPresets[unit] || [10, 25, 50, 100];
        presetSelect.replaceChildren(new Option(`Custom (${unit})`, ''));

        options.forEach((qty) => {
            presetSelect.add(new Option(`${qty} ${unit}`, String(qty)));
        });

        if (!qtyInput.value && options.length > 0) {
            const defaultQty = String(options[0]);
            qtyInput.value = defaultQty;
            presetSelect.value = defaultQty;
        } else if (options.map(String).includes(String(qtyInput.value))) {
            presetSelect.value = String(qtyInput.value);
        } else {
            presetSelect.value = '';
        }
    }

    function bindRow(row) {
        const materialSelect = row.querySelector('.po-material-select');
        const presetSelect = row.querySelector('.po-qty-preset');
        const qtyInput = row.querySelector('.po-qty-input');

        if (materialSelect && !materialSelect.dataset.bound) {
            materialSelect.dataset.bound = '1';
            materialSelect.addEventListener('change', () => {
                if (qtyInput) qtyInput.value = '';
                populateQuantityOptions(row);
            });
        }

        if (presetSelect && !presetSelect.dataset.bound) {
            presetSelect.dataset.bound = '1';
            presetSelect.addEventListener('change', () => {
                if (presetSelect.value !== '' && qtyInput) {
                    qtyInput.value = presetSelect.value;
                } else if (qtyInput) {
                    qtyInput.focus();
                }
            });
        }

        if (qtyInput && !qtyInput.dataset.bound) {
            qtyInput.dataset.bound = '1';
            qtyInput.addEventListener('input', () => {
                if (!presetSelect) return;
                const matchesPreset = Array.from(presetSelect.options).some(
                    (opt) => opt.value !== '' && opt.value === qtyInput.value
                );
                presetSelect.value = matchesPreset ? qtyInput.value : '';
            });
        }

        populateQuantityOptions(row);
    }

    function reindexLines() {
        const rows = poLinesWrap.querySelectorAll('.po-line-row');
        rows.forEach((row, index) => {
            row.dataset.index = String(index);
            row.querySelectorAll('[data-field], .po-material-select, .po-qty-input, input[name]').forEach((field) => {
                if (field.classList.contains('po-qty-preset')) return;
                const key = field.dataset.field || (field.name.match(/\[([^\]]+)\]$/)?.[1]);
                if (key) {
                    field.dataset.field = key;
                    field.name = `lines[${index}][${key}]`;
                }
            });
            const removeBtn = row.querySelector('.po-remove-line');
            if (removeBtn) {
                removeBtn.hidden = rows.length <= 1;
            }
            bindRow(row);
        });
    }

    poLinesWrap.addEventListener('click', (event) => {
        const btn = event.target.closest('.po-remove-line');
        if (!btn) return;
        const rows = poLinesWrap.querySelectorAll('.po-line-row');
        if (rows.length <= 1) return;
        btn.closest('.po-line-row')?.remove();
        reindexLines();
    });

    poAddLineBtn.addEventListener('click', () => {
        if (poLinesWrap.querySelectorAll('.po-line-row').length >= 50) {
            return;
        }
        const clone = poTemplate.content.firstElementChild.cloneNode(true);
        poLinesWrap.append(clone);
        reindexLines();
    });

    reindexLines();
}

document.querySelectorAll('.po-fill-remaining').forEach((btn) => {
    btn.addEventListener('click', () => {
        const form = btn.closest('.po-receive-form');
        if (!form) return;
        form.querySelectorAll('.po-receive-input').forEach((input) => {
            if (input.dataset.remaining) {
                input.value = input.dataset.remaining;
            }
        });
    });
});
