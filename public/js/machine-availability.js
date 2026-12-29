(() => {
    const { url, now } = document.currentScript.dataset;
    const offset = Number(now) - Date.now();
    let timer;
    let refreshing = false;

    function scheduleRefresh() {
        let delay = 30000;
        for (const item of document.querySelectorAll('[data-transition]')) {
            if (item.closest('[data-availability]').querySelector('[data-edit][open]')) continue;
            const remaining = Number(item.dataset.transition) * 1000 - Date.now() - offset;
            delay = Math.min(delay, Math.max(500, remaining + 100));
        }
        timer = setTimeout(refresh, delay);
    }

    async function refresh() {
        clearTimeout(timer);
        if (document.hidden || refreshing) return;

        refreshing = true;
        try {
            const response = await fetch(url, { cache: 'no-store', redirect: 'error' });
            if (!response.ok) throw new Error(response.status);

            const template = document.createElement('template');
            template.innerHTML = await response.text();
            for (const panel of template.content.querySelectorAll('[data-availability]')) {
                const id = panel.dataset.availability;
                const current = document.querySelector('[data-availability="' + id + '"]');
                if (!current || current.querySelector('[data-edit][open]')) continue;

                const history = panel.querySelector('[data-history]');
                if (history && current.querySelector('[data-history][open]')) history.open = true;
                if (current.innerHTML !== panel.innerHTML) current.replaceWith(panel);

                for (const option of document.querySelectorAll('option[data-machine="' + id + '"]')) {
                    const label = option.textContent.trim();
                    const start = option.dataset.name.length;
                    const suffix = label.slice(label.indexOf(']', start) + 1);
                    option.textContent = option.dataset.name + ' [' + panel.dataset.status + ']' + suffix;
                }
            }
            scheduleRefresh();
        } catch {
            timer = setTimeout(refresh, 30000);
        } finally {
            refreshing = false;
        }
    }

    document.addEventListener('visibilitychange', refresh);
    scheduleRefresh();
})();

document.querySelectorAll('[data-preset]').forEach((preset) => {
    preset.addEventListener('change', () => {
        if (!preset.value) return;
        const fields = preset.form.elements;
        [fields.method.value, fields.max_width.value, fields.max_height.value] = preset.value.split(',');
    });
});

document.addEventListener('submit', (event) => {
    if (event.target.matches('[data-cancel]') && !confirm('Cancel this maintenance window?')) event.preventDefault();
});
