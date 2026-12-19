document.querySelectorAll('[data-workflow]').forEach((form) => {
    const product = form.elements.product_id;
    const method = form.elements.printing_method;
    const list = form.querySelector('ol');

    function refreshMethods() {
        const options = JSON.parse(product.selectedOptions[0]?.dataset.methods || '[]');
        method.replaceChildren(...options.map((value) => new Option(value, value)));
        if (options.includes(method.dataset.current)) method.value = method.dataset.current;
    }

    function numberSteps() {
        Array.from(list.children).forEach((row, index) => {
            row.querySelectorAll('[data-field]').forEach((input) => {
                input.name = 'steps[' + index + '][' + input.dataset.field + ']';
            });
            row.querySelector('[data-move="up"]').disabled = !row.previousElementSibling;
            row.querySelector('[data-move="down"]').disabled = !row.nextElementSibling;
            row.querySelector('[data-move="remove"]').disabled = list.children.length === 1;
        });
    }

    product.addEventListener('change', refreshMethods);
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
