/* Brandix Kit — Site Builder frontend: forms, nav menu, header scroll, popups */
(function () {
  'use strict';

  /* ---------------- Brandix Form ---------------- */

  // Remember UTM / click IDs from the first page of the visit (for hidden fields).
  var TRACK_KEYS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid'];
  (function rememberTracking() {
    try {
      var q = new URLSearchParams(window.location.search);
      TRACK_KEYS.forEach(function (k) { if (q.get(k)) sessionStorage.setItem('bx_' + k, q.get(k)); });
      if (!sessionStorage.getItem('bx_referrer')) sessionStorage.setItem('bx_referrer', document.referrer || '');
    } catch (e) {}
  })();
  function trackingValue(src) {
    if (src === 'page_url') return window.location.href;
    if (src === 'page_title') return document.title;
    try {
      if (src === 'referrer') return sessionStorage.getItem('bx_referrer') || document.referrer || '';
      return new URLSearchParams(window.location.search).get(src) || sessionStorage.getItem('bx_' + src) || '';
    } catch (e) { return ''; }
  }

  // Current answer of a field (by its Field ID) for conditional logic.
  function fieldValue(form, cid) {
    var wrap = form.querySelector('[data-bx-cid="' + cid + '"]');
    if (!wrap) return [];
    if (wrap.tagName === 'INPUT') return wrap.value ? [wrap.value] : [];
    if (wrap.hidden) return [];
    var out = [];
    wrap.querySelectorAll('input, select, textarea').forEach(function (el) {
      if (el.type === 'radio' || el.type === 'checkbox') { if (el.checked) out.push(el.value); }
      else if (el.value) out.push(el.value);
    });
    return out;
  }
  function conditionMet(form, wrap) {
    var vals = fieldValue(form, wrap.dataset.condField).map(function (v) { return String(v).trim().toLowerCase(); });
    var want = String(wrap.dataset.condValue || '').trim().toLowerCase();
    switch (wrap.dataset.condOp) {
      case 'not': return vals.indexOf(want) === -1;
      case 'contains': return vals.some(function (v) { return want !== '' && v.indexOf(want) !== -1; });
      case 'filled': return vals.length > 0;
      case 'empty': return vals.length === 0;
      default: return vals.indexOf(want) !== -1;
    }
  }
  function applyConditions(form) {
    // Run twice so chains (A shows B, B shows C) settle.
    for (var pass = 0; pass < 2; pass++) {
      form.querySelectorAll('[data-cond-field]').forEach(function (wrap) {
        var show = conditionMet(form, wrap);
        wrap.hidden = !show;
        // Disabled inputs are skipped by validation and not sent.
        wrap.querySelectorAll('input, select, textarea').forEach(function (el) { el.disabled = !show; });
      });
    }
  }

  function checkFiles(input) {
    var maxMb = parseFloat(input.dataset.maxMb) || 5, maxFiles = parseInt(input.dataset.maxFiles, 10) || 1, msg = '';
    if (input.files.length > maxFiles) msg = 'Please choose no more than ' + maxFiles + ' file(s).';
    Array.prototype.forEach.call(input.files, function (f) { if (!msg && f.size > maxMb * 1048576) msg = f.name + ' is larger than ' + maxMb + ' MB.'; });
    input.setCustomValidity(msg);
  }

  function validateWithin(root) {
    var els = root.querySelectorAll('input, select, textarea');
    for (var i = 0; i < els.length; i++) {
      var el = els[i];
      if (el.disabled || el.type === 'hidden' || el.closest('.bx-form__hp')) continue;
      if (el.type === 'file') checkFiles(el);
      if (!el.checkValidity()) { el.reportValidity(); return false; }
    }
    return true;
  }

  /* Cloudflare Turnstile: loaded only when a form has it, drawn when the form becomes visible (popups). */
  var turnstileQueue = null;
  function withTurnstile(cb) {
    if (window.turnstile) { cb(); return; }
    if (turnstileQueue) { turnstileQueue.push(cb); return; }
    turnstileQueue = [cb];
    window.bxTurnstileReady = function () { turnstileQueue.forEach(function (f) { f(); }); turnstileQueue = []; };
    var s = document.createElement('script');
    s.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=bxTurnstileReady';
    s.async = true;
    document.head.appendChild(s);
  }
  function initCaptcha(form) {
    var box = form.querySelector('[data-bx-turnstile]');
    if (!box) return;
    var draw = function () {
      withTurnstile(function () {
        if (box.dataset.widget) return;
        box.dataset.widget = window.turnstile.render(box, { sitekey: box.dataset.bxTurnstile });
      });
    };
    if (!('IntersectionObserver' in window)) { draw(); return; }
    var seen = new IntersectionObserver(function (entries) {
      if (entries.some(function (e) { return e.isIntersecting; })) { seen.disconnect(); draw(); }
    });
    // The empty box has no size yet, so the form itself is watched.
    seen.observe(form);
  }
  // A token works once only, so ask for a new one after every send.
  function resetCaptcha(form) {
    var box = form.querySelector('[data-bx-turnstile]');
    if (box && box.dataset.widget && window.turnstile) window.turnstile.reset(box.dataset.widget);
  }

  function initForm(form) {
    if (form.dataset.bxReady) return;
    form.dataset.bxReady = '1';
    var msg = form.querySelector('.bx-form__message');
    var steps = Array.prototype.slice.call(form.querySelectorAll('.bx-form__step'));
    var current = 0;

    // Hidden fields filled with page / tracking data
    form.querySelectorAll('input[type=hidden][data-bx-source]').forEach(function (el) { el.value = trackingValue(el.dataset.bxSource); });

    applyConditions(form);
    initCaptcha(form);
    form.addEventListener('change', function (e) {
      applyConditions(form);
      if (e.target.type === 'file') checkFiles(e.target);
    });
    form.addEventListener('input', function () { applyConditions(form); });

    function showStep(n) {
      current = Math.max(0, Math.min(n, steps.length - 1));
      steps.forEach(function (st, k) { st.classList.toggle('is-active', k === current); });
      var items = form.querySelectorAll('.bx-steps__item');
      items.forEach(function (it, k) { it.classList.toggle('is-active', k === current); it.classList.toggle('is-done', k < current); });
      var bar = form.querySelector('.bx-steps__bar span');
      if (bar) bar.style.width = ((current + 1) / steps.length * 100) + '%';
      form.querySelectorAll('[data-bx-step-num]').forEach(function (el) { el.textContent = current + 1; });
      form.querySelectorAll('[data-bx-step-title]').forEach(function (el) { el.textContent = steps[current].dataset.title || ''; });
      var top = form.getBoundingClientRect().top;
      if (top < 0 || top > window.innerHeight) form.scrollIntoView({ behavior: 'smooth', block: 'start' });
      var first = steps[current].querySelector('input:not([type=hidden]):not([disabled]), select:not([disabled]), textarea:not([disabled])');
      if (first && first.focus) setTimeout(function () { first.focus({ preventScroll: true }); }, 50);
    }
    form.addEventListener('click', function (e) {
      if (e.target.closest('[data-bx-next]')) {
        e.preventDefault();
        if (validateWithin(steps[current])) showStep(current + 1);
      } else if (e.target.closest('[data-bx-prev]')) {
        e.preventDefault();
        showStep(current - 1);
      }
    });

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      // Enter key on an earlier step = Next
      if (steps.length > 1 && current < steps.length - 1) {
        if (validateWithin(steps[current])) showStep(current + 1);
        return;
      }
      if (!validateWithin(form)) return;
      var btn = form.querySelector('.bx-form__step.is-active button[type=submit]') || form.querySelector('button[type=submit]');
      var data = new FormData(form);
      data.append('page_url', window.location.href);
      if (btn) btn.classList.add('is-loading');
      msg.className = 'bx-form__message';
      msg.textContent = '';

      var url = (window.bxSB && window.bxSB.ajax) || form.getAttribute('action');
      fetch(url, { method: 'POST', body: data, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          var ok = res && res.success;
          var text = (res && res.data && res.data.message) || (ok ? 'Thank you!' : 'Something went wrong.');
          msg.textContent = text;
          msg.className = 'bx-form__message ' + (ok ? 'is-success' : 'is-error');
          if (ok) {
            form.reset();
            form.querySelectorAll('input[type=hidden][data-bx-source]').forEach(function (el) { el.value = trackingValue(el.dataset.bxSource); });
            applyConditions(form);
            if (steps.length > 1) showStep(0);
            if (form.classList.contains('hide-after')) form.classList.add('is-sent');
            form.dispatchEvent(new CustomEvent('bx:form-success', { bubbles: true, detail: res.data }));
            if (res.data.redirect) window.location.href = res.data.redirect;
          }
        })
        .catch(function () {
          msg.textContent = 'Something went wrong. Please try again.';
          msg.className = 'bx-form__message is-error';
        })
        .finally(function () { if (btn) btn.classList.remove('is-loading'); resetCaptcha(form); });
    });
  }

  /* ---------------- Brandix Nav Menu ---------------- */
  function initNav(nav) {
    if (nav.dataset.bxReady) return;
    nav.dataset.bxReady = '1';
    var toggle = nav.querySelector('.bx-nav__toggle');
    var wrap = nav.querySelector('.bx-nav__wrap');
    var bp = parseInt(nav.dataset.bp, 10) || 0;

    // Submenu open/close buttons for the mobile menu
    nav.querySelectorAll('.menu-item-has-children').forEach(function (li) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'bx-sub-toggle';
      b.setAttribute('aria-label', 'Open submenu');
      b.addEventListener('click', function (e) {
        e.preventDefault();
        li.classList.toggle('is-sub-open');
      });
      li.insertBefore(b, li.querySelector('.sub-menu'));
    });

    function setFullWidth() {
      if (!nav.classList.contains('is-full') || !nav.classList.contains('is-mobile')) { wrap.style.left = ''; return; }
      wrap.style.left = (-nav.getBoundingClientRect().left) + 'px';
    }
    function checkMode() {
      var mobile = bp > 0 && window.innerWidth <= bp;
      nav.classList.toggle('is-mobile', mobile);
      if (!mobile) close();
      setFullWidth();
    }
    function close() {
      nav.classList.remove('is-open');
      if (toggle) { toggle.setAttribute('aria-expanded', 'false'); toggle.setAttribute('aria-label', 'Open menu'); }
    }
    if (toggle) {
      toggle.addEventListener('click', function () {
        var open = !nav.classList.contains('is-open');
        nav.classList.toggle('is-open', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        toggle.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
        setFullWidth();
      });
    }
    // Close after clicking a link (one-page sites with #anchors)
    wrap.addEventListener('click', function (e) {
      if (e.target.closest('a') && nav.classList.contains('is-mobile')) close();
    });
    document.addEventListener('click', function (e) {
      if (!nav.contains(e.target)) close();
    });
    window.addEventListener('resize', checkMode);
    checkMode();
  }

  /* ---------------- Header: is-scrolled class ---------------- */
  function initHeader() {
    var header = document.querySelector('[data-bx-header]');
    if (!header) return;
    var onScroll = function () { header.classList.toggle('is-scrolled', window.scrollY > 10); };
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
  }

  /* ---------------- Popups ---------------- */
  var store = {
    get: function (type, key) { try { return window[type].getItem(key); } catch (e) { return null; } },
    set: function (type, key, val) { try { window[type].setItem(key, val); } catch (e) {} }
  };

  function allowedAuto(p) {
    var key = 'bx_popup_' + p.dataset.id, freq = p.dataset.freq;
    if (freq === 'session') return !store.get('sessionStorage', key);
    if (freq === 'days') {
      var last = parseInt(store.get('localStorage', key) || '0', 10);
      return !last || (Date.now() - last) > (parseInt(p.dataset.days, 10) || 7) * 86400000;
    }
    return true;
  }
  function remember(p) {
    var key = 'bx_popup_' + p.dataset.id;
    store.set('sessionStorage', key, '1');
    store.set('localStorage', key, String(Date.now()));
  }

  var lastFocus = null;
  function openPopup(p) {
    if (!p || p.classList.contains('is-open')) return;
    document.querySelectorAll('.bx-popup.is-open').forEach(closePopup);
    lastFocus = document.activeElement;
    p.classList.add('is-open');
    p.setAttribute('aria-hidden', 'false');
    if (p.classList.contains('bx-popup--center')) document.body.classList.add('bx-popup-open');
    requestAnimationFrame(function () { requestAnimationFrame(function () { p.classList.add('is-visible'); }); });
    var close = p.querySelector('.bx-popup__close');
    if (close) setTimeout(function () { close.focus({ preventScroll: true }); }, 50);
    // Let Elementor widgets inside (sliders, counters…) recalculate their size
    window.dispatchEvent(new Event('resize'));
  }
  function closePopup(p) {
    if (!p.classList.contains('is-open')) return;
    p.classList.remove('is-visible');
    p.setAttribute('aria-hidden', 'true');
    remember(p);
    setTimeout(function () {
      p.classList.remove('is-open');
      if (!document.querySelector('.bx-popup.is-open')) document.body.classList.remove('bx-popup-open');
    }, 250);
    if (lastFocus && lastFocus.focus) lastFocus.focus({ preventScroll: true });
  }

  function initPopups() {
    var popups = document.querySelectorAll('.bx-popup');
    if (!popups.length) return;

    popups.forEach(function (p) {
      p.querySelector('.bx-popup__close').addEventListener('click', function () { closePopup(p); });
      p.querySelector('.bx-popup__overlay').addEventListener('click', function () { if (p.dataset.closeBg === '1') closePopup(p); });

      var trig = p.dataset.trigger;
      if (trig === 'click' || !allowedAuto(p)) return;
      if (trig === 'load') {
        setTimeout(function () { openPopup(p); }, (parseInt(p.dataset.delay, 10) || 0) * 1000);
      } else if (trig === 'scroll') {
        var pct = parseInt(p.dataset.scroll, 10) || 50;
        var onScroll = function () {
          var max = document.documentElement.scrollHeight - window.innerHeight;
          if (max <= 0 || (window.scrollY / max) * 100 >= pct) {
            window.removeEventListener('scroll', onScroll);
            openPopup(p);
          }
        };
        window.addEventListener('scroll', onScroll, { passive: true });
      } else if (trig === 'exit') {
        var onLeave = function (e) {
          if (e.clientY <= 0) { document.removeEventListener('mouseout', onLeave); openPopup(p); }
        };
        setTimeout(function () { document.addEventListener('mouseout', onLeave); }, 1500);
      }
    });

    // Links: #bx-popup-123 opens, #bx-popup-close closes
    document.addEventListener('click', function (e) {
      var a = e.target.closest('a[href*="#bx-popup-"], [data-bx-popup]');
      if (!a) return;
      var href = a.getAttribute('href') || '';
      var target = a.getAttribute('data-bx-popup') || (href.split('#bx-popup-')[1] || '');
      if (!target) return;
      e.preventDefault();
      if (target === 'close') {
        var open = a.closest('.bx-popup') || document.querySelector('.bx-popup.is-open');
        if (open) closePopup(open);
        return;
      }
      openPopup(document.getElementById('bx-popup-' + target));
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') document.querySelectorAll('.bx-popup.is-open').forEach(closePopup);
    });
  }

  /* ---------------- Start ---------------- */
  function scan(root) {
    (root || document).querySelectorAll('[data-bx-form]').forEach(initForm);
    (root || document).querySelectorAll('[data-bx-nav]').forEach(initNav);
  }
  function start() {
    scan(document);
    initHeader();
    initPopups();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();

  // Elementor editor: widgets are re-rendered while editing, so initialise them again.
  window.addEventListener('elementor/frontend/init', function () {
    if (!window.elementorFrontend || !elementorFrontend.hooks) return;
    ['bx-form.default', 'bx-nav-menu.default'].forEach(function (name) {
      elementorFrontend.hooks.addAction('frontend/element_ready/' + name, function ($scope) {
        scan($scope[0] || $scope);
      });
    });
  });
})();
