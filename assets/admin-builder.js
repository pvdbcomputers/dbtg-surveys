/* DBTG Surveys – visual builder. The hidden JSON textarea is the source of truth on save. */
(function ($) {
  'use strict';
  var TYPES = window.DBTG_TYPES || {};
  var ta = document.getElementById('dbtg-schema');
  var root = document.getElementById('dbtg-builder');
  if (!ta || !root) return;

  var S;
  try { S = JSON.parse(ta.value); } catch (e) { S = { sections: [] }; }
  S.header = S.header || { logo: '', bars: [] };
  S.theme = S.theme || { primary: '#009FE3', dark: '#0D2C3B' };
  S.sections = S.sections || [];

  function sync() { ta.value = JSON.stringify(S, null, 2); }

  function h(tag, attrs, kids) {
    var el = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) {
      if (k === 'text') el.textContent = attrs[k];
      else if (k === 'html') el.innerHTML = attrs[k];
      else if (k.slice(0, 2) === 'on') el.addEventListener(k.slice(2), attrs[k]);
      else if (k === 'checked' || k === 'value' || k === 'hidden') el[k] = attrs[k];
      else el.setAttribute(k, attrs[k]);
    });
    (kids || []).forEach(function (c) { if (c) el.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); });
    return el;
  }

  function field(label, input, help) {
    return h('label', { class: 'dbtg-f' }, [h('span', { class: 'dbtg-fl', text: label }), input, help ? h('span', { class: 'description', text: help }) : null]);
  }
  function text(obj, key, ph) {
    return h('input', { type: 'text', class: 'widefat', value: obj[key] || '', placeholder: ph || '', oninput: function () { obj[key] = this.value; sync(); } });
  }
  function area(obj, key, rows, ph) {
    return h('textarea', { class: 'widefat', rows: rows || 3, value: obj[key] || '', placeholder: ph || '', oninput: function () { obj[key] = this.value; sync(); } });
  }
  function check(obj, key, label, rerender) {
    return h('label', { class: 'dbtg-check' }, [h('input', { type: 'checkbox', checked: !!obj[key], onchange: function () { obj[key] = this.checked; sync(); if (rerender) render(); } }), ' ' + label]);
  }
  function lines(arr) { return (arr || []).join('\n'); }
  function toLines(v) { return v.split('\n').map(function (s) { return s.trim(); }).filter(Boolean); }
  function slug(s) { return (s || '').toLowerCase().replace(/<[^>]+>/g, '').replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '').slice(0, 30) || 'q'; }
  function uniqueId(base) {
    var ids = {}; S.sections.forEach(function (s) { (s.questions || []).forEach(function (q) { ids[q.id] = 1; }); });
    var id = base, n = 2; while (ids[id]) id = base + '_' + n++; return id;
  }
  function move(arr, i, d) { var j = i + d; if (j < 0 || j >= arr.length) return; var t = arr[i]; arr[i] = arr[j]; arr[j] = t; sync(); render(); }
  function btn(label, fn, cls) { return h('button', { type: 'button', class: 'button button-small ' + (cls || ''), onclick: fn, text: label }); }

  function generalBox() {
    var logoInput = text(S.header, 'logo', 'https://…/logo.png');
    var pick = btn('Kies uit mediabibliotheek', function () {
      var frame = wp.media({ title: 'Logo kiezen', multiple: false, library: { type: 'image' } });
      frame.on('select', function () { var a = frame.state().get('selection').first().toJSON(); S.header.logo = a.url; sync(); render(); });
      frame.open();
    });
    var bars = h('textarea', { class: 'widefat', rows: 3, value: lines(S.header.bars), oninput: function () { S.header.bars = toLines(this.value); sync(); } });
    var prim = h('input', { type: 'color', value: S.theme.primary || '#009FE3', oninput: function () { S.theme.primary = this.value; sync(); } });
    var dark = h('input', { type: 'color', value: S.theme.dark || '#0D2C3B', oninput: function () { S.theme.dark = this.value; sync(); } });

    return h('details', { class: 'dbtg-card', open: '' }, [
      h('summary', { text: 'Opmaak & teksten' }),
      h('div', { class: 'dbtg-cols' }, [
        h('div', {}, [
          field('Logo', h('div', { class: 'dbtg-logo-row' }, [logoInput, pick])),
          S.header.logo ? h('img', { src: S.header.logo, class: 'dbtg-logo-prev', alt: '' }) : null,
          field('Kopregels (blauwe balken, één per regel)', bars),
          h('div', { class: 'dbtg-colors' }, [field('Hoofdkleur', prim), field('Kopkleur', dark)])
        ]),
        h('div', {}, [
          field('Introductietekst', area(S, 'intro', 4)),
          field('Tekst verzendknop', text(S, 'submit_label', 'Send my feedback')),
          field('Bedankt-tekst na verzenden', area(S, 'thank_you', 3)),
          field('Voettekst', text(S, 'footer'))
        ])
      ])
    ]);
  }

  function questionBox(sec, qi) {
    var q = sec.questions[qi];
    var typeSel = h('select', { onchange: function () { q.type = this.value; sync(); render(); } },
      Object.keys(TYPES).map(function (t) { var o = h('option', { value: t, text: TYPES[t] }); if (t === q.type) o.selected = true; return o; }));

    var body = [
      h('div', { class: 'dbtg-qrow' }, [
        field('Type', typeSel),
        field('Korte naam (voor rapport/CSV)', text(q, 'name', 'bv. Overall satisfaction')),
        field('ID', h('input', { type: 'text', class: 'code', value: q.id || '', oninput: function () { q.id = this.value.replace(/[^a-z0-9_\-]/gi, '').toLowerCase(); sync(); } }))
      ]),
      field(q.type === 'info' ? 'Tekst' : 'Vraag', area(q, 'label', 2)),
      field('Toelichting (klein, grijs)', text(q, 'hint'))
    ];

    if (q.type !== 'info') {
      body.push(h('div', { class: 'dbtg-qrow' }, [
        check(q, 'required', 'Verplicht'),
        (q.type === 'short' || q.type === 'email') ? check(q, 'respondent', 'Toon als naam van invuller in overzicht') : null
      ]));
    }
    if (q.type === 'short' || q.type === 'text' || q.type === 'email') body.push(field('Placeholder', text(q, 'placeholder')));
    if (q.type === 'stars') {
      body.push(field('Aantal sterren', h('input', { type: 'number', min: 2, max: 10, value: q.scale || 5, oninput: function () { q.scale = parseInt(this.value, 10) || 5; sync(); } })));
    }
    if (q.type === 'choice') {
      body.push(field('Opties (één per regel)', h('textarea', { class: 'widefat', rows: 4, value: lines(q.options), oninput: function () { q.options = toLines(this.value); sync(); } })));
      body.push(h('div', { class: 'dbtg-qrow' }, [check(q, 'multiple', 'Meerdere antwoorden mogelijk'), check(q, 'comment', 'Toelichtingsveld tonen', true)]));
      if (q.comment) body.push(field('Label toelichtingsveld', text(q, 'comment_label', 'Feel free to elaborate')));
    }
    if (q.type === 'grid') {
      var rowsTxt = (q.rows || []).map(function (r) { return r.sub ? r.label + ' | ' + r.sub : r.label; }).join('\n');
      body.push(field('Rijen (één per regel; optioneel "Naam | onderschrift")', h('textarea', { class: 'widefat', rows: 8, value: rowsTxt, oninput: function () {
        q.rows = toLines(this.value).map(function (l) { var p = l.split('|'); return { label: p[0].trim(), sub: (p.slice(1).join('|') || '').trim() }; });
        sync();
      } })));
      body.push(h('div', { class: 'dbtg-qrow' }, [
        field('Kolommen (komma-gescheiden)', h('input', { type: 'text', class: 'widefat', value: (q.columns || ['1', '2', '3', '4', '5']).join(', '), oninput: function () { q.columns = this.value.split(',').map(function (s) { return s.trim(); }).filter(Boolean); sync(); } }), 'Numerieke kolommen tellen mee in het gemiddelde.'),
        field('Kop eerste kolom', text(q, 'row_header', 'Session'))
      ]));
    }

    var title = (q.name || (q.label || '').replace(/<[^>]+>/g, '') || '(nieuwe vraag)');
    return h('details', { class: 'dbtg-qcard' }, [
      h('summary', {}, [
        h('span', { class: 'dbtg-qtype', text: TYPES[q.type] || q.type }),
        h('span', { class: 'dbtg-qtitle', text: title + (q.required ? ' *' : '') }),
        h('span', { class: 'dbtg-qtools' }, [
          btn('↑', function (e) { e.preventDefault(); move(sec.questions, qi, -1); }),
          btn('↓', function (e) { e.preventDefault(); move(sec.questions, qi, 1); }),
          btn('Verwijder', function (e) { e.preventDefault(); if (confirm('Vraag verwijderen?')) { sec.questions.splice(qi, 1); sync(); render(); } }, 'dbtg-del')
        ])
      ]),
      h('div', { class: 'dbtg-qbody' }, body)
    ]);
  }

  function sectionBox(si) {
    var sec = S.sections[si];
    sec.questions = sec.questions || [];
    var addSel = h('select', {}, Object.keys(TYPES).map(function (t) { return h('option', { value: t, text: TYPES[t] }); }));
    return h('div', { class: 'dbtg-card dbtg-sec' }, [
      h('div', { class: 'dbtg-sechead' }, [
        h('input', { type: 'text', class: 'dbtg-sectitle', value: sec.title || '', placeholder: 'Titel onderdeel', oninput: function () { sec.title = this.value; sync(); } }),
        btn('↑', function () { move(S.sections, si, -1); }),
        btn('↓', function () { move(S.sections, si, 1); }),
        btn('Verwijder onderdeel', function () { if (confirm('Onderdeel met alle vragen verwijderen?')) { S.sections.splice(si, 1); sync(); render(); } }, 'dbtg-del')
      ]),
      h('div', {}, sec.questions.map(function (_, qi) { return questionBox(sec, qi); })),
      h('div', { class: 'dbtg-add' }, [addSel, btn('+ Vraag toevoegen', function () {
        var t = addSel.value;
        var q = { id: uniqueId(t), type: t, label: '', name: '', required: false };
        if (t === 'choice') { q.options = ['Option A', 'Option B']; }
        if (t === 'grid') { q.rows = [{ label: 'Item 1', sub: '' }]; q.columns = ['1', '2', '3', '4', '5']; }
        if (t === 'stars') { q.scale = 5; }
        sec.questions.push(q); sync(); render();
        var cards = root.querySelectorAll('.dbtg-sec')[si].querySelectorAll('.dbtg-qcard');
        if (cards.length) cards[cards.length - 1].open = true;
      })])
    ]);
  }

  function render() {
    // Remember which question cards are open.
    var open = [];
    root.querySelectorAll('.dbtg-qcard').forEach(function (d, i) { if (d.open) open.push(i); });
    var genOpen = root.querySelector('details.dbtg-card') ? root.querySelector('details.dbtg-card').open : true;

    root.innerHTML = '';
    var gen = generalBox(); gen.open = genOpen; root.appendChild(gen);
    S.sections.forEach(function (_, si) { root.appendChild(sectionBox(si)); });
    root.appendChild(h('p', {}, [btn('+ Onderdeel toevoegen', function () {
      S.sections.push({ title: (S.sections.length + 1) + '. ', questions: [] }); sync(); render();
    }, 'button-secondary')]));

    root.querySelectorAll('.dbtg-qcard').forEach(function (d, i) { if (open.indexOf(i) > -1) d.open = true; });
  }

  // Auto-fill ID from label for new, empty-id questions is handled server-side; keep names in sync.
  document.getElementById('dbtg-toggle-json').addEventListener('click', function (e) {
    e.preventDefault(); var w = document.getElementById('dbtg-json-wrap'); w.hidden = !w.hidden; sync();
  });
  document.getElementById('dbtg-apply-json').addEventListener('click', function () {
    var msg = document.getElementById('dbtg-json-msg');
    try {
      var n = JSON.parse(ta.value);
      if (!n || typeof n !== 'object' || !Array.isArray(n.sections)) throw new Error('"sections" ontbreekt');
      S = n; S.header = S.header || { logo: '', bars: [] }; S.theme = S.theme || {};
      var titleInput = document.getElementById('title');
      if (n.title && titleInput && !titleInput.value) { titleInput.value = n.title; var p = document.getElementById('title-prompt-text'); if (p) p.classList.add('screen-reader-text'); }
      render(); msg.textContent = 'Toegepast. Vergeet niet op Bijwerken/Publiceren te klikken.'; msg.style.color = 'green';
    } catch (err) { msg.textContent = 'Ongeldige JSON: ' + err.message; msg.style.color = '#b32d2e'; }
  });

  sync(); render();
})(jQuery);
