/* =========================================================
   FixTrack Live Sync
   ---------------------------------------------------------
   SYNCHRONOUS:
     PHP POST actions save the authoritative MySQL state.

   ASYNCHRONOUS:
     This file polls api_requests.php in the background. It
     refreshes dashboard/tracker/admin data without a reload.
     It also emits a CustomEvent when a new request or status
     change is detected.
   ========================================================= */
(function () {
    'use strict';

    const body = document.body;
    const page = body.dataset.livePage || '';
    if (!page || page === 'request') {
        return;
    }

    const stateEl = document.querySelector('[data-live-state]');
    const toastStack = document.getElementById('toastStack');
    let firstLoad = true;
    let previous = new Map();
    let polling = false;

    function escapeHtml(value) {
        const div = document.createElement('div');
        div.textContent = String(value == null ? '' : value);
        return div.innerHTML;
    }

    function statusLabel(status) {
        return String(status || '')
            .replace(/_/g, ' ')
            .replace(/\b\w/g, c => c.toUpperCase());
    }

    function showToast(title, sub, type) {
        if (!toastStack) return;
        const toast = document.createElement('div');
        toast.className = 'toast live-toast ' + (type || '');
        toast.innerHTML =
            '<span class="t-ic">' + (type === 'status-change' ? '↻' : '✦') + '</span>' +
            '<div><b>' + escapeHtml(title) + '</b><div class="t-sub">' + escapeHtml(sub) + '</div></div>';
        toastStack.appendChild(toast);
        setTimeout(function () {
            toast.classList.add('leaving');
            setTimeout(function () { toast.remove(); }, 320);
        }, 3600);
    }

    function updateState(connected) {
        if (!stateEl) return;
        if (connected) {
            stateEl.innerHTML = '<span class="live-pulse"></span> Live sync active';
            stateEl.classList.remove('offline');
        } else {
            stateEl.innerHTML = '<span class="live-pulse offline-dot"></span> Reconnecting…';
            stateEl.classList.add('offline');
        }
    }

    function animateNumber(el, next) {
        const old = parseInt((el.textContent || '0').replace(/,/g, ''), 10) || 0;
        const target = Number(next) || 0;
        if (old === target) return;
        const steps = 12;
        const difference = target - old;
        let step = 0;
        const timer = setInterval(function () {
            step++;
            const value = Math.round(old + difference * (step / steps));
            el.textContent = Math.max(0, value).toLocaleString();
            if (step >= steps) clearInterval(timer);
        }, 20);
    }

    function updateStats(stats) {
        document.querySelectorAll('[data-stat]').forEach(function (el) {
            const key = el.dataset.stat;
            if (Object.prototype.hasOwnProperty.call(stats, key)) animateNumber(el, stats[key]);
        });
    }

    function getFilteredUrl() {
        const q = new URLSearchParams(window.location.search).get('q') || '';
        const status = new URLSearchParams(window.location.search).get('status') || '';
        const params = new URLSearchParams();
        if (q) params.set('q', q);
        if (status) params.set('status', status);
        return 'api_requests.php' + (params.toString() ? '?' + params.toString() : '');
    }

    function requestRow(r, admin) {
        const date = escapeHtml(r.updated_label || r.created_label || '');
        const client = admin ? '<td><strong>' + escapeHtml(r.client_name) + '</strong></td>' : '';
        return '<tr class="live-row">' +
            '<td><span class="request-id">' + escapeHtml(r.id_label) + '</span></td>' +
            client +
            '<td><strong>' + escapeHtml(r.gadget_type) + '</strong><br><small>' + escapeHtml(r.brand + ' ' + r.model) + '</small></td>' +
            '<td class="description">' + escapeHtml(r.issue) + '</td>' +
            '<td><span class="badge ' + escapeHtml(r.status) + '">' + escapeHtml(r.status_label) + '</span></td>' +
            '<td>' + date + '</td>' +
            (page === 'dashboard' ? '<td><a class="button primary small-btn" href="repair_details.php?id=' + encodeURIComponent(r.id) + '">View</a></td>' : '') +
            (page === 'admin' ? adminStatusCell(r) : '') +
            '</tr>';
    }

    function adminStatusCell(r) {
        const statuses = ['pending', 'accepted', 'rejected', 'in_progress', 'completed', 'on_hold'];
        const csrf = document.querySelector('input[name="csrf"]')?.value || '';
        const options = statuses.map(function (s) {
            return '<option value="' + s + '" ' + (s === r.status ? 'selected' : '') + '>' + statusLabel(s) + '</option>';
        }).join('');
        return '<td><form method="POST" class="inline-form sync-status-form"><input type="hidden" name="csrf" value="' + escapeHtml(csrf) + '"><input type="hidden" name="request_id" value="' + escapeHtml(r.id) + '"><select name="status" aria-label="Update status">' + options + '</select><button type="submit" class="primary small-btn">Save</button></form></td>';
    }

    function renderTable(requests) {
        const admin = body.dataset.liveRole === 'admin';
        let tbody = null;
        let colspan = admin ? 7 : 6;

        if (page === 'dashboard') {
            tbody = document.getElementById('dashboardRequestsBody');
            colspan = admin ? 7 : 6;
        } else if (page === 'admin') {
            tbody = document.getElementById('adminRequestsBody');
            colspan = 7;
        } else if (page === 'track') {
            tbody = document.getElementById('trackRequestsBody');
            colspan = admin ? 7 : 6;
        }

        if (!tbody) return;

        if (!requests.length) {
            tbody.innerHTML = '<tr><td colspan="' + colspan + '" class="empty">No matching repair requests.</td></tr>';
            return;
        }

        tbody.innerHTML = requests.map(function (r) {
            if (page === 'admin') return requestRow(r, true);
            return requestRow(r, admin).replace(/<td>\s*$/, '');
        }).join('');

        /* Dashboard/track have no admin status column; requestRow already excludes it. */
        if (page !== 'admin') {
            tbody.querySelectorAll('.live-row').forEach(function (row) {
                row.classList.add('fresh-row');
                setTimeout(function () { row.classList.remove('fresh-row'); }, 1200);
            });
        }
    }

    function detectChanges(requests) {
        const current = new Map();
        requests.forEach(function (r) {
            current.set(String(r.id), { status: r.status, updated: r.updated_at });
        });

        if (!firstLoad) {
            requests.forEach(function (r) {
                const key = String(r.id);
                const old = previous.get(key);
                if (!old) {
                    showToast('New repair request ' + r.id_label, r.client_name + ' · ' + r.gadget_type, 'new-request');
                    document.dispatchEvent(new CustomEvent('fixtrack:repair-request-added', { detail: r }));
                } else if (old.status !== r.status || old.updated !== r.updated_at) {
                    showToast('Request ' + r.id_label + ' updated', 'Status: ' + statusLabel(r.status), 'status-change');
                    document.dispatchEvent(new CustomEvent('fixtrack:repair-status-changed', { detail: r }));
                }
            });
        }

        previous = current;
        firstLoad = false;
    }

    async function poll() {
        if (polling) return;
        polling = true;
        try {
            const response = await fetch(getFilteredUrl() + (getFilteredUrl().includes('?') ? '&' : '?') + '_=' + Date.now(), {
                method: 'GET',
                cache: 'no-store',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });

            if (!response.ok) throw new Error('Live sync response ' + response.status);
            const payload = await response.json();
            if (!payload.success) throw new Error(payload.error || 'Live sync failed');

            updateState(true);
            updateStats(payload.stats || {});
            renderTable(payload.requests || []);
            detectChanges(payload.requests || []);

            document.dispatchEvent(new CustomEvent('fixtrack:live-sync', { detail: payload }));
        } catch (error) {
            console.warn('FixTrack live sync:', error.message);
            updateState(false);
        } finally {
            polling = false;
        }
    }

    /* ---------------------------------------------------------
       ADMIN STATUS CONTROL
       The Save button uses an asynchronous request when possible.
       A normal form POST remains the synchronous fallback.
       --------------------------------------------------------- */
    document.addEventListener('submit', async function (event) {
        const form = event.target.closest('.sync-status-form');
        if (!form || body.dataset.liveRole !== 'admin') return;

        event.preventDefault();
        const button = form.querySelector('button[type="submit"]');
        const select = form.querySelector('select[name="status"]');
        const oldText = button ? button.textContent : 'Save';

        if (button) {
            button.disabled = true;
            button.textContent = 'Saving…';
        }

        try {
            const response = await fetch(form.action || 'admin.php', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },
                body: new FormData(form)
            });
            const payload = await response.json();
            if (!response.ok || !payload.success) {
                throw new Error(payload.error || 'Could not update the request.');
            }

            document.dispatchEvent(new CustomEvent('fixtrack:admin-status-saved', { detail: payload }));
            await poll();
        } catch (error) {
            console.warn('Async status update failed; using synchronous form submit.', error.message);
            form.submit();
        } finally {
            if (button) {
                button.disabled = false;
                button.textContent = oldText;
            }
            if (select) select.blur();
        }
    });

    document.addEventListener('fixtrack:repair-status-changed', function (event) {
        const r = event.detail || {};
        document.querySelectorAll('[data-status-for="' + r.id + '"]').forEach(function (el) {
            el.textContent = statusLabel(r.status);
            el.className = 'badge ' + r.status;
            el.classList.add('pulse');
        });
    });

    poll();
    window.setInterval(poll, 5000);
})();