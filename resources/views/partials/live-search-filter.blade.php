<!-- Global Real-Time Live Search & Filter Engine -->
<div id="mcLiveProgressBar" class="mc-live-progress-bar" aria-hidden="true"></div>

<style>
.mc-live-progress-bar {
    position: fixed;
    top: 0;
    left: 0;
    height: 2.5px;
    width: 0%;
    z-index: 10999;
    pointer-events: none;
    opacity: 0;
    background: linear-gradient(90deg, var(--color-primary, #14532D), var(--color-accent, #059669), var(--color-copper, #C2410C));
    transition: opacity 0.18s ease, width 0.25s ease;
    box-shadow: 0 0 8px rgba(5, 150, 105, 0.35);
}

.mc-live-progress-bar.is-loading {
    opacity: 1;
    width: 72%;
    animation: mcLiveBarPulse 1.3s ease-in-out infinite;
}

.mc-live-progress-bar.is-done {
    opacity: 0;
    width: 100%;
    transition: width 0.18s ease, opacity 0.28s ease 0.08s;
}

@keyframes mcLiveBarPulse {
    0% { width: 22%; }
    50% { width: 76%; }
    100% { width: 88%; }
}

.mc-live-updating {
    opacity: 0.58 !important;
    transition: opacity 0.14s ease !important;
    pointer-events: none !important;
}

.mc-live-spinner {
    display: inline-block;
    width: 0.85em;
    height: 0.85em;
    border: 2px solid currentColor;
    border-right-color: transparent;
    border-radius: 50%;
    animation: mcLiveSpin 0.6s linear infinite;
    vertical-align: -0.1em;
}

@keyframes mcLiveSpin {
    to { transform: rotate(360deg); }
}
</style>

<script>
(function() {
    if (window.__mcLiveFilterInitialized) {
        return;
    }
    window.__mcLiveFilterInitialized = true;

    const DEBOUNCE_MS = 250;
    const EXCLUDED_ACTION_PATTERN = /\/(export|download|pdf|csv|excel|print|receipt|certificate)(\/|\?|$)/i;
    const TEXT_INPUT_TYPES = new Set(['text', 'search', 'email', 'tel', 'number', 'url']);
    const INSTANT_INPUT_TYPES = new Set(['date', 'month', 'week', 'time', 'datetime-local', 'checkbox', 'radio']);
    const PRESERVED_TAGS = new Set(['SCRIPT', 'STYLE', 'LINK', 'META']);
    const PRESERVED_IDS = new Set(['toast-container', 'mcLiveProgressBar']);

    let activeController = null;
    let requestCounter = 0;
    let debounceTimer = null;
    let isComposing = false;
    let lastAppliedUrl = normalizeUrl(window.location.href);
    let currentSpinnerBtn = null;
    let currentSpinnerOriginalHtml = null;

    function getMainRoot() {
        return document.querySelector('main.content-wrapper') || document.querySelector('main');
    }

    function getProgressBar() {
        return document.getElementById('mcLiveProgressBar');
    }

    function normalizeUrl(rawUrl) {
        try {
            const u = new URL(rawUrl, window.location.origin);
            const entries = Array.from(u.searchParams.entries()).filter(([, v]) => v !== '');
            entries.sort((a, b) => a[0].localeCompare(b[0]) || a[1].localeCompare(b[1]));
            u.search = '';
            entries.forEach(([k, v]) => u.searchParams.append(k, v));
            u.hash = '';
            return u.toString();
        } catch (e) {
            return rawUrl;
        }
    }

    function isEligibleForm(form) {
        if (!form || form.nodeType !== 1 || form.tagName !== 'FORM') {
            return false;
        }
        const main = getMainRoot();
        if (!main || !main.contains(form)) {
            return false;
        }
        if (form.getAttribute('data-live-filter') === 'false' || form.hasAttribute('data-no-live-filter')) {
            return false;
        }
        if (form.closest('.modal')) {
            return false;
        }
        const method = (form.getAttribute('method') || 'GET').toUpperCase();
        if (method !== 'GET') {
            return false;
        }
        if (form.getAttribute('target') === '_blank') {
            return false;
        }
        const actionAttr = form.getAttribute('action') || window.location.href;
        if (EXCLUDED_ACTION_PATTERN.test(actionAttr)) {
            return false;
        }
        try {
            const parsedAction = new URL(actionAttr, window.location.origin);
            if (parsedAction.origin !== window.location.origin) {
                return false;
            }
            if (EXCLUDED_ACTION_PATTERN.test(parsedAction.pathname)) {
                return false;
            }
        } catch (e) {
            return false;
        }
        const hasControl = form.querySelector(
            'select[name], input[name]:not([type="hidden"]):not([type="submit"]):not([type="button"]):not([type="reset"])'
        );
        return Boolean(hasControl);
    }

    function isTextControl(el) {
        if (!el || el.tagName !== 'INPUT') {
            return false;
        }
        return TEXT_INPUT_TYPES.has((el.type || 'text').toLowerCase());
    }

    function isInstantControl(el) {
        if (!el) {
            return false;
        }
        if (el.tagName === 'SELECT') {
            return true;
        }
        if (el.tagName === 'INPUT') {
            return INSTANT_INPUT_TYPES.has((el.type || '').toLowerCase());
        }
        return false;
    }

    function buildFormUrl(form) {
        const actionAttr = form.getAttribute('action') || window.location.href;
        const url = new URL(actionAttr, window.location.origin);
        url.search = '';
        const formData = new FormData(form);
        for (const [key, value] of formData.entries()) {
            if (key === 'page') {
                continue;
            }
            const strVal = typeof value === 'string' ? value : '';
            if (strVal === '') {
                continue;
            }
            url.searchParams.append(key, strVal);
        }
        return url.toString();
    }

    function getFormActionKey(form) {
        try {
            const u = new URL(form.getAttribute('action') || window.location.href, window.location.origin);
            return u.origin + u.pathname;
        } catch (e) {
            return form.getAttribute('action') || '';
        }
    }

    function isPreservedElement(el) {
        if (!el || el.nodeType !== 1) {
            return false;
        }
        if (PRESERVED_TAGS.has(el.tagName)) {
            return true;
        }
        if (el.id && PRESERVED_IDS.has(el.id)) {
            return true;
        }
        if (el.hasAttribute('data-live-preserve')) {
            return true;
        }
        return false;
    }

    function isResetLink(el) {
        if (!el || el.tagName !== 'A' || !el.hasAttribute('href')) {
            return false;
        }
        if (el.hasAttribute('data-live-reset')) {
            return true;
        }
        const text = (el.textContent || '').replace(/\s+/g, ' ').trim().toLowerCase();
        const title = (el.getAttribute('title') || '').trim().toLowerCase();
        return /^(clear|clear all|clear filters?|reset|reset all|reset filters?)$/.test(text)
            || /\b(clear all filters|reset filters)\b/.test(title);
    }

    function markSiblingsUpdating(anchorForm, isUpdating) {
        const main = getMainRoot();
        if (!main) {
            return;
        }

        const targets = new Set();
        if (anchorForm && main.contains(anchorForm)) {
            let cursor = anchorForm;
            while (cursor && cursor !== main) {
                const parent = cursor.parentElement;
                if (!parent) break;
                for (const child of parent.children) {
                    if (child === cursor || isPreservedElement(child)) continue;
                    targets.add(child);
                }
                cursor = parent;
            }
        } else {
            for (const child of main.children) {
                if (isPreservedElement(child)) continue;
                targets.add(child);
            }
        }

        document.querySelectorAll('.mc-live-updating').forEach((el) => {
            if (!isUpdating || !targets.has(el)) {
                el.classList.remove('mc-live-updating');
            }
        });

        if (isUpdating) {
            targets.forEach((el) => el.classList.add('mc-live-updating'));
        }
    }

    function setLoadingUi(active, form) {
        const bar = getProgressBar();
        if (bar) {
            if (active) {
                bar.classList.remove('is-done');
                bar.classList.add('is-loading');
            } else {
                bar.classList.remove('is-loading');
                bar.classList.add('is-done');
            }
        }

        if (currentSpinnerBtn && currentSpinnerOriginalHtml !== null) {
            currentSpinnerBtn.innerHTML = currentSpinnerOriginalHtml;
            currentSpinnerBtn = null;
            currentSpinnerOriginalHtml = null;
        }

        if (active && form) {
            const btn = form.querySelector('button[type="submit"]');
            if (btn) {
                const icon = btn.querySelector('i');
                if (icon) {
                    currentSpinnerBtn = btn;
                    currentSpinnerOriginalHtml = btn.innerHTML;
                    icon.outerHTML = '<span class="mc-live-spinner me-1" aria-hidden="true"></span>';
                }
            }
        }

        markSiblingsUpdating(form, active);
    }

    function findMatchingChild(oldParent, oldChild, newParent) {
        if (!newParent) {
            return null;
        }
        if (oldChild.id) {
            const byId = newParent.querySelector(':scope > #' + CSS.escape(oldChild.id));
            if (byId) return byId;
        }

        // If oldChild is a <form>, match by action URL and occurrence index
        if (oldChild.tagName === 'FORM') {
            const actionKey = getFormActionKey(oldChild);
            const oldForms = Array.from(oldParent.querySelectorAll(':scope > form')).filter(
                (f) => getFormActionKey(f) === actionKey
            );
            const newForms = Array.from(newParent.querySelectorAll(':scope > form')).filter(
                (f) => getFormActionKey(f) === actionKey
            );
            const idx = oldForms.indexOf(oldChild);
            if (idx >= 0 && newForms[idx]) {
                return newForms[idx];
            }
        }

        // If oldChild contains a GET form, find the direct child of newParent containing the corresponding form
        const oldForm = oldChild.querySelector('form');
        if (oldForm) {
            const actionKey = getFormActionKey(oldForm);
            const allOldGet = Array.from(document.querySelectorAll('main form')).filter(
                (f) => (f.getAttribute('method') || 'GET').toUpperCase() === 'GET' && getFormActionKey(f) === actionKey
            );
            const formIdx = allOldGet.indexOf(oldForm);
            const rootDoc = newParent.ownerDocument;
            const allNewGet = Array.from(rootDoc.querySelectorAll('main form')).filter(
                (f) => (f.getAttribute('method') || 'GET').toUpperCase() === 'GET' && getFormActionKey(f) === actionKey
            );
            const targetNewForm = formIdx >= 0 ? allNewGet[formIdx] : null;
            if (targetNewForm) {
                let candidate = targetNewForm;
                while (candidate && candidate.parentElement !== newParent) {
                    candidate = candidate.parentElement;
                }
                if (candidate && candidate.parentElement === newParent) {
                    return candidate;
                }
            }
        }

        // Positional fallback when tags match
        const oldIndex = Array.from(oldParent.children).indexOf(oldChild);
        const byPos = newParent.children[oldIndex];
        if (byPos && byPos.tagName === oldChild.tagName) {
            return byPos;
        }
        return null;
    }

    function replaceSiblingsAround(oldParent, anchorOld, newParent, anchorNew) {
        const newChildren = Array.from(newParent.children);
        const anchorNewIdx = newChildren.indexOf(anchorNew);
        if (anchorNewIdx === -1) {
            return;
        }

        const oldChildren = Array.from(oldParent.children);
        const anchorOldIdx = oldChildren.indexOf(anchorOld);
        if (anchorOldIdx === -1) {
            return;
        }

        // Remove non-preserved siblings before anchorOld and insert fresh copies
        for (let i = 0; i < anchorOldIdx; i++) {
            const el = oldChildren[i];
            if (!isPreservedElement(el)) {
                el.remove();
            }
        }
        for (let i = 0; i < anchorNewIdx; i++) {
            const newEl = newChildren[i];
            if (!isPreservedElement(newEl)) {
                oldParent.insertBefore(document.importNode(newEl, true), anchorOld);
            }
        }

        // Remove non-preserved siblings after anchorOld and insert fresh copies
        for (let i = anchorOldIdx + 1; i < oldChildren.length; i++) {
            const el = oldChildren[i];
            if (!isPreservedElement(el)) {
                el.remove();
            }
        }
        const insertionRef = anchorOld.nextSibling;
        for (let i = anchorNewIdx + 1; i < newChildren.length; i++) {
            const newEl = newChildren[i];
            if (!isPreservedElement(newEl)) {
                oldParent.insertBefore(document.importNode(newEl, true), insertionRef);
            }
        }
    }

    function syncResetLinksInsideForm(liveForm, newForm) {
        if (!liveForm || !newForm) {
            return;
        }
        const liveResets = Array.from(liveForm.querySelectorAll('a[href]')).filter(isResetLink);
        const newResets = Array.from(newForm.querySelectorAll('a[href]')).filter(isResetLink);

        if (liveResets.length > 0 && newResets.length === 0) {
            liveResets.forEach((el) => el.remove());
            return;
        }

        if (liveResets.length > 0 && newResets.length > 0) {
            liveResets.forEach((el, idx) => {
                const match = newResets[idx] || newResets[0];
                if (match) {
                    el.setAttribute('href', match.getAttribute('href'));
                }
            });
            return;
        }

        if (liveResets.length === 0 && newResets.length > 0) {
            const newReset = newResets[0];
            const imported = document.importNode(newReset, true);
            const submitBtn = liveForm.querySelector('button[type="submit"], input[type="submit"]');
            if (submitBtn && submitBtn.parentNode) {
                submitBtn.parentNode.insertBefore(imported, submitBtn.nextSibling);
                submitBtn.parentNode.insertBefore(document.createTextNode(' '), imported);
            } else {
                liveForm.appendChild(imported);
            }
        }
    }

    function syncMainContent(oldMain, newMain, activeForm) {
        if (!activeForm || !oldMain.contains(activeForm)) {
            const oldChildren = Array.from(oldMain.children);
            for (const el of oldChildren) {
                if (!isPreservedElement(el)) {
                    el.remove();
                }
            }
            for (const newEl of Array.from(newMain.children)) {
                if (!isPreservedElement(newEl)) {
                    oldMain.appendChild(document.importNode(newEl, true));
                }
            }
            return;
        }

        // Build ancestor chain from oldMain down to activeForm
        const chain = [];
        let cursor = activeForm;
        while (cursor && cursor !== oldMain) {
            chain.unshift(cursor);
            cursor = cursor.parentElement;
        }

        let oldParent = oldMain;
        let newParent = newMain;

        for (const anchorOld of chain) {
            const anchorNew = findMatchingChild(oldParent, anchorOld, newParent);
            if (!anchorNew) {
                // Fallback: swap everything safely if structure changed unexpectedly
                const oldChildren = Array.from(oldParent.children);
                for (const el of oldChildren) {
                    if (el !== anchorOld && !isPreservedElement(el)) {
                        el.remove();
                    }
                }
                return;
            }
            replaceSiblingsAround(oldParent, anchorOld, newParent, anchorNew);
            oldParent = anchorOld;
            newParent = anchorNew;
        }

        // oldParent === activeForm, newParent === matching new <form>
        syncResetLinksInsideForm(oldParent, newParent);
    }

    function reinitializeUiPlugins(root) {
        if (typeof window.refreshIcons === 'function') {
            try { window.refreshIcons(root); } catch (e) {}
        } else if (window.lucide && typeof window.lucide.createIcons === 'function') {
            try { window.lucide.createIcons({ icons: window.lucide.icons || {} }); } catch (e) {}
        }
        if (typeof window.initFlowbite === 'function') {
            try { window.initFlowbite(); } catch (e) {}
        }
    }

    function resetFormControls(form) {
        form.querySelectorAll('input, select, textarea').forEach((el) => {
            const tag = el.tagName;
            const type = (el.type || '').toLowerCase();
            if (type === 'hidden') {
                if (el.name === 'page') {
                    el.value = '';
                }
                return;
            }
            if (tag === 'SELECT') {
                el.selectedIndex = 0;
            } else if (type === 'checkbox' || type === 'radio') {
                el.checked = false;
            } else if (tag === 'INPUT' || tag === 'TEXTAREA') {
                if (type !== 'submit' && type !== 'button' && type !== 'reset') {
                    el.value = '';
                }
            }
        });
    }

    async function performLiveFetch(targetUrl, form, options = {}) {
        const normalizedTarget = normalizeUrl(targetUrl);
        if (!options.force && normalizedTarget === lastAppliedUrl) {
            return;
        }

        if (activeController) {
            activeController.abort();
        }
        const controller = new AbortController();
        activeController = controller;
        const myRequestId = ++requestCounter;

        setLoadingUi(true, form);

        try {
            const response = await fetch(targetUrl, {
                method: 'GET',
                headers: {
                    'Accept': 'text/html',
                },
                credentials: 'same-origin',
                signal: controller.signal,
            });

            if (myRequestId !== requestCounter) {
                return;
            }

            if (response.redirected && /\/login(\b|\/|\?)/i.test(response.url)) {
                window.location.href = response.url;
                return;
            }

            const contentType = (response.headers.get('content-type') || '').toLowerCase();
            if (!response.ok || !contentType.includes('text/html')) {
                window.location.href = targetUrl;
                return;
            }

            const html = await response.text();
            if (myRequestId !== requestCounter) {
                return;
            }

            const parser = new DOMParser();
            const newDoc = parser.parseFromString(html, 'text/html');
            const newMain = newDoc.querySelector('main.content-wrapper') || newDoc.querySelector('main');
            const oldMain = getMainRoot();

            if (!newMain || !oldMain) {
                window.location.href = targetUrl;
                return;
            }

            syncMainContent(oldMain, newMain, options.keepForm ? form : null);
            lastAppliedUrl = normalizeUrl(response.url || targetUrl);

            try {
                window.history.replaceState({ mcLiveFilter: true }, '', response.url || targetUrl);
            } catch (e) {}

            reinitializeUiPlugins(oldMain);

            if (options.scrollToTop) {
                const targetTop = options.scrollTarget || oldMain;
                targetTop.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }

            window.dispatchEvent(new CustomEvent('live-filter:updated', {
                detail: { url: response.url || targetUrl, form: form || null },
            }));
        } catch (err) {
            if (err && err.name === 'AbortError') {
                return;
            }
            console.error('Live search/filter error:', err);
            window.location.href = targetUrl;
        } finally {
            if (myRequestId === requestCounter) {
                activeController = null;
                setLoadingUi(false, null);
            }
        }
    }

    function scheduleFormFetch(form, immediate = false) {
        if (debounceTimer) {
            clearTimeout(debounceTimer);
            debounceTimer = null;
        }
        if (!isEligibleForm(form)) {
            return;
        }
        const url = buildFormUrl(form);
        if (immediate) {
            performLiveFetch(url, form, { keepForm: true, force: true });
            return;
        }
        debounceTimer = setTimeout(() => {
            debounceTimer = null;
            performLiveFetch(buildFormUrl(form), form, { keepForm: true });
        }, DEBOUNCE_MS);
    }

    // Track IME composition so typing in Indic/CJK scripts never interrupts mid-word
    document.addEventListener('compositionstart', function() {
        isComposing = true;
    }, true);

    document.addEventListener('compositionend', function(e) {
        isComposing = false;
        const form = e.target && e.target.closest ? e.target.closest('form') : null;
        if (form && isEligibleForm(form) && isTextControl(e.target)) {
            scheduleFormFetch(form, false);
        }
    }, true);

    // Live typing in search/text/number inputs
    document.addEventListener('input', function(e) {
        const el = e.target;
        if (!el || !isTextControl(el) || isComposing) {
            return;
        }
        const form = el.closest('form');
        if (!form || !isEligibleForm(form)) {
            return;
        }
        scheduleFormFetch(form, false);
    });

    // Native clear button (×) on <input type="search">
    document.addEventListener('search', function(e) {
        const el = e.target;
        if (!el || el.tagName !== 'INPUT') {
            return;
        }
        const form = el.closest('form');
        if (!form || !isEligibleForm(form)) {
            return;
        }
        scheduleFormFetch(form, true);
    });

    // Instant filtering on dropdowns, dates, months, checkboxes, radios
    document.addEventListener('change', function(e) {
        const el = e.target;
        if (!el || !isInstantControl(el)) {
            return;
        }
        const form = el.closest('form');
        if (!form || !isEligibleForm(form)) {
            return;
        }
        scheduleFormFetch(form, true);
    });

    // Pressing Enter triggers immediate search without full page reload
    document.addEventListener('keydown', function(e) {
        if (e.key !== 'Enter') {
            return;
        }
        const el = e.target;
        if (!el || !isTextControl(el)) {
            return;
        }
        const form = el.closest('form');
        if (!form || !isEligibleForm(form)) {
            return;
        }
        e.preventDefault();
        scheduleFormFetch(form, true);
    });

    // Clicking the Filter / Search submit button uses instant fetch
    document.addEventListener('submit', function(e) {
        const form = e.target;
        if (!form || !isEligibleForm(form)) {
            return;
        }
        e.preventDefault();
        scheduleFormFetch(form, true);
    }, true);

    // Clicking Clear / Reset or Pagination links inside live filter pages
    document.addEventListener('click', function(e) {
        const link = e.target.closest('a[href]');
        if (!link) {
            return;
        }
        if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) {
            return;
        }
        if (link.getAttribute('target') === '_blank' || link.hasAttribute('download')) {
            return;
        }
        if (link.closest('.modal')) {
            return;
        }

        const main = getMainRoot();
        if (!main || !main.contains(link)) {
            return;
        }

        const href = link.getAttribute('href') || '';
        if (!href || href.startsWith('#') || href.startsWith('javascript:')) {
            return;
        }

        // Clear / Reset button inside an eligible filter form
        const parentForm = link.closest('form');
        if (parentForm && isEligibleForm(parentForm) && isResetLink(link)) {
            e.preventDefault();
            if (debounceTimer) {
                clearTimeout(debounceTimer);
                debounceTimer = null;
            }
            resetFormControls(parentForm);
            performLiveFetch(href, parentForm, { keepForm: false, force: true });
            return;
        }

        // Pagination links on pages that have an eligible live filter form
        if (link.classList.contains('page-link') || link.closest('.pagination')) {
            const eligibleForm = Array.from(main.querySelectorAll('form')).find(isEligibleForm);
            if (!eligibleForm) {
                return;
            }
            try {
                const target = new URL(href, window.location.origin);
                if (target.origin !== window.location.origin) {
                    return;
                }
            } catch (err) {
                return;
            }
            e.preventDefault();
            const tableCard = link.closest('.card') || main;
            performLiveFetch(href, eligibleForm, { keepForm: true, force: true, scrollToTop: true, scrollTarget: tableCard });
        }
    });
})();
</script>
