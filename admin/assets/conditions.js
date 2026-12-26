/* Display conditions panel (templates, popups): "Show on" and "Don't show on" rules, stored as "rule" or "rule:value" in a hidden input. */
(function () {
  'use strict';
  const { $, $$, esc, debounce } = window.Slate;
  const X = '<svg class="ic" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>';
  // root: [data-conds] with its JSON data, input[data-cond-input], [data-cond-list="show|hide"], [data-cond-add], datalist[data-cond-items].
  // opts: allowed() rules offered now, onChange(), empty(side) text for an empty list.
  window.Slate.conditions = function (root, opts) {
    opts = opts || {};
    const D = JSON.parse(root.dataset.conds);
    const input = $('[data-cond-input]', root);
    const list = $('[data-cond-items]', root);
    let cs = { show: [], hide: [] };
    try { cs = Object.assign(cs, JSON.parse(input.value || '{}')); } catch (e) { /* empty */ }
    const allowed = () => (opts.allowed ? opts.allowed() : D.allowed) || [];
    const opt = (l, sel) => l.map(([v, t]) => '<option value="' + esc(v) + '"' + (String(v) === String(sel) ? ' selected' : '') + '>' + esc(t) + '</option>').join('');
    const split = (r) => { const i = r.indexOf(':'); return i < 0 ? [r, ''] : [r.slice(0, i), r.slice(i + 1)]; };
    const valueUi = (r, v) => {
      if (r === 'type' || r === 'archive') return '<select class="input input-sm" data-cv aria-label="Content type">' + opt(D.types, v) + '</select>';
      if (r === 'tax') return '<select class="input input-sm" data-cv aria-label="Taxonomy">' + opt(D.taxes, v) + '</select>';
      if (r === 'term' || r === 'in_term') {
        const g = Object.entries(D.terms);
        return g.length ? '<select class="input input-sm" data-cv aria-label="Term">' + g.map(([n, l]) => '<optgroup label="' + esc(n) + '">' + opt(l, v) + '</optgroup>').join('') + '</select>' : '<span class="muted small">No categories or tags yet</span>';
      }
      if (r === 'item' || r === 'children') return '<input class="input input-sm" data-cv data-pick list="' + list.id + '" autocomplete="off" placeholder="Search by title" aria-label="Item" value="' + esc(v ? (D.items[v] || '#' + v) + ' (#' + v + ')' : '') + '">';
      if (r === 'url') return '<input class="input input-sm" data-cv placeholder="/services/*" aria-label="Address, * matches the rest" value="' + esc(v) + '">';
      return '';
    };
    const row = (side, rule) => {
      const [r, v] = split(rule);
      return '<div class="tpe-cond" data-side="' + side + '"><select class="input input-sm" data-cr aria-label="Condition">' + opt(allowed().map((k) => [k, D.rules[k]]), r) + '</select>' +
        '<span class="tpe-cv">' + valueUi(r, v) + '</span><button type="button" class="icon-btn" data-cond-del title="Remove" aria-label="Remove condition">' + X + '</button></div>';
    };
    const text = (rule) => {
      const [r, v] = split(rule);
      const name = (l) => (l.find((x) => String(x[0]) === v) || [0, v])[1];
      const term = () => name(Object.values(D.terms).flat());
      return ({ url: () => v, item: () => D.items[v] || 'one item', children: () => 'pages under ' + (D.items[v] || 'an item'), type: () => 'all ' + name(D.types).toLowerCase(),
        archive: () => name(D.types) + ' listing', tax: () => name(D.taxes) + ' archives', term: () => term() + ' archive', in_term: () => 'items in ' + term() }[r] || (() => D.rules[r] || r))();
    };
    const summary = (base) => {
      const s = cs.show.map(text).join(', ');
      return (s || base || '') + (cs.hide.length ? (s || base ? '; ' : '') + 'not on ' + cs.hide.map(text).join(', ') : '');
    };
    const draw = () => {
      const ok = allowed();
      ['show', 'hide'].forEach((side) => {
        cs[side] = cs[side].filter((r) => ok.includes(split(r)[0]));
        $('[data-cond-list="' + side + '"]', root).innerHTML = cs[side].map((r) => row(side, r)).join('') ||
          '<p class="tpe-cond-empty muted small">' + esc(opts.empty ? opts.empty(side) : (side === 'show' ? 'Everywhere.' : 'No exceptions.')) + '</p>';
      });
      input.value = JSON.stringify(cs);
    };
    const read = () => {
      cs = { show: [], hide: [] };
      $$('.tpe-cond', root).forEach((el) => {
        const cv = $('[data-cv]', el);
        let v = cv ? cv.value.trim() : '';
        if (cv && cv.hasAttribute('data-pick')) {
          const m = v.match(/#(\d+)\)?\s*$/);
          v = m ? m[1] : '';
          if (v) D.items[v] = cv.value.replace(/\s*\(#\d+\)\s*$/, '');
        }
        cs[el.dataset.side].push(v ? $('[data-cr]', el).value + ':' + v : $('[data-cr]', el).value);
      });
      input.value = JSON.stringify(cs);
      if (opts.onChange) opts.onChange();
    };
    root.addEventListener('click', (e) => {
      const add = e.target.closest('[data-cond-add]');
      const del = e.target.closest('[data-cond-del]');
      if (add) {
        const ok = allowed(), side = add.dataset.condAdd;
        cs[side].push(side === 'show' ? (ok.includes('front') && !cs.show.includes('front') ? 'front' : ok[0]) : (ok.includes('search') ? 'search' : ok[0]));
        draw();
        if (opts.onChange) opts.onChange();
        const rows = $$('[data-cond-list="' + side + '"] .tpe-cond', root);
        if (rows.length) $('[data-cr]', rows[rows.length - 1]).focus();
      } else if (del) { del.closest('.tpe-cond').remove(); read(); draw(); }
    });
    root.addEventListener('change', (e) => {
      if (e.target.matches('[data-cr]')) $('.tpe-cv', e.target.closest('.tpe-cond')).innerHTML = valueUi(e.target.value, '');
      if (e.target.closest('.tpe-cond')) read();
    });
    const find = debounce(async (q) => {
      try {
        const r = await fetch(root.dataset.itemsUrl + '?q=' + encodeURIComponent(q), { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        const d = await r.json();
        list.innerHTML = (d.items || []).map((x) => '<option value="' + esc(x.label + ' (#' + x.id + ')') + '">' + esc(x.group || '') + '</option>').join('');
      } catch (e) { /* keep the list */ }
    }, 200);
    root.addEventListener('input', (e) => {
      if (e.target.hasAttribute('data-pick')) find(e.target.value.replace(/\s*\(#\d+\)\s*$/, ''));
      else if (e.target.matches('[data-cv]')) read();
    });
    root.addEventListener('focusin', (e) => { if (e.target.hasAttribute('data-pick') && !list.children.length) find(''); });
    draw();
    return { draw, summary, value: () => cs };
  };
})();
