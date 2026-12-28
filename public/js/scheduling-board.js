document.addEventListener('DOMContentLoaded', () => {
    const orderItemSelect = document.getElementById('sched-order-item');
    const quantityInput = document.getElementById('sched-quantity');

    if (orderItemSelect && quantityInput) {
        orderItemSelect.addEventListener('change', () => {
            const selected = orderItemSelect.options[orderItemSelect.selectedIndex];
            if (selected && selected.dataset.quantity && !quantityInput.value) {
                quantityInput.value = selected.dataset.quantity;
            }
        });
    }

    const addMaterialBtn = document.getElementById('sched-add-material');
    const rowsContainer = document.getElementById('sched-materials-rows');

    if (addMaterialBtn && rowsContainer) {
        addMaterialBtn.addEventListener('click', () => {
            const rows = rowsContainer.querySelectorAll('.sched-material-row');
            const nextIndex = rows.length;
            const clone = rows[0].cloneNode(true);

            clone.querySelectorAll('select, input').forEach((field) => {
                field.name = field.name.replace(/\[\d+\]/, `[${nextIndex}]`);
                field.value = '';
            });

            rowsContainer.appendChild(clone);
        });
    }
});
