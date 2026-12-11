/* =========================================================
   Concep FixTrack — Vision UI helpers (visual only)
   - closes the mobile sidebar from the dark scrim
   - draws the dashboard area chart (no external libraries)
   - keeps gauges / bars in step with the live stat numbers
   ========================================================= */
(function () {
  'use strict';

  /* ---------- mobile sidebar ---------- */
  function closeSidebar() {
    const sb = document.getElementById('navLinks');
    const toggle = document.querySelector('[data-nav-toggle]');
    if (sb) sb.classList.remove('open');
    if (toggle) { toggle.classList.remove('open'); toggle.setAttribute('aria-expanded', 'false'); }
  }
  document.addEventListener('click', function (e) {
    if (e.target.closest('[data-vscrim]')) closeSidebar();
  });

  /* ---------- helpers ---------- */
  const NS = 'http://www.w3.org/2000/svg';
  function el(name, attrs, parent) {
    const n = document.createElementNS(NS, name);
    Object.keys(attrs || {}).forEach(k => n.setAttribute(k, attrs[k]));
    if (parent) parent.appendChild(n);
    return n;
  }
  function stat(key) {
    const node = document.querySelector('[data-stat="' + key + '"]');
    return node ? (parseInt(String(node.textContent).replace(/[^0-9]/g, ''), 10) || 0) : 0;
  }
  function smoothPath(pts) {            // monotone-ish cubic through points
    if (pts.length < 2) return '';
    let d = 'M' + pts[0][0] + ' ' + pts[0][1];
    for (let i = 0; i < pts.length - 1; i++) {
      const p0 = pts[i - 1] || pts[i], p1 = pts[i], p2 = pts[i + 1], p3 = pts[i + 2] || p2;
      const t = 0.18;
      let c1y = p1[1] + (p2[1] - p0[1]) * t, c2y = p2[1] - (p3[1] - p1[1]) * t;
      const lo = Math.min(p1[1], p2[1]), hi = Math.max(p1[1], p2[1]);
      c1y = Math.max(lo, Math.min(hi, c1y)); c2y = Math.max(lo, Math.min(hi, c2y));
      d += ' C' + (p1[0] + (p2[0] - p0[0]) * t) + ' ' + c1y + ' ' + (p2[0] - (p3[0] - p1[0]) * t) + ' ' + c2y + ' ' + p2[0] + ' ' + p2[1];
    }
    return d;
  }

  /* ---------- area chart ---------- */
  function drawChart(box) {
    let data;
    try { data = JSON.parse(box.dataset.chart); } catch (e) { return; }
    const labels = data.labels || [], series = data.series || [];
    if (!labels.length || !series.length) return;

    const W = Math.max(280, box.clientWidth), H = Math.max(200, box.clientHeight);
    const L = 34, R = 12, T = 12, B = 28;
    const maxVal = Math.max.apply(null, [1].concat.apply([], series.map(s => s.values)));
    const step = Math.max(1, Math.ceil(maxVal / 4));
    const top = step * 4;
    const n = labels.length;
    const x = i => L + (n === 1 ? 0 : i * (W - L - R) / (n - 1));
    const y = v => T + (1 - v / top) * (H - T - B);

    box.innerHTML = '';
    const svg = el('svg', { viewBox: '0 0 ' + W + ' ' + H, preserveAspectRatio: 'none' }, box);
    const defs = el('defs', {}, svg);
    series.forEach(function (s, idx) {
      const g = el('linearGradient', { id: 'vArea' + idx, x1: 0, y1: 0, x2: 0, y2: 1 }, defs);
      el('stop', { offset: '0', 'stop-color': s.color, 'stop-opacity': idx === 0 ? '.55' : '.22' }, g);
      el('stop', { offset: '1', 'stop-color': s.color, 'stop-opacity': '0' }, g);
    });

    for (let g = 0; g <= 4; g++) {
      const gy = y(step * g);
      el('line', { x1: L, x2: W - R, y1: gy, y2: gy, class: 'grid' }, svg);
      const t = el('text', { x: L - 8, y: gy + 4, 'text-anchor': 'end' }, svg); t.textContent = step * g;
    }
    labels.forEach(function (lb, i) {
      if (n > 8 && i % 2 === 1 && i !== n - 1) return;
      const t = el('text', { x: x(i), y: H - 6, 'text-anchor': i === 0 ? 'start' : (i === n - 1 ? 'end' : 'middle') }, svg);
      t.textContent = lb;
    });

    series.forEach(function (s, idx) {
      const pts = s.values.map((v, i) => [x(i), y(v)]);
      const line = smoothPath(pts);
      if (idx === 0) {
        el('path', { d: line + ' L' + x(n - 1) + ' ' + y(0) + ' L' + x(0) + ' ' + y(0) + ' Z', fill: 'url(#vArea0)' }, svg);
      }
      el('path', { d: line, fill: 'none', stroke: s.color, 'stroke-width': 3, 'stroke-linecap': 'round', style: 'filter:drop-shadow(0 0 6px ' + s.color + '88)' }, svg);
    });

    /* hover */
    const vline = el('line', { y1: T, y2: H - B, stroke: 'rgba(160,190,255,.35)', 'stroke-width': 1, opacity: 0 }, svg);
    const dots = series.map(s => el('circle', { r: 5, fill: '#0b1233', stroke: s.color, 'stroke-width': 3, opacity: 0 }, svg));
    const tip = document.createElement('div'); tip.className = 'vchart-tip'; box.appendChild(tip);
    const hit = el('rect', { x: L, y: T, width: W - L - R, height: H - T - B, fill: 'transparent' }, svg);
    hit.addEventListener('mousemove', function (e) {
      const r = svg.getBoundingClientRect();
      const px = (e.clientX - r.left) * (W / r.width);
      const i = Math.max(0, Math.min(n - 1, Math.round((px - L) / ((W - L - R) / Math.max(1, n - 1)))));
      vline.setAttribute('x1', x(i)); vline.setAttribute('x2', x(i)); vline.setAttribute('opacity', 1);
      series.forEach((s, k) => { dots[k].setAttribute('cx', x(i)); dots[k].setAttribute('cy', y(s.values[i])); dots[k].setAttribute('opacity', 1); });
      tip.innerHTML = '<strong>' + labels[i] + '</strong>' + series.map(s => '<div><i style="background:' + s.color + '"></i>' + s.name + ': <b style="color:#fff">' + s.values[i] + '</b></div>').join('');
      const left = Math.min(box.clientWidth - 140, Math.max(0, x(i) * (r.width / W) + 12));
      tip.style.left = left + 'px'; tip.style.top = '8px'; tip.style.opacity = 1;
    });
    hit.addEventListener('mouseleave', function () {
      vline.setAttribute('opacity', 0); dots.forEach(d => d.setAttribute('opacity', 0)); tip.style.opacity = 0;
    });
  }

  /* ---------- gauges / bars follow the live numbers ---------- */
  const GAUGE_LEN = 251.33, RING_ARC = 226.19, RING_C = 301.59;
  const BAR_KEYS = ['pending', 'accepted', 'progress', 'completed', 'hold', 'rejected'];

  function syncVisuals() {
    const total = stat('total');
    const done = stat('completed');
    const pct = total ? Math.round(done / total * 100) : 0;
    document.querySelectorAll('[data-vgauge]').forEach(p => p.setAttribute('stroke-dashoffset', (GAUGE_LEN * (1 - pct / 100)).toFixed(2)));
    document.querySelectorAll('[data-vpct]').forEach(n => { n.textContent = pct + '%'; });

    const active = stat('pending') + stat('accepted') + stat('progress') + stat('hold');
    const frac = total ? Math.min(1, active / total) : 0;
    document.querySelectorAll('[data-vring]').forEach(c => c.setAttribute('stroke-dasharray', (frac * RING_ARC).toFixed(2) + ' ' + RING_C));
    document.querySelectorAll('[data-vactive]').forEach(n => { n.textContent = active; });

    const max = Math.max.apply(null, [1].concat(BAR_KEYS.map(stat)));
    document.querySelectorAll('[data-vbar]').forEach(b => {
      const v = stat(b.dataset.vbar);
      b.style.setProperty('--h', Math.max(4, Math.round(v / max * 100)) + '%');
    });
    document.querySelectorAll('[data-vmeter]').forEach(m => {
      const v = stat(m.dataset.vmeter);
      m.style.setProperty('--w', (total ? Math.round(v / total * 100) : 0) + '%');
      const label = m.parentElement.querySelector('[data-vshare]');
      if (label) label.textContent = (total ? Math.round(v / total * 100) : 0) + '%';
    });
  }

  function init() {
    document.querySelectorAll('[data-chart]').forEach(drawChart);
    if (document.querySelector('[data-vgauge],[data-vring],[data-vbar],[data-vmeter]')) {
      let queued = false;
      const queue = () => { if (queued) return; queued = true; requestAnimationFrame(() => { queued = false; syncVisuals(); }); };
      const obs = new MutationObserver(queue);
      document.querySelectorAll('[data-stat]').forEach(n => obs.observe(n, { childList: true, characterData: true, subtree: true }));
    }
    let t;
    window.addEventListener('resize', function () {
      clearTimeout(t); t = setTimeout(() => document.querySelectorAll('[data-chart]').forEach(drawChart), 120);
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
