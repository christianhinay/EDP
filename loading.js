/* =========================================================
   FixTrack Loading System
   ---------------------------------------------------------
   Adds a polished 3-second loading experience for:
   - Sign in
   - Create account
   - Submit repair request (coordinated by events.js)
   ========================================================= */
(function () {
    'use strict';

    const MIN_LOADING_MS = 3000;

    const messages = {
        signin: {
            title: 'Signing you in…',
            subtitle: 'Connecting to your FixTrack workspace'
        },
        register: {
            title: 'Creating your account…',
            subtitle: 'Setting up your secure repair workspace'
        },
        request: {
            title: 'Submitting repair request…',
            subtitle: 'Saving your request securely'
        },
        default: {
            title: 'Please wait…',
            subtitle: 'FixTrack is processing your request'
        }
    };

    let overlay = null;
    let shownAt = 0;

    function ensureOverlay() {
        if (overlay && document.body.contains(overlay)) return overlay;

        overlay = document.createElement('div');
        overlay.id = 'ftLoadingOverlay';
        overlay.className = 'ft-loading-overlay';
        overlay.setAttribute('aria-hidden', 'true');
        overlay.innerHTML = `
            <div class="ft-loading-backdrop"></div>
            <div class="ft-loading-panel ft-loading-simple" role="status" aria-live="polite" aria-atomic="true">
                <span class="ft-simple-spinner" aria-hidden="true"></span>
                <div class="ft-loading-copy">
                    <h2 id="ftLoadingTitle">Please wait…</h2>
                    <p id="ftLoadingSubtitle">FixTrack is processing your request</p>
                </div>
                <div class="ft-loading-dots" aria-hidden="true"><span></span><span></span><span></span></div>
            </div>
        `;

        document.body.appendChild(overlay);
        return overlay;
    }

    function setMessage(type) {
        const copy = messages[type] || messages.default;
        const title = document.getElementById('ftLoadingTitle');
        const subtitle = document.getElementById('ftLoadingSubtitle');

        if (title) title.textContent = copy.title;
        if (subtitle) subtitle.textContent = copy.subtitle;
    }

    function show(type) {
        const el = ensureOverlay();
        setMessage(type);
        shownAt = Date.now();

        el.classList.remove('is-leaving');
        el.classList.add('is-visible');
        el.setAttribute('aria-hidden', 'false');
        document.body.classList.add('ft-loading-lock');

        return shownAt;
    }

    function hide() {
        if (!overlay) return;

        overlay.classList.remove('is-visible');
        overlay.classList.add('is-leaving');
        overlay.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('ft-loading-lock');
    }

    function finish(startedAt, minimumMs = MIN_LOADING_MS) {
        const started = Number.isFinite(startedAt) ? startedAt : Date.now();
        const elapsed = Date.now() - started;
        const remaining = Math.max(0, minimumMs - elapsed);

        return new Promise(function (resolve) {
            window.setTimeout(function () {
                hide();
                resolve();
            }, remaining);
        });
    }

    window.FixTrackLoading = {
        show: show,
        hide: hide,
        finish: finish,
        minimumMs: MIN_LOADING_MS
    };

    /* Auth forms: delay the native submission for 3 seconds so
       the loading animation is clearly visible. */
    document.addEventListener('submit', function (event) {
        const form = event.target.closest('form[data-ft-loading]');
        if (!form) return;

        if (form.dataset.ftLoadingBusy === '1') return;

        /* Let browser validation happen before showing the loader. */
        if (!form.checkValidity()) {
            form.reportValidity();
            return;
        }

        event.preventDefault();
        form.dataset.ftLoadingBusy = '1';

        const type = form.getAttribute('data-ft-loading') || 'default';
        const button = form.querySelector('button[type="submit"]');
        const originalHTML = button ? button.innerHTML : '';

        if (button) {
            button.disabled = true;
            button.classList.add('is-loading');
            button.dataset.originalHtml = originalHTML;

            if (type === 'signin') {
                button.innerHTML = '<span class="ft-button-spinner"></span> Signing in…';
            } else if (type === 'register') {
                button.innerHTML = '<span class="ft-button-spinner"></span> Creating account…';
            } else {
                button.innerHTML = '<span class="ft-button-spinner"></span> Processing…';
            }
        }

        const started = show(type);

        /* Use the native submit method so this delayed submission does
           not trigger the same submit listener again. */
        window.setTimeout(function () {
            HTMLFormElement.prototype.submit.call(form);
        }, Math.max(MIN_LOADING_MS, Date.now() - started));
    }, true);

    document.addEventListener('DOMContentLoaded', function () {
        /*
         * Users can still press Enter in auth forms; the submit listener
         * above handles it. This only prepares the loader if it is needed.
         */
        ensureOverlay();

        /* Never show the generic auth loader for the AJAX request form;
           events.js controls that form so the overlay matches the server
           response exactly. */
        const requestForm = document.getElementById('requestForm');
        if (requestForm) {
            requestForm.dataset.ftLoadingManagedBy = 'events';
        }
    });
})();