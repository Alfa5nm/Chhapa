document.querySelectorAll('[data-workflow]').forEach((form) => {
    const product = form.elements.product_id;
    const method = form.elements.printing_method;
    const list = form.querySelector('ol');

    const copy = form.parentElement.querySelector('[data-copy-workflow]');
    copy?.addEventListener('click', () => {
        const target = document.querySelector('[data-workflow] [name=editor][value=""]').form;
        if ([...target.querySelectorAll('[data-field=name], [name=name]')].some((input) => input.value)
            && !confirm('Replace the unsaved new workflow with this template?')) return;
        const steps = list.cloneNode(true);
        steps.querySelectorAll('[data-field=id]').forEach((id) => id.remove());
        target.querySelector('ol').replaceChildren(...steps.children);
        target.elements.name.value = form.elements.name.value + ' copy';
        target.elements.product_id.value = product.value;
        target.elements.product_id.dispatchEvent(new Event('change'));
        target.closest('details').open = true;
        target.elements.product_id.focus();
    });

    let dragged;
    list.addEventListener('dragstart', (event) => {
        dragged = event.target.closest('li');
        event.dataTransfer.setData('text/plain', '');
    });
    list.addEventListener('dragover', (event) => {
        if (!dragged) return;
        event.preventDefault();
        const row = event.target.closest('li');
        if (!row || row === dragged) return;
        const bounds = row.getBoundingClientRect();
        if (event.clientY < bounds.top + bounds.height / 2) row.before(dragged);
        else row.after(dragged);
    });
    list.addEventListener('dragend', () => {
        dragged = null;
        numberSteps();
    });

    function refreshMethods() {
        const options = JSON.parse(product.selectedOptions[0]?.dataset.methods || '[]');
        const taken = Array.from(document.querySelectorAll('[data-workflow]'))
            .filter((other) => other !== form && other.dataset.product === product.value)
            .map((other) => other.dataset.method);
        const available = options.filter((value) => !taken.includes(value));
        method.replaceChildren(...available.map((value) => new Option(value, value)));
        if (available.includes(method.dataset.current)) method.value = method.dataset.current;

        const note = form.querySelector('[data-method-note]');
        note.hidden = available.length > 0;
        note.textContent = options.length
            ? 'Every method for this product already has a workflow. Choose another product or edit an existing workflow.'
            : 'Add a product with a printing method first.';
    }

    function numberSteps() {
        Array.from(list.children).forEach((row, index) => {
            row.querySelectorAll('[data-field]').forEach((input) => {
                input.name = `steps[${index}][${input.dataset.field}]`;
            });
            row.querySelector('[data-move="up"]').disabled = !row.previousElementSibling;
            row.querySelector('[data-move="down"]').disabled = !row.nextElementSibling;
            row.querySelector('[data-move="remove"]').disabled = list.children.length === 1;
        });
    }

    product.addEventListener('change', () => {
        refreshMethods();
        numberSteps();
    });
    form.querySelector('[data-add]').addEventListener('click', () => {
        list.append(document.querySelector('#new-step').content.cloneNode(true));
        numberSteps();
        list.lastElementChild.querySelector('input').focus();
    });
    list.addEventListener('click', (event) => {
        const row = event.target.closest('li');
        switch (event.target.dataset.move) {
            case 'up':
                row.previousElementSibling.before(row);
                break;
            case 'down':
                row.nextElementSibling.after(row);
                break;
            case 'remove':
                row.remove();
                break;
            default:
                return;
        }
        numberSteps();
    });
    refreshMethods();
    numberSteps();
});
