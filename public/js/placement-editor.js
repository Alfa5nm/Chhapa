export function placementEditor(form, canvas, art, area, update) {
    const fields = form.elements;
    const selection = document.querySelector('[data-selection]');
    const order = document.querySelector('[data-order]');
    const undo = form.querySelector('[data-undo]');
    const redo = form.querySelector('[data-redo]');
    const swatches = form.querySelectorAll('[data-swatch]');
    const inputs = [...form.querySelectorAll('input[type=number],input[type=color]')];
    const snapshot = () => inputs.map((input) => input.value);
    const initial = snapshot();
    const history = [initial];
    let index = 0;
    let drag;

    function commit() {
        const current = snapshot();
        if (current.every((value, i) => value === history[index][i])) return;
        history.splice(index + 1);
        history.push(current);
        if (history.length > 50) history.shift();
        index = history.length - 1;
        update();
    }

    function restore(values) {
        inputs.forEach((input, i) => input.value = values[i]);
        update();
    }

    function refresh(valid) {
        undo.disabled = index === 0;
        redo.disabled = index === history.length - 1;
        swatches.forEach((button) => button.setAttribute('aria-pressed', button.dataset.swatch === fields.shirt_color.value));
        selection.hidden = !valid && !drag;
        selection.style.left = fields.x.value / area.width * 100 + '%';
        selection.style.top = fields.y.value / area.height * 100 + '%';
        selection.style.width = art.width * fields.scale.value / area.width * 100 + '%';
        selection.style.height = art.height * fields.scale.value / area.height * 100 + '%';
        selection.style.setProperty('--angle', fields.rotation.value + 'deg');
        if (order) {
            const dirty = inputs.some((input, i) => input.value !== initial[i]);
            order.querySelector('button').disabled = dirty || !valid;
            document.querySelector('[data-save-hint]').hidden = !dirty && valid;
        }
    }

    form.addEventListener('change', commit);
    undo.onclick = () => restore(history[--index]);
    redo.onclick = () => restore(history[++index]);
    form.querySelector('[data-restore]').onclick = () => {
        restore(initial);
        commit();
    };
    form.querySelector('[data-center]').onclick = () => {
        fields.x.value = area.width / 2;
        fields.y.value = area.height / 2;
        commit();
    };
    swatches.forEach((button) => button.onclick = () => {
        fields.shirt_color.value = button.dataset.swatch;
        commit();
    });

    function point(event) {
        const bounds = canvas.getBoundingClientRect();
        return {
            x: (event.clientX - bounds.left) * area.width / bounds.width,
            y: (event.clientY - bounds.top) * area.height / bounds.height,
        };
    }

    selection.onpointerdown = (event) => {
        if (!event.isPrimary || event.button !== 0) return;
        event.preventDefault();
        selection.setPointerCapture(event.pointerId);
        drag = {
            mode: event.target.dataset.handle,
            start: point(event),
            x: fields.x.valueAsNumber,
            y: fields.y.valueAsNumber,
            scale: fields.scale.valueAsNumber,
            angle: fields.rotation.valueAsNumber,
        };
    };

    selection.onpointermove = (event) => {
        if (!drag || !event.isPrimary) return;
        const p = point(event);
        const { x, y, start, scale, angle, mode } = drag;
        const dx = p.x - x;
        const dy = p.y - y;
        const before = snapshot();
        if (mode === 'resize') {
            const ratio = Math.hypot(dx, dy) / Math.hypot(start.x - x, start.y - y);
            fields.scale.value = Math.max(0.01, scale * ratio).toFixed(5);
        } else if (mode === 'rotate') {
            const turn = Math.atan2(dy, dx) - Math.atan2(start.y - y, start.x - x);
            fields.rotation.value = Math.round((angle + turn * 180 / Math.PI + 540) % 360 - 180);
        } else {
            fields.x.value = (x + p.x - start.x).toFixed(3);
            fields.y.value = (y + p.y - start.y).toFixed(3);
        }
        update();
        if (canvas.dataset.invalid === 'true') restore(before);
    };
    selection.onlostpointercapture = () => {
        drag = null;
        commit();
    };
    order?.addEventListener('submit', () => order.querySelector('button').disabled = true);
    return { refresh, commit };
}
