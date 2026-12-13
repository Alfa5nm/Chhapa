const paletteForm = document.querySelector('#palette-create-form');

if (paletteForm) {
    const rowsWrap = document.querySelector('#palette-color-rows');
    const addBtn = document.querySelector('#palette-add-color');

    function bindRow(row) {
        const picker = row.querySelector('.palette-picker');
        const hex = row.querySelector('.palette-hex');
        const removeBtn = row.querySelector('.palette-remove-color');

        picker.addEventListener('input', () => {
            hex.value = picker.value.toUpperCase();
        });

        hex.addEventListener('input', () => {
            const cleaned = hex.value.trim().toUpperCase();
            if (/^#[0-9A-F]{6}$/.test(cleaned)) {
                picker.value = cleaned;
            }
        });

        removeBtn.addEventListener('click', () => {
            if (rowsWrap.querySelectorAll('.palette-input-row').length > 1) {
                row.remove();
            }
        });
    }

    rowsWrap.querySelectorAll('.palette-input-row').forEach(bindRow);

    addBtn.addEventListener('click', () => {
        if (rowsWrap.querySelectorAll('.palette-input-row').length >= 10) {
            return;
        }
        const row = document.createElement('div');
        row.className = 'palette-input-row';
        row.innerHTML = '<input type="color" class="palette-picker" value="#842E25" aria-label="Color picker">'
            + '<input type="text" name="colors[]" class="palette-hex" maxlength="7" value="#842E25" required pattern="#[0-9A-Fa-f]{6}">'
            + '<button type="button" class="text-button palette-remove-color">Remove</button>';
        bindRow(row);
        rowsWrap.append(row);
    });
}

document.querySelectorAll('.palette-apply-form').forEach((form) => {
    const select = form.querySelector('.palette-apply-project');
    if (select) {
        select.addEventListener('change', () => {
            form.action = select.value;
        });
    }
});
