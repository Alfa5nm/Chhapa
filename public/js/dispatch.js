document.querySelector('[data-print]')?.addEventListener('click', () => window.print());

document.querySelectorAll('input[name=proof]').forEach((input) => {
    const preview = input.form.querySelector('[data-evidence]');
    let url;
    input.addEventListener('change', () => {
        preview.replaceChildren();
        if (url) URL.revokeObjectURL(url);
        const file = input.files[0];
        input.setCustomValidity('');
        if (!file) return;
        input.setCustomValidity(file.size > 5 * 1024 * 1024 ? 'Choose a file under 5 MB.' : '');
        if (!input.reportValidity()) return;
        url = URL.createObjectURL(file);
        if (['image/png', 'image/jpeg'].includes(file.type)) {
            const image = new Image();
            image.alt = 'Selected handover evidence';
            image.src = url;
            preview.append(image);
        } else if (file.type === 'application/pdf') {
            const link = document.createElement('a');
            link.href = url;
            link.target = '_blank';
            link.rel = 'noopener';
            link.textContent = 'Preview PDF';
            preview.append(link);
        }
    });
});

const adjustment = document.querySelector('[data-adjust]');
adjustment?.addEventListener('input', () => {
    const fields = adjustment.elements;
    const change = (fields.amount.valueAsNumber || 0) * (fields.kind.value === 'discount' ? -1 : 1);
    const balance = Number(adjustment.dataset.balance) + change;
    const total = Number(adjustment.dataset.total) + change;
    fields.amount.setCustomValidity(balance < 0 ? 'Discount exceeds the unpaid balance.' : '');
    adjustment.querySelector('output').textContent = balance < 0
        ? 'Discount exceeds the unpaid balance.'
        : 'New total BDT ' + total.toFixed(2) + ' · Outstanding BDT ' + balance.toFixed(2);
});
