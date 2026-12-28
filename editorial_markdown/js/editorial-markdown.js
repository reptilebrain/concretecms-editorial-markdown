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

(() => {
    const panel = document.getElementById('markdown-review');
    if (!panel) return;
    const get = selector => panel.querySelector(selector);
    const report = get('table');
    const checkVisitors = async cells => {
        for (const cell of cells) {
            const controller = new AbortController();
            const timer = setTimeout(() => controller.abort(), 8000);
            try {
                const url = new URL(cell.dataset.guestCheck, location.origin);
                if (url.origin !== location.origin) continue;
                const response = await fetch(url, {
                    credentials: 'omit', cache: 'no-store', redirect: 'error',
                    mode: 'same-origin', referrerPolicy: 'no-referrer', signal: controller.signal
                });
                if (response.status === 404) {
                    cell.textContent = report.dataset.unavailable;
                } else if (response.status === 200 && /^text\/markdown(?:;|$)/i.test(response.headers.get('Content-Type'))) {
                    const partial = (await response.text()).split(/\r?\n/).includes(report.dataset.omission);
                    cell.textContent = partial ? report.dataset.partial : report.dataset.other;
                }
            } catch {
                // Leave failed checks unverified.
            } finally {
                clearTimeout(timer);
            }
        }
    };
    const all = get('[data-all]');
    if (!all) {
        checkVisitors(report.querySelectorAll('[data-guest-check]'));
        return;
    }
    const form = get('form');
    const next = get('[name=boundary]');
    const pause = get('[data-pause]');
    const reset = get('[data-reset]');
    const status = get('[data-review-status]');
    const rows = report.tBodies[0];
    const format = new Intl.NumberFormat(document.documentElement.lang || undefined);
    let boundary, reviewed, total, skipped, errors, running = false, auto = false;

    function clear() {
        boundary = reviewed = total = skipped = errors = 0;
        rows.replaceChildren();
        get('[data-results]').hidden = get('[data-progress]').hidden = reset.hidden = true;
        all.hidden = next.hidden = false;
        status.textContent = '';
    }

    function append(items, visitor, strict) {
        const cells = [];
        const fragment = document.createDocumentFragment();
        for (const item of items) {
            const row = document.createElement('tr');
            const path = document.createElement('small');
            path.textContent = item.path;
            row.insertCell().append(item.name, document.createElement('br'), path);
            const blocks = row.insertCell();
            if (item.areaWarning) {
                const warning = document.createElement('div');
                warning.textContent = item.areaWarning;
                blocks.append(warning);
            }
            for (const [handle, name] of Object.entries(item.blocks)) {
                const code = document.createElement('code');
                code.textContent = handle;
                const line = document.createElement('div');
                line.append(name, ' ', code);
                blocks.append(line);
            }
            const cell = row.insertCell();
            const message = visitor ?? (Object.keys(item.blocks).length ? strict : null);
            cell.textContent = message ?? report.dataset.unverified;
            if (message == null) {
                cell.dataset.guestCheck = item.route;
                cells.push(cell);
            }
            fragment.append(row);
        }
        rows.append(fragment);
        get('[data-results]').hidden = !rows.rows.length;
        return cells;
    }

    function progress() {
        // The site can change between batches. Only the server knows when the list ends.
        total = boundary === null ? reviewed : Math.max(total, reviewed + 1);
        const percent = total ? Math.floor(100 * reviewed / total) : 100;
        const values = {reviewed, total, percent, remaining: total - reviewed,
            affected: rows.rows.length, skipped, errors};
        for (const [key, value] of Object.entries(values)) {
            get('[data-' + key + ']').textContent = format.format(value);
        }
        get('progress').value = percent;
        get('[data-progress]').hidden = false;
    }

    async function run(continuous) {
        if (running || boundary === null) return;
        running = true;
        auto = continuous;
        next.disabled = reset.disabled = all.disabled = true;
        pause.hidden = !auto;
        pause.disabled = false;
        status.textContent = status.dataset.working;
        try {
            do {
                const body = new FormData(form);
                body.set('boundary', String(boundary));
                body.set('batch', '1');
                const response = await fetch(form.action, {
                    method: 'POST', body, mode: 'same-origin', credentials: 'same-origin',
                    cache: 'no-store', redirect: 'error'
                });
                if (!response.ok) throw new Error();
                const group = await response.json();
                if (!Number.isInteger(group.count) || group.count < 0 || group.count > 25
                    || (group.next !== null && (!Number.isInteger(group.next) || group.next <= boundary || group.count !== 25))
                    || (boundary === 0 && !Number.isInteger(group.total))) throw new Error();
                const cells = append(group.items, group.visitor, group.strict);
                if (boundary === 0) total = group.total;
                boundary = group.next;
                get('[data-range]').textContent = group.count
                    ? format.format(reviewed + 1) + '–' + format.format(reviewed + group.count) : '—';
                reviewed += group.count;
                skipped += group.skipped;
                errors += group.errors;
                progress();
                await checkVisitors(cells);
            } while (auto && boundary !== null);
            status.textContent = boundary === null
                ? (errors ? status.dataset.warning : status.dataset.complete)
                : status.dataset.paused;
        } catch {
            status.textContent = status.dataset.failed;
        } finally {
            running = false;
            pause.hidden = true;
            all.hidden = next.hidden = boundary === null;
            next.disabled = reset.disabled = all.disabled = false;
            reset.hidden = false;
        }
    }

    form.addEventListener('submit', event => {
        event.preventDefault();
        if (running) return;
        if (event.submitter === reset) clear();
        else run(false);
    });
    all.addEventListener('click', () => run(true));
    pause.addEventListener('click', () => {
        auto = false;
        pause.disabled = true;
        status.textContent = status.dataset.pausing;
    });
    clear();
})();
