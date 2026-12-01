/*
 * Slate popups (core/Slate/Popups.php). No dependencies.
 * Open: any element with data-popup="slug", a link to #popup-slug, the address #popup-slug, or SlatePopups.open('slug').
 * Close: the close button, Esc, the overlay (when allowed), any element with data-popup-close, or SlatePopups.close('slug').
 * Automatic triggers (data-delay, data-scroll, data-exit) respect the frequency (data-freq, data-days) and the schedule.
 * Modal popups: role=dialog + aria-modal, the rest of the page is inert, Tab stays inside, focus returns to the opener.
 */
(function () {
  'use strict';
  if (window.SlatePopups) return;
  var doc = document;
  var root = doc.documentElement;
  var FOCUSABLE = 'a[href],area[href],button:not([disabled]),input:not([disabled]):not([type=hidden]),select:not([disabled]),textarea:not([disabled]),'
    + 'iframe,audio[controls],video[controls],summary,[contenteditable]:not([contenteditable="false"]),[tabindex]:not([tabindex="-1"])';
  var stack = []; // open popups, last = on top: {el, opener, modal, inerted}
  var pending = []; // automatic opens waiting for another modal to close
  var lockPad = null;

  var reduced = function () { return window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches; };
  var all = function () { return [].slice.call(doc.querySelectorAll('[data-slate-popup]')); };
  var find = function (slug) {
    slug = String(slug || '').toLowerCase();
    for (var i = 0, list = all(); i < list.length; i++) if (list[i].getAttribute('data-slate-popup') === slug) return list[i];
    return null;
  };
  var store = function (type) { try { return window[type]; } catch (e) { return null; } };
  var read = function (type, k) { try { var s = store(type); return s ? s.getItem(k) : null; } catch (e) { return null; } };
  var write = function (type, k, v) { try { var s = store(type); if (s) s.setItem(k, v); } catch (e) { /* private mode */ } };
  var key = function (el) { return 'slate-popup:' + el.getAttribute('data-slate-popup'); };

  function inWindow(el) {
    var now = Date.now(), s = +el.getAttribute('data-start') || 0, e = +el.getAttribute('data-end') || 0;
    return (!s || now >= s) && (!e || now <= e);
  }
  function seenRecently(el) {
    var f = el.getAttribute('data-freq');
    if (f === 'session') return read('sessionStorage', key(el)) !== null;
    if (f === 'days') {
      var t = +read('localStorage', key(el)) || 0;
      return t > 0 && Date.now() - t < (+el.getAttribute('data-days') || 7) * 864e5;
    }
    return false;
  }
  function remember(el) {
    var f = el.getAttribute('data-freq');
    if (f === 'session') write('sessionStorage', key(el), String(Date.now()));
    else if (f === 'days') write('localStorage', key(el), String(Date.now()));
  }
  function visible(n) { return !!(n.offsetWidth || n.offsetHeight || n.getClientRects().length); }
  function focusables(el) { return [].slice.call(el.querySelectorAll(FOCUSABLE)).filter(visible); }
  function entryOf(el) { for (var i = 0; i < stack.length; i++) if (stack[i].el === el) return i; return -1; }
  function anyModal() { for (var i = 0; i < stack.length; i++) if (stack[i].modal) return true; return false; }

  function lock() {
    if (lockPad !== null) return;
    var gap = window.innerWidth - root.clientWidth; // keep the page where it is when the scrollbar goes away
    lockPad = doc.body.style.paddingRight;
    if (gap > 0) doc.body.style.paddingRight = (parseFloat(getComputedStyle(doc.body).paddingRight) || 0) + gap + 'px';
    root.classList.add('slate-popup-lock');
  }
  function unlock() {
    if (lockPad === null) return;
    root.classList.remove('slate-popup-lock');
    doc.body.style.paddingRight = lockPad;
    lockPad = null;
  }

  function label(el) {
    var dlg = el.querySelector('.slate-popup__dialog');
    if (!dlg || dlg.hasAttribute('aria-labelledby')) return;
    var h = el.querySelector('.slate-popup__body h1, .slate-popup__body h2, .slate-popup__body h3, .slate-popup__body h4');
    if (h && h.textContent.trim()) {
      if (!h.id) h.id = el.id + '-title';
      dlg.setAttribute('aria-labelledby', h.id);
    }
  }

  function open(el, opener, auto) {
    if (!el || entryOf(el) > -1) return false;
    if (!el.hasAttribute('data-preview') && !inWindow(el)) return false;
    var modal = el.getAttribute('data-modal') === '1';
    var entry = { el: el, opener: opener || doc.activeElement, modal: modal, inerted: [] };
    label(el);
    el.hidden = false;
    if (modal) {
      lock();
      [].slice.call(doc.body.children).forEach(function (c) {
        if (c !== el && !c.hasAttribute('inert') && c.tagName !== 'SCRIPT' && c.tagName !== 'STYLE' && c.tagName !== 'LINK') {
          c.setAttribute('inert', '');
          entry.inerted.push(c);
        }
      });
      if (el.hasAttribute('inert')) { el.removeAttribute('inert'); entry.wasInert = true; }
    }
    stack.push(entry);
    void el.offsetWidth; // start the transition from the hidden state
    el.classList.add('is-open');
    remember(el);
    // Move focus into modals, and into any popup the visitor opened; an automatic slide-in or bar does not take it.
    if (modal || !auto) {
      var dlg = el.querySelector('.slate-popup__dialog');
      if (dlg) dlg.focus({ preventScroll: true });
    }
    el.dispatchEvent(new CustomEvent('slate:popup-open', { bubbles: true, detail: { slug: el.getAttribute('data-slate-popup'), auto: !!auto } }));
    return true;
  }

  function close(el) {
    var i = entryOf(el);
    if (i < 0) return false;
    var entry = stack.splice(i, 1)[0];
    el.classList.remove('is-open');
    var hide = function () { if (entryOf(el) < 0) el.hidden = true; };
    if (reduced()) hide(); else setTimeout(hide, 230);
    entry.inerted.forEach(function (c) { c.removeAttribute('inert'); });
    if (entry.wasInert) el.setAttribute('inert', '');
    if (!anyModal()) unlock();
    if (location.hash === '#' + el.id && history.replaceState) history.replaceState(null, '', location.pathname + location.search);
    var back = entry.opener;
    if (back && back !== doc.body && back.isConnected && typeof back.focus === 'function') {
      try { back.focus({ preventScroll: true }); } catch (e) { /* not focusable any more */ }
    }
    el.dispatchEvent(new CustomEvent('slate:popup-close', { bubbles: true, detail: { slug: el.getAttribute('data-slate-popup') } }));
    if (!stack.length && pending.length) setTimeout(function () { var next = pending.shift(); if (next) autoOpen(next); }, 400);
    return true;
  }

  function autoOpen(el) {
    if (el._slateFired || seenRecently(el) || !inWindow(el)) return;
    if (stack.length) { if (pending.indexOf(el) < 0) pending.push(el); return; }
    el._slateFired = true;
    open(el, null, true);
  }

  // ---------- clicks: openers and closers
  doc.addEventListener('click', function (e) {
    var t = e.target && e.target.nodeType === 1 ? e.target : e.target && e.target.parentElement;
    if (!t || !t.closest) return;
    var closer = t.closest('[data-popup-close]');
    if (closer) {
      var named = closer.getAttribute('data-popup-close');
      var el = (named && find(named)) || closer.closest('[data-slate-popup]') || (stack.length && stack[stack.length - 1].el);
      if (el && close(el)) { e.preventDefault(); return; }
    }
    var trig = t.closest('[data-popup], a[href*="#popup-"]');
    if (!trig) return;
    var slug = trig.getAttribute('data-popup');
    if (!slug) {
      if (trig.pathname !== undefined && (trig.pathname !== location.pathname || trig.host !== location.host)) return; // another page: open it there
      slug = (trig.hash || '').replace(/^#popup-/, '');
    }
    var target = find(slug);
    if (!target) return;
    e.preventDefault();
    if (entryOf(target) > -1) close(target); else open(target, trig, false);
  });

  // ---------- keyboard: Esc closes the top popup, Tab stays inside a modal
  doc.addEventListener('keydown', function (e) {
    if (!stack.length) return;
    var top = stack[stack.length - 1];
    if (e.key === 'Escape' || e.key === 'Esc') {
      e.preventDefault();
      close(top.el);
      return;
    }
    if (e.key !== 'Tab' || !top.modal) return;
    var dlg = top.el.querySelector('.slate-popup__dialog');
    var list = focusables(dlg);
    if (!list.length) { e.preventDefault(); dlg.focus(); return; }
    var first = list[0], last = list[list.length - 1], cur = doc.activeElement;
    if (e.shiftKey && (cur === first || cur === dlg || !dlg.contains(cur))) { e.preventDefault(); last.focus(); }
    else if (!e.shiftKey && (cur === last || !dlg.contains(cur))) { e.preventDefault(); first.focus(); }
  });
  // Focus that escapes a modal anyway (browsers without inert) comes back.
  doc.addEventListener('focusin', function (e) {
    var top = stack[stack.length - 1];
    if (top && top.modal && !top.el.contains(e.target)) {
      var dlg = top.el.querySelector('.slate-popup__dialog');
      if (dlg) dlg.focus({ preventScroll: true });
    }
  });

  // ---------- the address #popup-slug opens it
  function fromHash() {
    var m = /^#popup-([a-z0-9-]+)$/i.exec(location.hash || '');
    var el = m && find(m[1]);
    if (el && entryOf(el) < 0) open(el, null, false);
  }
  window.addEventListener('hashchange', fromHash);

  // ---------- automatic triggers
  function start() {
    var scrollers = [], exits = [];
    all().forEach(function (el) {
      if (el.hasAttribute('data-preview')) { open(el, null, false); return; }
      if (el.getAttribute('data-auto') !== '1' || seenRecently(el) || !inWindow(el)) return;
      var delay = el.getAttribute('data-delay');
      if (delay !== null && delay !== '') setTimeout(function () { autoOpen(el); }, Math.max(0, +delay) * 1000);
      if (el.getAttribute('data-scroll')) scrollers.push(el);
      if (el.getAttribute('data-exit')) exits.push(el);
    });
    if (scrollers.length) {
      var ticking = false;
      var check = function () {
        ticking = false;
        var max = Math.max(root.scrollHeight, doc.body.scrollHeight) - window.innerHeight;
        var pct = max > 0 ? (window.scrollY || root.scrollTop) / max * 100 : 100;
        scrollers = scrollers.filter(function (el) {
          if (pct >= (+el.getAttribute('data-scroll') || 50)) { autoOpen(el); return false; }
          return true;
        });
        if (!scrollers.length) window.removeEventListener('scroll', onScroll);
      };
      var onScroll = function () { if (!ticking) { ticking = true; requestAnimationFrame(check); } };
      window.addEventListener('scroll', onScroll, { passive: true });
    }
    if (exits.length && (!window.matchMedia || matchMedia('(pointer: fine)').matches)) {
      doc.addEventListener('mouseout', function onOut(e) {
        if (e.relatedTarget || e.clientY > 0) return;
        exits.forEach(autoOpen);
        exits = [];
        doc.removeEventListener('mouseout', onOut);
      });
    }
    fromHash();
  }

  window.SlatePopups = {
    open: function (slug) { return open(find(slug), doc.activeElement, false); },
    close: function (slug) { var el = slug ? find(slug) : stack.length && stack[stack.length - 1].el; return el ? close(el) : false; },
    closeAll: function () { while (stack.length) close(stack[stack.length - 1].el); },
  };
  if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', start); else start();
})();
