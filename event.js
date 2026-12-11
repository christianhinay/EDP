/* ==============================================================
   FixTrack — Activity 3: Delegates & Events
   ------------------------------------------------------------
   EVENT SOURCE : Repair Request Button (#submitBtn, inside #requestForm)
   EVENT        : "repair:request-submitted"  (CustomEvent)
   HANDLERS     : 3 named handlers (from Activity 2) + 1 anonymous/lambda handler
                    1. handleRecordRepairRequest  -> Record the repair request
                    2. handleUpdateRepairStatus   -> Update the repair status
                    3. handleDisplayConfirmation  -> Display a request confirmation message
   EVENT DATA   : id, gadgetType, brand, model, issue, status,
                  clientName, submittedAt  (>= 2 pieces used by handlers)
   FLOW         : ACTION -> EVENT -> MULTIPLE HANDLERS -> LAMBDA HANDLER
   ============================================================== */
(function () {
    'use strict';

    const form = document.getElementById('requestForm');
    if (!form) return; // this file only does anything on new_request.php

    const gadgetGrid = document.getElementById('gadgetGrid');
    const gadgetTypeInput = document.getElementById('gadgetTypeInput');
    const issueField = document.getElementById('issue');
    const issueCount = document.getElementById('issueCount');
    const submitBtn = document.getElementById('submitBtn');
    const formView = document.getElementById('formView');
    const successView = document.getElementById('successView');
    const confettiLayer = document.getElementById('confettiLayer');
    const toastStack = document.getElementById('toastStack');
    const activityFeed = document.getElementById('activityFeed');
    const feedEmpty = document.getElementById('feedEmpty');
    const feedCountBadge = document.getElementById('feedCountBadge');

    let feedCount = 0;

    /* ---------------- gadget type picker ---------------- */
    gadgetGrid.addEventListener('click', function (e) {
        const pill = e.target.closest('.gadget-pill');
        if (pill) selectGadget(pill);
    });
    gadgetGrid.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
            const pill = e.target.closest('.gadget-pill');
            if (pill) { e.preventDefault(); selectGadget(pill); }
        }
    });
    function selectGadget(pill) {
        gadgetGrid.querySelectorAll('.gadget-pill').forEach(function (p) { p.classList.remove('selected'); });
        pill.classList.add('selected');
        gadgetTypeInput.value = pill.dataset.value;
    }

    /* ---------------- character counter ---------------- */
    if (issueField) {
        const updateCount = function () { issueCount.textContent = issueField.value.length; };
        issueField.addEventListener('input', updateCount);
        updateCount();
    }

    /* =========================================================
       THE EVENT — raised once the server confirms the new
       repair request was saved. Carries the event data every
       handler below needs.
       ========================================================= */
    function raiseRequestSubmittedEvent(requestData) {
        console.log('%cEvent: Client submitted a new repair request', 'color:#0866d9;font-weight:bold');
        console.log('Event data:', requestData);

        const event = new CustomEvent('repair:request-submitted', { detail: requestData });
        document.dispatchEvent(event);
    }

    /* ---------------- HANDLER 1: Record the repair request ---------------- */
    function handleRecordRepairRequest(event) {
        const data = event.detail;
        console.log('Handler 1: Recording repair request #' + data.id + ' to the activity feed');
        recordFeedEntry(data);
    }
    /* ---------------- HANDLER 2: Update the repair status ---------------- */
    function handleUpdateRepairStatus(event) {
        const data = event.detail;
        console.log('Handler 2: Updating status of request #' + data.id + ' to "' + data.status + '"');
        applyFeedStatus(data);
        bumpFeedCount();
    }
    /* ---------------- HANDLER 3: Display a request confirmation message ---------------- */
    function handleDisplayConfirmation(event) {
        const data = event.detail;
        console.log('Handler 3: Displaying request confirmation message for #' + data.id);
        showSuccessPanel(data);
        pushToast(
            '✅ Request #' + String(data.id).padStart(3, '0') + ' submitted',
            data.gadgetType + ' · ' + data.brand + ' ' + data.model
        );
        launchConfetti();
    }

    /* ---------------- ANONYMOUS / LAMBDA HANDLER (bonus, not one of the 3 named handlers) ---------------- */
    document.addEventListener('repair:request-submitted', (event) => {
        console.log('Lambda: New repair request detected!', event.detail.gadgetIcon, event.detail.gadgetType);
        submitBtn.classList.add('pulse-once');
        setTimeout(() => submitBtn.classList.remove('pulse-once'), 900);
    });

    /* =========================================================
       EVENT REGISTRATION — one event, multiple responses
       (Activity 2 selected event: "Repair Request Button")
       ========================================================= */
    // 1. Record the repair request in the live activity feed.
    document.addEventListener('repair:request-submitted', handleRecordRepairRequest);
    // 2. Update the repair status shown on that feed entry.
    document.addEventListener('repair:request-submitted', handleUpdateRepairStatus);
    // 3. Display a request confirmation message (Activity 3 — third named handler).
    document.addEventListener('repair:request-submitted', handleDisplayConfirmation);

    /* ================= UI helpers used by the handlers ================= */

    function showSuccessPanel(data) {
        formView.style.display = 'none';
        successView.style.display = 'block';
        successView.innerHTML =
            '<div class="check-wrap">' +
                '<div class="check-ring"></div>' +
                '<div class="check-circle"><svg viewBox="0 0 24 24"><path d="M4 12.5l5 5L20 6"/></svg></div>' +
            '</div>' +
            '<h2>Request submitted!</h2>' +
            '<p class="muted">We will notify you as the status changes.</p>' +
            '<div class="success-gadget-preview">' +
                (data.gadgetImage ? '<img src="' + escapeHtml(data.gadgetImage) + '" alt="' + escapeHtml(data.gadgetType) + '">' : '<span>' + escapeHtml(data.gadgetIcon) + '</span>') +
                '<div><strong>' + escapeHtml(data.gadgetType) + '</strong><small>' + escapeHtml(data.brand + ' ' + data.model) + '</small></div>' +
            '</div>' +
            '<div class="success-summary">' +
                '<div><span>Request ID</span><b>#' + String(data.id).padStart(3, '0') + '</b></div>' +
                '<div><span>Status</span><b>Pending</b></div>' +
                '<div><span>Submitted</span><b>' + escapeHtml(data.submittedAt) + '</b></div>' +
                '<div><span>Issue</span><b>' + escapeHtml(data.issue) + '</b></div>' +
            '</div>' +
            '<div class="success-actions">' +
                '<a class="button primary" href="track.php">Track this request</a>' +
                '<button class="button secondary" id="addAnotherBtn" type="button">Submit another</button>' +
            '</div>';

        document.getElementById('addAnotherBtn').addEventListener('click', function () {
            successView.style.display = 'none';
            formView.style.display = 'block';
            form.reset();
            gadgetGrid.querySelectorAll('.gadget-pill').forEach(function (p) { p.classList.remove('selected'); });
            gadgetTypeInput.value = '';
            issueCount.textContent = '0';
        });
    }

    function launchConfetti() {
        const colors = ['#0866d9', '#35c48b', '#f2bd20', '#df4c4c', '#8a5cf6'];
        for (let i = 0; i < 26; i++) {
            const bit = document.createElement('span');
            bit.className = 'confetti-bit';
            bit.style.left = Math.random() * 100 + '%';
            bit.style.background = colors[Math.floor(Math.random() * colors.length)];
            bit.style.animationDelay = (Math.random() * 0.25) + 's';
            bit.style.animationDuration = (0.9 + Math.random() * 0.6) + 's';
            confettiLayer.appendChild(bit);
            setTimeout(function () { bit.remove(); }, 2000);
        }
    }

    function pushToast(title, sub) {
        const toast = document.createElement('div');
        toast.className = 'toast';
        toast.innerHTML = '<span class="t-ic">🔔</span><div><b>' + escapeHtml(title) + '</b>' +
            '<div class="t-sub">' + escapeHtml(sub) + '</div></div>';
        toastStack.appendChild(toast);
        setTimeout(function () {
            toast.classList.add('leaving');
            setTimeout(function () { toast.remove(); }, 300);
        }, 3200);
    }

    // Handler 1 (Record): creates the feed entry itself — no status badge yet.
    function recordFeedEntry(data) {
        if (feedEmpty) feedEmpty.remove();

        const shortIssue = data.issue.length > 60 ? data.issue.slice(0, 60) + '…' : data.issue;

        const item = document.createElement('li');
        item.className = 'feed-item';
        item.id = 'feed-item-' + data.id;
        item.innerHTML =
            '<b>' + data.gadgetIcon + ' ' + escapeHtml(data.gadgetType) + ' — ' + escapeHtml(data.brand) + ' ' + escapeHtml(data.model) + '</b>' +
            '<span>' + escapeHtml(shortIssue) + '</span>' +
            '<div class="fi-meta">' +
                '<span>#' + String(data.id).padStart(3, '0') + '</span>' +
                '<span class="fi-status" id="fi-status-' + data.id + '"></span>' +
                '<span>' + escapeHtml(data.submittedAt) + '</span>' +
            '</div>';
        activityFeed.prepend(item);
    }

    // Handler 2 (Update status): stamps that entry with its current status.
    function applyFeedStatus(data) {
        const statusEl = document.getElementById('fi-status-' + data.id);
        if (!statusEl) return;
        const status = data.status || 'pending';
        statusEl.className = 'badge fi-status ' + status;
        statusEl.textContent = status.replace('_', ' ').replace(/\b\w/g, function (c) { return c.toUpperCase(); });
        statusEl.classList.add('pulse');
        setTimeout(function () { statusEl.classList.remove('pulse'); }, 1600);
    }

    // Handler 2 (Update status): also keeps the Live Activity counter current.
    function bumpFeedCount() {
        feedCount++;
        feedCountBadge.textContent = feedCount;
        feedCountBadge.classList.add('pulse');
        setTimeout(function () { feedCountBadge.classList.remove('pulse'); }, 1600);
    }

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = String(str == null ? '' : str);
        return div.innerHTML;
    }

    /* ================= form submit: AJAX with graceful fallback ================= */
    async function finishGlobalLoader(startedAt) {
        if (window.FixTrackLoading && typeof window.FixTrackLoading.finish === 'function') {
            await window.FixTrackLoading.finish(startedAt);
        } else if (startedAt) {
            const elapsed = Date.now() - startedAt;
            if (elapsed < 3000) {
                await new Promise(resolve => setTimeout(resolve, 3000 - elapsed));
            }
        }
    }

    form.addEventListener('submit', async function (e) {
        e.preventDefault();

        if (!gadgetTypeInput.value) {
            alert('Please choose a gadget type.');
            return;
        }

        submitBtn.classList.add('is-loading');
        const existingErr = document.getElementById('serverError');
        if (existingErr) existingErr.remove();

        const loadingStarted = (
            window.FixTrackLoading &&
            typeof window.FixTrackLoading.show === 'function'
        )
            ? window.FixTrackLoading.show('request')
            : Date.now();

        try {
            const response = await fetch('new_request.php', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: new FormData(form)
            });

            const payload = await response.json();

            if (payload.success) {
                await finishGlobalLoader(loadingStarted);
                raiseRequestSubmittedEvent(payload.request); // USER ACTION -> EVENT
            } else {
                await finishGlobalLoader(loadingStarted);
                showFormError(payload.error || 'Something went wrong. Please try again.');
            }
        } catch (err) {
            console.warn('AJAX submit failed, falling back to normal form submit.', err);
            await finishGlobalLoader(loadingStarted);
            form.submit();
            return;
        } finally {
            submitBtn.classList.remove('is-loading');
        }
    });

    function showFormError(message) {
        const div = document.createElement('div');
        div.className = 'alert error';
        div.id = 'serverError';
        div.textContent = message;
        formView.insertBefore(div, form);
    }

})();