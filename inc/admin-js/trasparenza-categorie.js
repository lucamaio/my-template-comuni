/* global dciAtTermAdmin */
jQuery(function ($) {
    'use strict';

    const labels = dciAtTermAdmin;
    const toolbar = document.getElementById('dci-at-term-toolbar');
    const headingEnd = document.querySelector('.wrap .wp-header-end');
    if (toolbar && headingEnd) {
        headingEnd.after(toolbar);
    }

    const addForm = document.getElementById('addtag');
    const form = addForm || document.getElementById('edittag');
    const settings = form?.querySelector('.dci-at-term-settings');
    const parent = form?.querySelector('[name="parent"]');
    const childLink = settings?.querySelector('[data-dci-at-child-link]');
    const notApplicable = settings?.querySelector('[name="obbligo_non_applicabile"]');
    const message = document.getElementById('dci-at-not-applicable-message');
    let retryWithoutAjax = false;

    function updateFields() {
        if (childLink && parent) {
            childLink.hidden = Number(parent.value) <= 0;
        }
        if (message && notApplicable) {
            message.hidden = !notApplicable.checked;
        }
    }

    parent?.addEventListener('change', updateFields);
    notApplicable?.addEventListener('change', updateFields);
    updateFields();

    // Il gestore nativo dell'aggiunta resta bloccato dopo un errore di trasporto.
    addForm?.querySelector('#submit')?.addEventListener('click', function (event) {
        if (retryWithoutAjax) {
            event.stopImmediatePropagation();
        }
    }, true);

    const stack = document.createElement('aside');
    stack.className = 'dci-at-term-notifications';
    stack.setAttribute('aria-label', labels.notifications);
    stack.hidden = true;
    document.body.append(stack);

    function makeLiveRegion(priority) {
        const region = document.createElement('div');
        region.className = 'screen-reader-text';
        region.setAttribute('aria-live', priority);
        region.setAttribute('aria-atomic', 'true');
        document.body.append(region);
        return region;
    }

    const polite = makeLiveRegion('polite');
    const assertive = makeLiveRegion('assertive');
    const icons = { success: 'yes-alt', info: 'info-outline', warning: 'warning', error: 'dismiss' };

    function showToast(type, content) {
        const toast = document.createElement('div');
        toast.className = `dci-at-term-toast is-${type}`;

        const icon = document.createElement('span');
        icon.className = `dci-at-term-toast__icon dashicons dashicons-${icons[type]}`;
        icon.setAttribute('aria-hidden', 'true');

        const title = document.createElement('strong');
        title.textContent = labels[type];
        const body = document.createElement('div');
        body.className = 'dci-at-term-toast__message';
        body.append(content);
        const text = document.createElement('div');
        text.append(title, body);

        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'dci-at-term-toast__close';
        close.setAttribute('aria-label', labels.dismiss);
        const closeIcon = document.createElement('span');
        closeIcon.className = 'dashicons dashicons-no-alt';
        closeIcon.setAttribute('aria-hidden', 'true');
        close.append(closeIcon);

        toast.append(icon, text, close);
        stack.append(toast);
        stack.hidden = false;

        const urgent = type === 'error' || type === 'warning';
        const live = urgent ? assertive : polite;
        live.textContent = '';
        requestAnimationFrame(function () {
            live.textContent = `${title.textContent}. ${body.textContent.trim()}`;
        });

        const returnFocus = document.activeElement;
        let remaining = urgent ? 9000 : 6000;
        let startedAt;
        let timer;

        function dismiss() {
            clearTimeout(timer);
            document.removeEventListener('visibilitychange', updateTimer);
            const hasFocus = toast.contains(document.activeElement);
            toast.remove();
            stack.hidden = !stack.childElementCount;
            if (hasFocus) {
                const target = returnFocus?.isConnected && returnFocus !== document.body && !returnFocus.closest('.dci-at-term-toast')
                    ? returnFocus
                    : form?.querySelector('.term-name-wrap input');
                target?.focus();
            }
        }

        function updateTimer() {
            if (timer !== undefined) {
                clearTimeout(timer);
                remaining = Math.max(0, remaining - (performance.now() - startedAt));
                timer = undefined;
            }
            if (toast.isConnected && !document.hidden && !toast.matches(':hover, :focus-within')) {
                startedAt = performance.now();
                timer = setTimeout(dismiss, remaining);
            }
        }

        close.addEventListener('click', dismiss);
        ['mouseenter', 'mouseleave', 'focusin'].forEach((event) => toast.addEventListener(event, updateTimer));
        toast.addEventListener('focusout', () => setTimeout(updateTimer, 0));
        document.addEventListener('visibilitychange', updateTimer);
        updateTimer();
    }

    function convertNotice(notice) {
        const type = notice.matches('.notice-error, .error') ? 'error'
            : notice.matches('.notice-warning') ? 'warning'
            : notice.matches('.notice-info') ? 'info' : 'success';
        notice.querySelector('.notice-dismiss')?.remove();
        const content = document.createDocumentFragment();
        content.append(...notice.childNodes);
        notice.remove();
        showToast(type, content);
    }

    const pageNotice = document.querySelector('.wrap #message.notice, .wrap #message.updated, .wrap #message.error');
    const maintenanceNotice = document.querySelector('[data-dci-at-feedback]');
    if (pageNotice || maintenanceNotice) {
        const url = new URL(window.location.href);
        if (pageNotice) {
            convertNotice(pageNotice);
            url.searchParams.delete('message');
            url.searchParams.delete('error');
        }
        if (maintenanceNotice) {
            convertNotice(maintenanceNotice);
            url.searchParams.delete('dci_empty_terms_reset');
        }
        window.history.replaceState(window.history.state, '', url);
    }

    $(document).on('ajaxComplete.dciAtTermAdmin', function (event, xhr, request) {
        const params = new URLSearchParams(request.data);
        const action = params.get('action');
        if (params.get('taxonomy') !== labels.taxonomy || !['add-tag', 'delete-tag', 'inline-save-tax'].includes(action)) {
            return;
        }

        const statusOK = xhr.status >= 200 && xhr.status < 300;
        const response = xhr.responseText?.trim() || '';
        const ajaxNotice = document.querySelector('#ajax-response .notice, #ajax-response .error, #ajax-response .updated');
        if (action === 'add-tag' && statusOK && xhr.responseXML?.querySelector('response > term')) {
            settings?.querySelectorAll('input:not([type="hidden"]), textarea').forEach((field) => {
                if (field.type === 'checkbox') {
                    field.checked = field.defaultChecked;
                } else {
                    field.value = field.defaultValue;
                }
            });
            updateFields();
            if (ajaxNotice) {
                convertNotice(ajaxNotice);
            } else {
                showToast('success', labels.added);
            }
        } else if (action === 'delete-tag' && statusOK && response === '1') {
            showToast('success', labels.deleted);
        } else if (action === 'inline-save-tax' && statusOK && /<tr\b/i.test(response)) {
            showToast('success', labels.updated);
        } else if (ajaxNotice && action !== 'inline-save-tax') {
            convertNotice(ajaxNotice);
        } else {
            const inlineError = document.getElementById(`edit-${params.get('tax_ID')}`)
                ?.querySelector('.notice-error:not(.hidden) .error');
            showToast('error', inlineError?.textContent.trim() || labels.failed);
        }

        if (!statusOK && action === 'add-tag') {
            retryWithoutAjax = true;
            addForm?.querySelector('.submit .spinner')?.classList.remove('is-active');
        }
    });
});
