(function () {
    'use strict';

    function init() {
        initNotices();
        var root = document.getElementById('dci-at-overview');
        if (root) {
            initOverview(root);
        }
    }

    function initNotices() {
        var toggle = document.getElementById('dci-at-notices-toggle');
        var notices = document.getElementById('dci-at-notices');
        if (!toggle || !notices || typeof notices.showModal !== 'function') {
            return;
        }
        toggle.addEventListener('click', function () {
            if (!notices.open) {
                notices.showModal();
                toggle.setAttribute('aria-expanded', 'true');
            }
        });
        notices.querySelector('[data-notices-close]').addEventListener('click', function () {
            notices.close();
        });
        notices.addEventListener('close', function () {
            toggle.setAttribute('aria-expanded', 'false');
            toggle.focus();
        });
    }

    function initOverview(root) {
        var content = root.querySelector('[data-overview-content]');
        var status = root.querySelector('[data-overview-status]');
        var refresh = document.getElementById('dci-at-overview-refresh');
        var refreshing = false;
        var version = 0;

        function setStatus(message) {
            status.textContent = message;
            status.hidden = !message;
        }

        function request(action, params) {
            var body = new URLSearchParams(params || {});
            body.set('action', action);
            body.set('nonce', root.getAttribute('data-nonce'));
            return window.fetch(root.getAttribute('data-ajax-url'), {
                method: 'POST', credentials: 'same-origin', body: body
            }).then(function (response) {
                return response.json().catch(function () {
                    throw new Error('Risposta non disponibile. Ricarica la pagina o riprova.');
                }).then(function (result) {
                    if (!response.ok || !result || !result.success) {
                        throw new Error(result && result.data && result.data.message
                            ? result.data.message : 'Richiesta non riuscita. Ricarica la pagina o riprova.');
                    }
                    return result.data;
                });
            });
        }

        function refreshOverview() {
            if (refreshing) {
                return;
            }
            refreshing = true;
            refresh.disabled = true;
            setStatus('Aggiornamento delle statistiche in corso…');
            request('dci_at_overview_refresh').then(function (result) {
                var openPanel = content.querySelector('[data-overview-panel][open]');
                var openKind = openPanel && openPanel.dataset.overviewPanel;
                if (openPanel) {
                    openPanel.close();
                }
                version += 1;
                content.innerHTML = result.html;
                root.setAttribute('data-snapshot', result.snapshot);
                root.setAttribute('data-refresh', result.stale ? '1' : '0');
                initPanels();
                if (openKind) {
                    content.querySelector('[data-overview-toggle="' + openKind + '"]').click();
                }
                setStatus(result.stale ? 'Sono presenti nuove modifiche. Premi “Aggiorna statistiche” per aggiornare nuovamente il riepilogo.' : 'Statistiche aggiornate.');
            }).catch(function (error) {
                setStatus(error.message || 'Aggiornamento non riuscito. Premi “Aggiorna statistiche” per riprovare.');
            }).finally(function () {
                refreshing = false;
                refresh.disabled = false;
            });
        }

        function initPanels() {
            content.querySelectorAll('[data-overview-toggle]').forEach(function (toggle) {
                var kind = toggle.dataset.overviewToggle;
                var panel = document.getElementById(toggle.getAttribute('aria-controls'));
                var close = panel.querySelector('[data-overview-close]');
                var items = panel.querySelector('[data-overview-items]');
                var listStatus = panel.querySelector('[data-overview-list-status]');
                var pagination = panel.querySelector('[data-overview-pagination]');
                var pageLabel = panel.querySelector('[data-overview-page-label]');
                var previous = panel.querySelector('[data-overview-prev]');
                var next = panel.querySelector('[data-overview-next]');
                var retry = panel.querySelector('[data-overview-list-retry]');
                var currentPage = 0;
                var pages = 1;
                var loading = false;
                var requestedPage = 1;
                var panelVersion = version;

                function loadPage(page) {
                    if (loading || panelVersion !== version) {
                        return;
                    }
                    loading = true;
                    requestedPage = page;
                    retry.hidden = true;
                    previous.disabled = true;
                    next.disabled = true;
                    items.setAttribute('aria-busy', 'true');
                    listStatus.textContent = 'Caricamento elenco…';
                    request('dci_at_overview_sections', {
                        kind: kind, page: String(page), snapshot: root.getAttribute('data-snapshot')
                    }).then(function (result) {
                        if (panelVersion !== version) {
                            return;
                        }
                        items.innerHTML = result.html;
                        items.scrollTop = 0;
                        currentPage = result.page;
                        pages = result.pages;
                        pagination.hidden = pages <= 1;
                        pageLabel.textContent = 'Pagina ' + currentPage + ' di ' + pages;
                        listStatus.textContent = result.total ? 'Pagina ' + currentPage + ' di ' + pages + ' · ' + result.total + ' voci complessive' : '';
                    }).catch(function (error) {
                        if (panelVersion !== version) {
                            return;
                        }
                        listStatus.textContent = error.message || 'Elenco non disponibile. Riprova.';
                        retry.hidden = false;
                    }).finally(function () {
                        loading = false;
                        items.setAttribute('aria-busy', 'false');
                        previous.disabled = currentPage <= 1;
                        next.disabled = currentPage >= pages;
                    });
                }

                toggle.addEventListener('click', function () {
                    if (panel.open) {
                        return;
                    }
                    panel.showModal();
                    toggle.setAttribute('aria-expanded', 'true');
                    if (!currentPage) {
                        loadPage(1);
                    }
                });
                close.addEventListener('click', function () { panel.close(); });
                panel.addEventListener('close', function () {
                    toggle.setAttribute('aria-expanded', 'false');
                    if (toggle.isConnected && !panel.open) {
                        toggle.focus();
                    }
                });
                previous.addEventListener('click', function () { loadPage(currentPage - 1); });
                next.addEventListener('click', function () { loadPage(currentPage + 1); });
                retry.addEventListener('click', function () { loadPage(requestedPage); });
            });

            var pie = content.querySelector('[data-overview-pie]');
            if (pie) {
                var keys = Array.from(content.querySelectorAll('[data-pie-end]'));
                pie.addEventListener('click', function (event) {
                    var rect = pie.getBoundingClientRect();
                    var x = event.clientX - rect.left - rect.width / 2;
                    var y = event.clientY - rect.top - rect.height / 2;
                    if (Math.hypot(x, y) > rect.width / 2) {
                        return;
                    }
                    // Il gradiente CSS inizia in alto e procede in senso orario.
                    var percent = ((Math.atan2(x, -y) / (2 * Math.PI) + 1) % 1) * 100;
                    var key = keys.find(function (button) { return percent < Number(button.dataset.pieEnd); });
                    if (key) {
                        key.focus({ preventScroll: true });
                        key.click();
                    }
                });
            }
        }

        if (!window.fetch || !window.URLSearchParams || !window.HTMLDialogElement ||
            typeof HTMLDialogElement.prototype.showModal !== 'function') {
            refresh.disabled = true;
            setStatus('Usa un browser aggiornato per consultare e aggiornare le statistiche.');
            return;
        }
        initPanels();
        refresh.addEventListener('click', refreshOverview);
        if (root.getAttribute('data-refresh') === '1') {
            refreshOverview();
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
}());
