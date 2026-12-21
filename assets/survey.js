/* DBTG Surveys – front-end behaviour (progressive enhancement). */
(function () {
  'use strict';
  var LABELS = { 1: 'Poor', 2: 'Fair', 3: 'Good', 4: 'Very good', 5: 'Excellent' };

  function hasAnswer(q) {
    var type = q.getAttribute('data-type');
    if (type === 'text' || type === 'short' || type === 'email') {
      var el = q.querySelector('textarea, input');
      return !!(el && el.value.trim());
    }
    if (type === 'grid') {
      return !!q.querySelector('input:checked');
    }
    return !!q.querySelector('input[type=radio]:checked, input[type=checkbox]:checked');
  }

  function setError(q, msg) {
    var err = q.querySelector('.dbtg-err');
    if (msg) {
      q.classList.add('dbtg-invalid');
      if (err) { err.textContent = msg; err.hidden = false; }
    } else {
      q.classList.remove('dbtg-invalid');
      if (err) { err.hidden = true; }
    }
  }

  function init(root) {
    var form = root.querySelector('form.dbtg-form');
    if (!form) return;

    // Star label text
    root.querySelectorAll('.dbtg-stars').forEach(function (box) {
      var out = box.querySelector('.dbtg-starlabel');
      box.addEventListener('change', function (e) {
        var v = +e.target.value;
        var total = box.querySelectorAll('input').length;
        if (out) out.textContent = total === 5 ? LABELS[v] : v + '/' + total;
      });
    });

    // Choice comment: reveal after a choice
    root.querySelectorAll('.dbtg-q[data-type=choice]').forEach(function (q) {
      var c = q.querySelector('.dbtg-comment');
      if (!c) return;
      if (!q.querySelector('input:checked')) c.hidden = true;
      q.addEventListener('change', function (e) {
        if (e.target.type === 'radio' || e.target.type === 'checkbox') c.hidden = false;
      });
    });

    // Clear error once answered
    form.addEventListener('input', function (e) {
      var q = e.target.closest('.dbtg-q');
      if (q && q.classList.contains('dbtg-invalid') && hasAnswer(q)) setError(q, '');
    });
    form.addEventListener('change', function (e) {
      var q = e.target.closest('.dbtg-q');
      if (q && q.classList.contains('dbtg-invalid') && hasAnswer(q)) setError(q, '');
    });
    ['input', 'change'].forEach(function (ev) {
      form.addEventListener(ev, function () {
        var fe = form.querySelector('.dbtg-formerr');
        if (fe && !fe.hidden && !form.querySelector('.dbtg-invalid')) fe.hidden = true;
      });
    });

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var formErr = form.querySelector('.dbtg-formerr');
      var first = null;
      form.querySelectorAll('.dbtg-q[data-required="1"]').forEach(function (q) {
        if (!hasAnswer(q)) { setError(q, 'This question is required.'); first = first || q; }
      });
      form.querySelectorAll('.dbtg-q[data-type=email] input').forEach(function (inp) {
        if (inp.value.trim() && !inp.checkValidity()) {
          var q = inp.closest('.dbtg-q'); setError(q, 'Please enter a valid email address.'); first = first || q;
        }
      });
      if (first) {
        if (formErr) formErr.hidden = false;
        first.scrollIntoView({ behavior: 'smooth', block: 'center' });
        return;
      }
      if (formErr) formErr.hidden = true;

      var btn = form.querySelector('.dbtg-btn');
      var label = btn.textContent;
      btn.disabled = true; btn.textContent = 'Sending…';

      fetch(form.getAttribute('data-rest'), { method: 'POST', body: new FormData(form), credentials: 'omit' })
        .then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); })
        .then(function (res) {
          if (res.body && res.body.ok) {
            form.hidden = true;
            var intro = root.querySelector('.dbtg-intro'); if (intro) intro.hidden = true;
            var t = root.querySelector('.dbtg-thanks-js'); if (t) t.hidden = false;
            root.scrollIntoView({ behavior: 'smooth', block: 'start' });
            return;
          }
          btn.disabled = false; btn.textContent = label;
          var errs = (res.body && res.body.errors) || {};
          var firstBad = null;
          Object.keys(errs).forEach(function (id) {
            var q = form.querySelector('.dbtg-q[data-id="' + id + '"]');
            if (q) { setError(q, errs[id]); firstBad = firstBad || q; }
          });
          if (formErr) {
            formErr.textContent = res.status === 429 ? 'Too many submissions. Please try again later.'
              : res.status === 403 ? 'This survey is closed.'
              : firstBad ? 'Please check the highlighted questions.'
              : 'Something went wrong. Please try again.';
            formErr.hidden = false;
          }
          if (firstBad) firstBad.scrollIntoView({ behavior: 'smooth', block: 'center' });
        })
        .catch(function () {
          // Network/REST problem: fall back to a normal form post.
          btn.disabled = false; btn.textContent = label;
          HTMLFormElement.prototype.submit.call(form);
        });
    });
  }

  function boot() { document.querySelectorAll('.dbtg-survey').forEach(init); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
