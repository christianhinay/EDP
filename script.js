/* =========================================================
   FixTrack global UI interactions
   ========================================================= */

document.addEventListener('click', function (event) {
    const toggle = event.target.closest('[data-toggle-password]');
    if (toggle) {
        const input = document.getElementById(toggle.getAttribute('data-toggle-password'));
        if (input) {
            input.type = input.type === 'password' ? 'text' : 'password';
            toggle.setAttribute('aria-label', input.type === 'password' ? 'Show password' : 'Hide password');
        }
    }

    const navToggle = event.target.closest('[data-nav-toggle]');
    if (navToggle) {
        const nav = document.getElementById('navLinks');
        if (nav) {
            const open = nav.classList.toggle('open');
            navToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            navToggle.classList.toggle('open', open);
        }
    }

    const button = event.target.closest('button, .button');
    if (button && !button.classList.contains('eye') && !button.matches('[data-nav-toggle]')) {
        const ripple = document.createElement('span');
        ripple.className = 'ft-ripple';
        const rect = button.getBoundingClientRect();
        const size = Math.max(rect.width, rect.height);
        ripple.style.width = ripple.style.height = size + 'px';
        ripple.style.left = (event.clientX - rect.left - size / 2) + 'px';
        ripple.style.top = (event.clientY - rect.top - size / 2) + 'px';
        button.appendChild(ripple);
        setTimeout(() => ripple.remove(), 650);
    }

    const confirmButton = event.target.closest('[data-confirm]');
    if (confirmButton) {
        const message = confirmButton.getAttribute('data-confirm');
        if (!confirm(message)) event.preventDefault();
    }
});

document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
        const nav = document.getElementById('navLinks');
        const toggle = document.querySelector('[data-nav-toggle]');
        if (nav) nav.classList.remove('open');
        if (toggle) {
            toggle.classList.remove('open');
            toggle.setAttribute('aria-expanded', 'false');
        }
    }
});

document.addEventListener('DOMContentLoaded', function () {
    document.body.classList.add('ft-ready');

    document.querySelectorAll('button, .button').forEach(function (el) {
        if (getComputedStyle(el).position === 'static') el.style.position = 'relative';
        el.style.overflow = 'hidden';
    });

    /* Animated dashboard counters. Live sync can update these later. */
    document.querySelectorAll('[data-stat]').forEach(function (el) {
        const target = parseInt(el.textContent.replace(/,/g, ''), 10);
        if (!Number.isFinite(target) || target < 1 || target > 1000000) return;
        let current = 0;
        const steps = 22;
        const increment = Math.max(1, Math.ceil(target / steps));
        const timer = setInterval(function () {
            current = Math.min(target, current + increment);
            el.textContent = current.toLocaleString();
            if (current >= target) clearInterval(timer);
        }, 24);
    });
});

/* Dashboard entrance effects: lightweight reveal-on-scroll and hover lift */
document.addEventListener('DOMContentLoaded', function () {
    const targets = document.querySelectorAll(
        '.content .v-card,.content .glass-card,.content .stat-card,.content .chart-card,' +
        '.content .panel,.content .dashboard-card,.content .activity-card,.content .request-card,' +
        '.content .metric-card,.content .card,.content table,.content .page-header'
    );
    targets.forEach(function (el, index) {
        el.classList.add('ft-dashboard-reveal');
        el.style.setProperty('--ft-reveal-delay', Math.min(index * 55, 330) + 'ms');
    });
    if (!('IntersectionObserver' in window)) {
        targets.forEach(el => el.classList.add('ft-dashboard-revealed'));
        return;
    }
    const observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (entry.isIntersecting) {
                entry.target.classList.add('ft-dashboard-revealed');
                observer.unobserve(entry.target);
            }
        });
    }, {threshold: 0.08});
    targets.forEach(el => observer.observe(el));
});
