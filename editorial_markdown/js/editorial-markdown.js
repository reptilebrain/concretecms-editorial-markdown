(() => {
    const mode = document.querySelector('#markdown-save [name="delivery_mode"]');
    const form = document.getElementById('markdown-save');
    if (form) {
        const summary = form.querySelector('[data-server-info]');
        const settingsLabel = summary?.textContent;
        const refresh = () => {
            form.querySelectorAll('[data-modes], [data-requires]').forEach(section => {
                const {modes, requires} = section.dataset;
                section.hidden = Boolean((modes && mode && !modes.split(' ').includes(mode.value))
                    || (requires && !form.elements.namedItem(requires).checked));
            });
            if (summary) {
                const panel = summary.parentElement;
                const editable = panel.querySelector('[data-modes]:not([hidden]) select');
                panel.hidden = !editable && !panel.querySelector('#markdown-verifiers');
                summary.textContent = editable ? settingsLabel : summary.dataset.serverInfo;
            }
        };
        form.addEventListener('change', refresh);
        refresh();
    }
    const status = document.getElementById('markdown-copy-status');
    if (!status) return;
    document.querySelectorAll('[data-markdown-copy]').forEach(button => {
        const source = document.getElementById(button.dataset.markdownCopy);
        if (!source) return;
        button.hidden = false;
        button.addEventListener('click', async () => {
            const text = source.value ?? source.href;
            status.textContent = '';
            try {
                await navigator.clipboard.writeText(text);
                status.textContent = button.dataset.success;
            } catch {
                if (source.select) {
                    source.focus();
                    source.select();
                } else {
                    const range = document.createRange();
                    range.selectNodeContents(source);
                    const selection = window.getSelection();
                    selection.removeAllRanges();
                    selection.addRange(range);
                }
                status.textContent = button.dataset.manual;
            }
        });
    });
})();
