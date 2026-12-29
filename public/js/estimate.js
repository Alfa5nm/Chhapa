document.querySelectorAll('[data-estimate]').forEach((box) => {
    const input = box.querySelector('input');
    const output = box.querySelector('output');
    const price = Number(box.dataset.price);

    function estimate() {
        if (!input.value || !input.validity.valid) {
            output.textContent = 'Choose a whole quantity within the range.';
            return;
        }
        const units = input.valueAsNumber;
        output.textContent = price
            ? 'Estimated total · BDT ' + (price * units).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
            : 'Request a quote for ' + units + ' units.';
    }

    input.addEventListener('input', estimate);
    estimate();
});
