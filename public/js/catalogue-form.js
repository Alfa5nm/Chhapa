const form = document.querySelector('#product-form');

if (form) {
    const categories = JSON.parse(form.dataset.categories);
    const category = form.elements.category;
    const container = document.querySelector('#variants');
    const template = document.querySelector('#variant-template');
    const addVariantButton = document.querySelector('#add-variant');

    function setOptions(select, options) {
        const previous = select.value;
        select.replaceChildren(new Option('Choose an option', ''));
        for (const option of options) {
            select.add(new Option(option, option));
        }
        select.value = options.includes(previous) ? previous : (options.length === 1 ? options[0] : '');
    }

    function refreshOptions(row) {
        const options = categories[category.value];
        const method = row.querySelector('[data-key="method"]');
        setOptions(row.querySelector('[data-key="size"]'), options?.sizes ?? []);
        setOptions(row.querySelector('[data-key="finish"]'), options?.finishes ?? []);
        setOptions(method, Object.keys(options?.methods ?? {}));
        setOptions(row.querySelector('[data-key="material"]'), options?.methods[method.value] ?? []);
    }

    function showDimensions(row) {
        const area = row.querySelector('[data-key="printable_area"]');
        const match = area.value.match(/(\d+(?:\.\d+)?)\s*[x×]\s*(\d+(?:\.\d+)?)/i);
        row.querySelector('[data-dimensions]').hidden = false;
        row.querySelector('[data-width]').value = match?.[1] || '';
        row.querySelector('[data-height]').value = match?.[2] || '';
    }

    container.addEventListener('input', (event) => {
        const row = event.target.closest('.variant');
        if (event.target.dataset.key === 'printable_area') showDimensions(row);
        if (!event.target.matches('[data-width], [data-height]')) return;
        const width = row.querySelector('[data-width]').value;
        const height = row.querySelector('[data-height]').value;
        if (width && height) row.querySelector('[data-key="printable_area"]').value = width + ' × ' + height + ' mm';
    });

    function updateRows() {
        const rows = container.querySelectorAll('.variant');
        rows.forEach((row, index) => {
            row.querySelector('legend').textContent = 'Variant ' + (index + 1);
            row.querySelector('.remove-variant').hidden = rows.length === 1;
            for (const field of row.querySelectorAll('[data-key]')) {
                field.name = `variants[${index}][${field.dataset.key}]`;
            }
            refreshOptions(row);
            row.querySelector('[data-copy]').disabled = rows.length >= 25;
            showDimensions(row);
        });
        addVariantButton.disabled = rows.length >= 25;
    }

    addVariantButton.addEventListener('click', () => {
        container.append(template.content.cloneNode(true));
        updateRows();
        container.lastElementChild.querySelector('select').focus();
    });

    container.addEventListener('click', (event) => {
        if (event.target.matches('[data-copy]')) {
            const source = event.target.closest('.variant');
            const copy = source.cloneNode(true);
            for (const select of copy.querySelectorAll('select')) {
                select.value = source.querySelector('[data-key="' + select.dataset.key + '"]').value;
            }
            copy.querySelector('[data-key="id"]').value = '';
            source.after(copy);
            updateRows();
            copy.querySelector('select').focus();
        }
        if (event.target.matches('.remove-variant')) {
            event.target.closest('.variant').remove();
            updateRows();
            addVariantButton.focus();
        }
    });

    container.addEventListener('change', (event) => {
        if (event.target.matches('[data-key="method"]')) {
            refreshOptions(event.target.closest('.variant'));
        }
    });

    category.addEventListener('change', updateRows);
    updateRows();
}
