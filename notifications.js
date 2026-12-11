(() => {
  const wrap = document.getElementById('notificationWrap');
  const bell = document.getElementById('notificationBell');
  const dropdown = document.getElementById('notificationDropdown');
  const badge = document.getElementById('notificationBadge');
  const list = document.getElementById('notificationList');
  if (!wrap || !bell || !dropdown || !badge || !list) return;

  const countPill = document.getElementById('notificationCount');
  let csrf = '';
  let requestPromise = null;
  let lastUnread = null;

  const escapeHTML = value => String(value ?? '').replace(/[&<>"']/g, c => ({
    '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;'
  })[c]);

  function render(data) {
    csrf = data.csrf || csrf;
    const unread = Number(data.unread || 0);
    badge.hidden = unread === 0;
    badge.textContent = unread > 99 ? '99+' : String(unread);
    bell.setAttribute('aria-label', unread ? `Open notifications (${unread} unread)` : 'Open notifications');
    if (countPill) { countPill.hidden = unread === 0; countPill.textContent = unread + ' new'; }
    if (lastUnread !== null && unread > lastUnread) {
      [[badge, 'pop'], [bell, 'ring']].forEach(([el, cls]) => {
        el.classList.remove(cls); void el.offsetWidth; el.classList.add(cls);
      });
    }
    lastUnread = unread;
    const items = data.notifications || [];
    if (!items.length) {
      list.innerHTML = '<div class="notification-empty">You are all caught up.</div>';
      return;
    }
    list.innerHTML = items.map(item => `
      <a class="notification-item ${item.is_read ? 'read' : 'unread'}" data-notification-id="${Number(item.id)}" href="${escapeHTML(item.url)}">
        <span class="notification-dot"></span>
        <span class="notification-copy"><strong>${escapeHTML(item.title)}</strong>
          <span>${escapeHTML(item.message)}</span><small>${escapeHTML(item.time_label)}</small></span>
      </a>`).join('');
  }

  async function loadNotifications() {
    if (requestPromise) return requestPromise;
    requestPromise = (async () => {
      try {
        const response = await fetch('notification_api.php', {credentials:'same-origin', cache:'no-store', headers:{'Accept':'application/json'}});
        if (!response.ok) throw new Error('Notification request failed');
        const data = await response.json();
        if (data.success) render(data);
      } catch (error) {
        if (!list.dataset.loaded) list.innerHTML = '<div class="notification-empty">Notifications are temporarily unavailable.</div>';
      } finally { list.dataset.loaded = '1'; requestPromise = null; }
    })();
    return requestPromise;
  }

  async function markOneRead(id) {
    if (!csrf || !id) return;
    const response = await fetch('notification_api.php', {
      method:'POST', credentials:'same-origin',
      headers:{'Content-Type':'application/json', 'Accept':'application/json'},
      body:JSON.stringify({csrf, notification_id:Number(id)})
    });
    if (!response.ok) throw new Error('Could not mark notification read');
    const data = await response.json();
    if (data.success) render(data);
  }

  function closeDropdown() {
    dropdown.hidden = true;
    bell.setAttribute('aria-expanded', 'false');
  }
  async function openDropdown() {
    dropdown.hidden = false;
    bell.setAttribute('aria-expanded', 'true');
    await loadNotifications();
  }

  list.addEventListener('click', async event => {
    const item = event.target.closest('[data-notification-id]');
    if (!item || item.classList.contains('read')) return;
    event.preventDefault();
    try { await markOneRead(item.dataset.notificationId); } catch (e) { /* Keep it unread if saving failed. */ }
    window.location.href = item.href;
  });
  bell.addEventListener('click', () => dropdown.hidden ? openDropdown() : closeDropdown());
  document.addEventListener('click', event => { if (!wrap.contains(event.target)) closeDropdown(); });
  document.addEventListener('keydown', event => { if (event.key === 'Escape') closeDropdown(); });

  loadNotifications();
  window.setInterval(loadNotifications, 7000);
})();
