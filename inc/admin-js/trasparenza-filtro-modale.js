/* Filtro avanzato: il select nativo rimane disponibile senza JavaScript. */
(function () {
    'use strict';
    function init() {
    // L'anteprima appartiene alla colonna Titolo, non ai link delle azioni.
    const previewData = document.getElementById('dci-at-list-descriptions');
    if (previewData) {
        try {
            const descriptions = JSON.parse(previewData.textContent);
            Object.entries(descriptions).forEach(([id, value]) => {
                if (!/^[0-9]+$/.test(id) || typeof value !== 'string' || !value) return;
                const row = document.getElementById('post-' + id);
                const title = row && row.querySelector('td.column-title strong');
                if (!title || row.querySelector('.dci-at-list-description')) return;
                const preview = document.createElement('span');
                preview.className = 'dci-at-list-description';
                preview.textContent = value;
                title.insertAdjacentElement('afterend', preview);
            });
        } catch (error) {
            // Un'anteprima non valida non deve interrompere il filtro.
        }
    }
    const source = document.getElementById('dci-at-list-term');
    const dialog = document.getElementById('dci-at-filter-dialog');
    const trigger = document.getElementById('dci-at-modal-trigger');
    if (!source || !dialog || !trigger || !source.form || typeof dialog.showModal !== 'function') return;
    const form = source.form;
    const byId = id => document.getElementById(id);
    const results = byId('dci-at-modal-results');
    const search = byId('dci-at-modal-search');
    const status = byId('dci-at-modal-status');
    const order = byId('dci-at-modal-order');
    const guide = byId('dci-at-modal-guide');
    const docPanel = byId('dci-at-document-filters');
    const docFields = Array.from(dialog.querySelectorAll('[data-document-key]'));
    const committedFields = new Map(Array.from(form.querySelectorAll('[data-dci-document-filter]')).map(el => [el.name, el]));
    const period = byId('dci-at-document-period');
    const from = byId('dci-at-document-from');
    const to = byId('dci-at-document-to');
    const documentError = byId('dci-at-document-error');
    let resetNative = false;
    function documentCount() {
        return Number(!!(from.value || to.value)) + docFields.filter(el => el !== from && el !== to && el.value !== '').length;
    }
    function validateDocuments() {
        let message = '';
        if (from.value && to.value && from.value > to.value) {
            message = 'La data iniziale non può essere successiva alla data finale.';
        } else if (docFields.some(el => !el.validity.valid)) {
            message = 'Verifica che gli anni siano espressi con quattro cifre e che le date siano valide.';
        }
        documentError.textContent = message;
        documentError.hidden = !message;
        byId('dci-at-modal-apply').disabled = !!message;
        byId('dci-at-document-count').textContent = documentCount() + ' attivi';
        return !message;
    }
    function restoreDocuments() {
        docFields.forEach(el => { el.value = committedFields.get(el.dataset.documentKey)?.value || ''; });
        period.value = 'custom';
        resetNative = false;
        docPanel.open = true;
        validateDocuments();
    }
    function formatDate(date) {
        return date.toISOString().slice(0,10);
    }
    period.addEventListener('change', () => {
        if (period.value === 'custom') return;
        // I periodi rapidi usano la data locale del sito WordPress.
        const today = new Date(docPanel.dataset.today + 'T00:00:00Z');
        const start = new Date(today.getTime());
        if (period.value === '7' || period.value === '30') {
            start.setUTCDate(start.getUTCDate() - (Number(period.value) - 1));
        } else if (period.value === 'month') {
            start.setUTCDate(1);
        } else if (period.value === 'year') {
            start.setUTCMonth(0,1);
        }
        from.value = formatDate(start);
        to.value = formatDate(today);
        validateDocuments();
    });
    docFields.forEach(el => el.addEventListener('input', () => {
        if (el === from || el === to) period.value = 'custom';
        validateDocuments();
    }));
    // SVG della stessa libreria Bootstrap Italia utilizzata dal tema.
    const paths = {"filter":["M14 22h-1v-8.6L20 3H4l7 10.4V22h-1v-8.4L2 2h20l-8 11.6V22z"],"root":["M21 2H3v4h1v16h16V6h1V2zm-2 19H5V6h14v15zm1-16H4V3h16v2z","M8 8h8v1H8z"],"branch":["M20 6h-8l-2-2H4c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V8c0-1.1-.9-2-2-2zm1 12c.1.5-.3.9-.8 1H4c-.5.1-.9-.3-1-.8V6c-.1-.5.3-.9.8-1h5.8l1.7 1.7.3.3H20c.5-.1.9.3 1 .8V18zM4 8h16v1H4V8z"],"leaf":["M14.7 2H6.5C5.7 2 5 2.7 5 3.5v17c0 .8.7 1.5 1.5 1.5h11c.8 0 1.5-.7 1.5-1.5V6.3L14.7 2zm.3 1.7L17.3 6h-1.8c-.3 0-.5-.2-.5-.5V3.7zM17.5 21h-11c-.3 0-.5-.2-.5-.5v-17c0-.3.2-.5.5-.5H14v2.5c0 .8.7 1.5 1.5 1.5H18v13.5c0 .3-.2.5-.5.5zM8 9h8v1H8V9zm0 2h8v1H8v-1zm0 2h4v1H8v-1z"],"hidden":["M15 12c0-.7-.3-1.4-.7-1.9l.4-1.1c.8.8 1.3 1.9 1.3 3 0 2.2-1.7 3.9-3.9 4l.4-1.1c1.4-.2 2.5-1.4 2.5-2.9zM3.1 12C4.8 8.6 8.2 6.5 12 6.5h.4l.4-.9H12c-4.1 0-7.9 2.3-9.8 6L2 12l.2.5c1.3 2.5 3.5 4.4 6.1 5.3l.3-.9C6.2 16 4.2 14.3 3.1 12zm18.7-.5c-1.3-2.5-3.5-4.4-6.1-5.3l-.3.9c2.4.9 4.4 2.6 5.5 4.9a9.88 9.88 0 01-8.9 5.5h-.4l-.4.9h.8c4.1 0 7.9-2.3 9.8-6l.2-.4-.2-.5zM11.5 9.1l.4-1.1C9.7 8.1 8 9.8 8 12c0 1.1.5 2.2 1.3 3l.4-1.1c-.4-.5-.7-1.2-.7-1.9 0-1.5 1.1-2.7 2.5-2.9zm3.1-5.7L8.5 20.3l.9.3 6.1-16.9-.9-.3z"],"custom":["M12 7.5c-2.5 0-4.5 2-4.5 4.5s2 4.5 4.5 4.5 4.5-2 4.5-4.5-2-4.5-4.5-4.5zm0 8c-1.9 0-3.5-1.6-3.5-3.5s1.6-3.5 3.5-3.5 3.5 1.6 3.5 3.5-1.6 3.5-3.5 3.5zm9.8-1.6c.1-.6.2-1.3.2-1.9 0-.6-.1-1.3-.2-1.9l-2.1-.3c-.2-.6-.4-1.2-.7-1.7l1.3-1.7c-.7-1.1-1.6-2-2.7-2.7L15.9 5l-1.7-.7-.3-2.1L12 2l-1.9.2-.3 2.1-1.7.7-1.7-1.3c-1.1.7-2 1.6-2.7 2.7L5 8.1c-.3.5-.5 1.1-.7 1.7l-2.1.3c-.1.6-.2 1.3-.2 1.9 0 .6.1 1.3.2 1.9l2.1.3c.2.6.4 1.2.7 1.7l-1.3 1.7c.7 1.1 1.6 2 2.7 2.7L8.1 19l1.7.7.3 2.1 1.9.2 1.9-.2.3-2.1 1.7-.7 1.7 1.3c1.1-.7 2-1.6 2.7-2.7L19 15.9c.3-.5.5-1.1.7-1.7l2.1-.3zm-2.9-.7l-.2.7c-.1.5-.3 1-.6 1.5l-.3.6.4.5.8 1.1c-.4.5-.9 1-1.4 1.4l-1.1-.8-.5-.4-.6.3c-.5.3-1 .5-1.5.6l-.7.2v.7l-.2 1.3h-2l-.2-1.3v-.7l-.7-.2c-.5-.1-1-.3-1.5-.6l-.6-.3-.5.4-1.1.8c-.5-.4-1-.9-1.4-1.4l.8-1.1.4-.5-.3-.6c-.3-.5-.5-1-.6-1.5l-.2-.7h-.7L3.1 13c-.1-.3-.1-.7-.1-1 0-.3 0-.7.1-1l1.3-.2h.7l.2-.7c.1-.5.3-1 .6-1.5l.3-.6-.4-.5L5 6.4 6.4 5l1.1.8.5.4.6-.3c.5-.3 1-.5 1.5-.6l.7-.2v-.7l.2-1.3h2l.2 1.3v.7l.7.2c.5.1 1 .3 1.5.6l.6.3.5-.4 1.1-.8c.5.4 1 .9 1.4 1.4l-.8 1.1-.4.5.3.6c.3.5.5 1 .6 1.5l.2.7h.7l1.3.2c.1.3.1.7.1 1 0 .3 0 .7-.1 1l-1.3.2h-.7z"],"external":["M21 3v6h-1V4.7l-7.6 7.7-.8-.8L19.3 4H15V3h6zm-4 16.5c0 .3-.2.5-.5.5h-12c-.3 0-.5-.2-.5-.5v-12c0-.3.2-.5.5-.5H12V6H4.5C3.7 6 3 6.7 3 7.5v12c0 .8.7 1.5 1.5 1.5h12c.8 0 1.5-.7 1.5-1.5V12h-1v7.5z"],"search":["M21.9 21.1L16 15.3c1.3-1.5 2-3.4 2-5.3 0-4.4-3.6-8-8-8s-8 3.6-8 8 3.6 8 8 8c1.9 0 3.8-.7 5.3-2l5.8 5.9.8-.8zM10 17c-3.9 0-7-3.1-7-7s3.1-7 7-7 7 3.1 7 7-3.1 7-7 7z"],"check":["M9.6 16.9L4 11.4l.8-.7 4.8 4.8 8.5-8.4.7.7-9.2 9.1z"],"info":["M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10 10-4.5 10-10S17.5 2 12 2zm0 19c-5 0-9-4-9-9s4-9 9-9 9 4 9 9-4 9-9 9zm-.7-15h1.5v2h-1.5V6zm0 3h1.5v9h-1.5V9z"],"close":["M12.7 12l3.7 3.6-.8.8-3.6-3.7-3.6 3.7-.8-.8 3.7-3.6-3.7-3.6.8-.8 3.6 3.7 3.6-3.7.8.8-3.7 3.6z"],"reset":["M21 12c0 5-4 9-9 9s-9-4-9-9 4-9 9-9c2.4 0 4.7.9 6.4 2.6.4.4.8.9 1.1 1.4h-4v1H21V2.5h-1V6c-.3-.4-.6-.7-.9-1.1C15.2 1 8.8 1 4.9 4.9S1 15.2 4.9 19.1s10.2 3.9 14.1 0c1.9-1.9 2.9-4.4 2.9-7.1H21z"],"chevron":["M9.8 17.2l-.8-.7 4.9-4.9L9 6.7l.8-.7 5.6 5.6z"]};
    
    function icon(name) {
        const ns = 'http://www.w3.org/2000/svg';
        const svg = document.createElementNS(ns, 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('focusable', 'false');
        svg.classList.add('dci-at-modal-icon');
        (paths[name] || []).forEach(d => {
            const p = document.createElementNS(ns, 'path');
            p.setAttribute('d', d);
            svg.appendChild(p);
        });
        return svg;
    }
    const nodes = [], map = new Map(), stack = [];
    const normalize = value => String(value).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('it');
    for (const option of source.options) {
        if (option.value === '0') continue;
        const level = Number(option.dataset.level) || 1;
        while (stack.length && stack[stack.length - 1].level >= level) stack.pop();
        const parent = stack.length ? stack[stack.length - 1] : null;
        const n = { id: option.value, name: option.dataset.name, path: option.dataset.path,
            level, parent, children: [], hidden: !!option.dataset.hidden,
            custom: !!option.dataset.custom, external: !!option.dataset.external };
        n.normalized = normalize(n.path);
        if (parent) parent.children.push(n);
        nodes.push(n); map.set(n.id, n); stack.push(n);
    }
    const initial = new Set(Array.from(source.selectedOptions).map(o => o.value).filter(id => map.has(id)));
    let selected = new Set(initial), expanded = new Set(), collapsedDuringSearch = new Set();
    function stateMatches(n, value) {
        return value === 'all' || (value === 'visible' ? !n.hidden : !!n[value]);
    }
    function resetExpanded() {
        expanded = new Set(nodes.filter(n => n.level === 1 && n.children.length).map(n => n.id));
        selected.forEach(id => {
            let n = map.get(id);
            while (n && n.parent) { n = n.parent; expanded.add(n.id); }
        });
        collapsedDuringSearch.clear();
    }
    function updateSelection() {
        byId('dci-at-modal-selection-count').querySelector('strong').textContent = selected.size;
    }
    function renderSummary(matches) {
        const hidden = matches.filter(n => n.hidden).length;
        const custom = matches.filter(n => !n.hidden && n.custom).length;
        const visible = matches.length - hidden - custom;
        byId('dci-at-modal-found').textContent = matches.length;
        dialog.querySelector('[data-summary="visible"]').textContent = visible;
        dialog.querySelector('[data-summary="hidden"]').textContent = hidden;
        dialog.querySelector('[data-summary="custom"]').textContent = custom;
        const v = matches.length ? 100 * visible / matches.length : 0;
        const h = matches.length ? 100 * (visible + hidden) / matches.length : 0;
        const donut = dialog.querySelector('.dci-at-modal-donut');
        donut.style.background = matches.length ? 'conic-gradient(#086bd8 0 ' + v + '%, #a5b3c6 ' + v + '% ' + h + '%, #8644ca ' + h + '% 100%)' : '#e1e7ef';
        byId('dci-at-modal-result-status').textContent = matches.length + ' voci trovate';
    }
    function setStatus(value) {
        status.value = value;
        dialog.querySelectorAll('[data-status]').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.status === value)));
        collapsedDuringSearch.clear();
        render();
    }
    function render(focusId) {
        const query = normalize(search.value.trim());
        const filtered = query !== '' || status.value !== 'all';
        const tree = order.value === 'tree';
        const matched = nodes.filter(n => (!query || n.normalized.includes(query)) && stateMatches(n, status.value));
        const matchedIds = new Set(matched.map(n => n.id));
        const included = new Set(matchedIds);
        const counts = new Map();
        matched.forEach(n => {
            for (let p = n.parent; p; p = p.parent) {
                included.add(p.id);
                counts.set(p.id, (counts.get(p.id) || 0) + 1);
            }
        });
        const data = tree ? nodes : matched.slice().sort((a,b) => a.name.localeCompare(b.name, 'it', {sensitivity:'base',numeric:true}) || a.path.localeCompare(b.path, 'it'));
        const isOpen = n => filtered ? !collapsedDuringSearch.has(n.id) : expanded.has(n.id);
        const fragment = document.createDocumentFragment();
        for (const n of data) {
            if (tree && !included.has(n.id)) continue;
            if (tree) {
                let skip = false;
                for (let p = n.parent; p; p = p.parent) if (!isOpen(p)) { skip = true; break; }
                if (skip) continue;
            }
            const branch = tree && n.children.some(c => included.has(c.id));
            const row = document.createElement('div');
            row.className = 'dci-at-modal-row level-' + Math.min(n.level,5);
            row.style.setProperty('--indent', (tree ? (n.level - 1) * 20 : 0) + 'px');
            row.classList.toggle('is-hidden', n.hidden);
            row.classList.toggle('is-custom', n.custom);
            row.classList.toggle('is-selected', selected.has(n.id));
            row.classList.toggle('is-context', !matchedIds.has(n.id));
            const toggle = document.createElement(branch ? 'button' : 'span');
            toggle.className = 'dci-at-modal-toggle';
            if (branch) {
                toggle.type = 'button'; toggle.dataset.toggle = n.id;
                toggle.setAttribute('aria-expanded', String(isOpen(n)));
                toggle.setAttribute('aria-label', (isOpen(n) ? 'Comprimi ' : 'Espandi ') + n.name);
                toggle.append(icon('chevron'));
            }
            const label = document.createElement('label');
            label.className = 'dci-at-modal-category';
            label.title = n.path;
            const check = document.createElement('input');
            check.type = 'checkbox'; check.checked = selected.has(n.id);
            check.dataset.term = n.id; check.disabled = !matchedIds.has(n.id);
            check.setAttribute('aria-label', n.path + (n.hidden ? ', nascosta' : '') + (n.custom ? ', personalizzata' : '') + (n.external ? ', collegamento esterno' : ''));
            const name = document.createElement('span');
            name.className = 'dci-at-modal-name'; name.textContent = n.name;
            if (!tree && n.parent) {
                const sub = document.createElement('small'); sub.textContent = n.parent.path;
                name.append(sub);
            }
            label.append(check, icon(n.children.length ? 'branch' : 'leaf'), name);
            const extras = document.createElement('span');
            extras.className = 'dci-at-modal-row-extras';
            for (const [flag, text] of [['hidden','Nascosta'],['custom','Personalizzata'],['external','Collegamento esterno']]) {
                if (!n[flag]) continue;
                const state = document.createElement('span');
                state.className = 'dci-at-modal-state state-' + flag; state.title = text;
                state.append(icon(flag)); extras.append(state);
            }
            if (branch) {
                const count = document.createElement('span'); count.className = 'dci-at-modal-branch-count';
                count.textContent = counts.get(n.id) || 0;
                count.title = 'Sottocategorie corrispondenti'; extras.append(count);
            }
            row.append(toggle, label, extras); fragment.append(row);
        }
        if (!matched.length) {
            const empty = document.createElement('p'); empty.className = 'dci-at-modal-empty';
            empty.textContent = 'Nessuna categoria corrisponde ai filtri di ricerca.'; fragment.append(empty);
        }
        results.replaceChildren(fragment);
        renderSummary(matched); updateSelection();
        if (focusId) {
            const button = Array.from(results.querySelectorAll('[data-toggle]')).find(b => b.dataset.toggle === focusId);
            if (button) button.focus({preventScroll:true});
        }
    }
    results.addEventListener('click', event => {
        const b = event.target.closest('[data-toggle]');
        if (!b) return;
        const id = b.dataset.toggle;
        if (search.value.trim() || status.value !== 'all') {
            if (collapsedDuringSearch.has(id)) collapsedDuringSearch.delete(id); else collapsedDuringSearch.add(id);
        } else if (expanded.has(id)) expanded.delete(id); else expanded.add(id);
        render(id);
    });
    results.addEventListener('change', event => {
        const check = event.target;
        if (!check.matches('input[data-term]')) return;
        if (check.checked) selected.add(check.dataset.term); else selected.delete(check.dataset.term);
        check.closest('.dci-at-modal-row').classList.toggle('is-selected', check.checked);
        updateSelection();
    });
    dialog.querySelectorAll('[data-icon]').forEach(el => el.prepend(icon(el.dataset.icon)));
    dialog.querySelectorAll('[data-count]').forEach(el => {
        el.textContent = nodes.filter(n => stateMatches(n,el.dataset.count)).length;
    });
    dialog.querySelectorAll('[data-status]').forEach(b => b.addEventListener('click', () => setStatus(b.dataset.status)));
    status.addEventListener('change', () => setStatus(status.value));
    search.addEventListener('input', () => { collapsedDuringSearch.clear(); render(); });
    order.addEventListener('change', render.bind(null, null));
    byId('dci-at-modal-help').setAttribute('aria-controls', guide.id);
    byId('dci-at-modal-help').setAttribute('aria-expanded', 'false');
    byId('dci-at-modal-help').addEventListener('click', e => {
        guide.hidden = !guide.hidden; e.currentTarget.setAttribute('aria-expanded', String(!guide.hidden));
    });
    byId('dci-at-modal-reset').addEventListener('click', () => {
        selected.clear(); search.value = ''; order.value = 'tree'; resetExpanded(); setStatus('all');
        docFields.forEach(el => { el.value = ''; });
        period.value = 'custom'; resetNative = true; validateDocuments();
    });
    dialog.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => dialog.close()));
    dialog.addEventListener('close', () => {
        document.body.classList.remove('dci-at-modal-open'); trigger.focus();
    });
    trigger.querySelector('.dci-at-modal-trigger-icon').append(icon('filter'));
    restoreDocuments();
    const activeCount = initial.size + documentCount();
    if (activeCount) byId('dci-at-modal-trigger-label').textContent = 'Filtra voci di Trasparenza (' + activeCount + ')';
    // Campo compatto nel form GET, con fallback select multiplo senza JS.
    const field = document.createElement('input');
    field.type = 'hidden'; field.name = 'dci_at_terms'; field.value = Array.from(initial).join(',') || '0';
    form.append(field);
    source.disabled = true; source.hidden = true;
    const fallbackLabel = form.querySelector('label[for="dci-at-list-term"]');
    if (fallbackLabel) fallbackLabel.hidden = true;
    document.body.append(dialog);
    trigger.hidden = false;
    trigger.setAttribute('aria-haspopup','dialog');
    trigger.setAttribute('aria-controls', dialog.id);
    trigger.addEventListener('click', () => {
        selected = new Set(initial); search.value = ''; order.value = 'tree'; resetExpanded(); setStatus('all');
        restoreDocuments();
        dialog.showModal(); document.body.classList.add('dci-at-modal-open'); search.focus();
    });
    byId('dci-at-modal-apply').addEventListener('click', () => {
        if (!validateDocuments()) { docPanel.open = true; return; }
        // Navigazione GET dedicata: non può attivare accidentalmente un'azione massiva.
        const url = new URL(window.location.href);
        const params = url.searchParams;
        for (const key of Array.from(params.keys())) {
            if (['action','action2','post','post[]','_wpnonce','_wp_http_referer','paged','dci_at_term','tipi_cat_amm_trasp','dci_at_terms[]','filter_action','doaction','doaction2','delete_all','delete_all2','ids','updated','deleted','trashed','untrashed','locked','skipped'].includes(key) || key.startsWith('dci_at_move_') || ['dci_at_moved','dci_at_unchanged','dci_at_skipped','dci_at_missing_year','dci_at_failed'].includes(key)) params.delete(key);
        }
        const formData = new FormData(form);
        for (const key of ['s','m','post_status','post_type','orderby','order','mode']) {
            if (formData.has(key)) {
                const value = String(formData.get(key));
                if (value) params.set(key,value); else params.delete(key);
            }
        }
        params.set('post_type','elemento_trasparenza');
        params.set('dci_at_terms',Array.from(selected).join(',') || '0');
        for (const [key] of committedFields) params.delete(key);
        docFields.forEach(el => { if (el.value) params.set(el.dataset.documentKey,el.value); });
        if (resetNative) { params.delete('m'); params.delete('author'); params.delete('author_name'); }
        dialog.close();
        window.location.assign(url.toString());
    });
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, {once:true});
    } else {
        init();
    }
})();
