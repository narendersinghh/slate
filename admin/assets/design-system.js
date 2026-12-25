/* Slate styles editor (Appearance › Styles): colours, variables, typography, classes and layout with live previews. */
(function () {
  'use strict';
  const { esc, $, $$, toast } = window.Slate;
  const root = $('[data-ds-editor]');
  if (!root) return;
  const cfg = JSON.parse($('[data-ds-config]').textContent || '{}');
  const ds = cfg.ds;
  ds.vars = ds.vars || [];
  ds.classes = ds.classes || [];
  const out = $('[data-ds-json]');
  const form = root.closest('form');

  const svg = (d, s = 16) => '<svg class="ic" width="' + s + '" height="' + s + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + d + '</svg>';
  const IC = {
    plus: svg('<path d="M12 5v14M5 12h14"/>'), trash: svg('<path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6"/>', 15),
    copy: svg('<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h10"/>', 13),
    search: svg('<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>', 15), dup: svg('<rect x="8" y="8" width="13" height="13" rx="2"/><path d="M4 16V4h12"/>', 15),
    palette: svg('<circle cx="13.5" cy="6.5" r="1"/><circle cx="17.5" cy="10.5" r="1"/><circle cx="8.5" cy="7.5" r="1"/><circle cx="6.5" cy="12.5" r="1"/><path d="M12 2a10 10 0 0 0 0 20c1.7 0 2-1.4 1.3-2.4-.6-1-.2-2.6 1.4-2.6H17a5 5 0 0 0 5-5c0-5.5-4.5-10-10-10Z"/>'),
    vars: svg('<path d="M8 4c-2 0-3 1-3 3v2c0 1.5-1 3-2 3 1 0 2 1.5 2 3v2c0 2 1 3 3 3M16 4c2 0 3 1 3 3v2c0 1.5 1 3 2 3-1 0-2 1.5-2 3v2c0 2-1 3-3 3"/>'),
    type: svg('<path d="M4 7V4h16v3M9 20h6M12 4v16"/>'), cls: svg('<path d="m18 16 4-4-4-4M6 8l-4 4 4 4M14.5 4l-5 16"/>'),
    layout: svg('<rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M9 21V9"/>'),
    check: svg('<path d="M9 12l2 2 4-4"/><circle cx="12" cy="12" r="9"/>'), reset: svg('<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>', 14),
    desktop: svg('<rect x="2" y="4" width="20" height="13" rx="2"/><path d="M8 21h8M12 17v4"/>', 14), tablet: svg('<rect x="5" y="2" width="14" height="20" rx="2"/><path d="M11 18h2"/>', 14),
    mobile: svg('<rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/>', 14), wand: svg('<path d="m15 4 5 5L9 20H4v-5z"/><path d="m13 6 5 5"/>', 14),
  };
  const TABS = [['colours', 'Colours', IC.palette], ['typography', 'Typography', IC.type], ['classes', 'Classes', IC.cls], ['variables', 'Variables', IC.vars], ['layout', 'Layout', IC.layout], ['check', 'Check', IC.check]];
  const ROLES = cfg.colorRoles || {};
  const GROUPS = cfg.classGroups || {};
  const KINDS = cfg.varKinds || {};
  const STARTERS = cfg.starterClasses || {};
  const BUILTIN = cfg.builtinClasses || {};
  // Screen widths of the responsive previews (the website's own breakpoints for tablet and phone styles).
  const DEVICES = { desktop: ['Desktop', 1440], tablet: ['Tablet', 768], mobile: ['Phone', 390] };
  let device = 'desktop';
  let clsGroup = '';
  let pvAuto = true;
  let tab = (location.hash.slice(1) || '').replace('ds-', '');
  if (!TABS.some((t) => t[0] === tab)) tab = 'colours';
  let curClass = 0;
  let classQuery = '';
  let lastArea = null;

  const slug = (v) => String(v || '').toLowerCase().trim().replace(/[\s_]+/g, '-').replace(/[^a-z0-9-]/g, '').replace(/^-+|-+$/g, '');
  const clsName = (v) => String(v || '').replace(/\s+/g, '-').replace(/[^a-zA-Z0-9_-]/g, '').replace(/^[0-9]+/, '');
  const isHex = (v) => /^#[0-9a-f]{6}$/i.test(v);
  const copy = (text) => navigator.clipboard?.writeText(text).then(() => toast('Copied ' + text));
  let ready = false; // the first render is not a change
  // changed = false for view-only updates (tabs, previews, filters): they must not mark the form as changed.
  const sync = (changed = true) => { out.value = JSON.stringify(ds); if (changed && ready && form) form.dispatchEvent(new Event('input', { bubbles: true })); preview(); };
  const devW = () => device === 'tablet' ? Math.min(DEVICES.tablet[1], +ds.layout.bp_tablet) : device === 'mobile' ? Math.min(DEVICES.mobile[1], +ds.layout.bp_mobile) : DEVICES.desktop[1];
  // Font size at a screen width, the way the website makes sizes fluid (DesignSystem::fluid): clamp(62%, size/14.4 vw, size).
  const sizeAt = (px, w) => { px = +px; if (!ds.responsive || px <= 20) return px; const min = Math.max(16, px * 0.62); return Math.round(Math.max(min, Math.min(px, w * px / 1440)) * 10) / 10; };
  const roleOf = (c) => (c.role && ROLES[c.role]) ? c.role : (ROLES[c.id] ? c.id : '');
  const byRole = (role) => ds.colors.find((c) => roleOf(c) === role);
  const roleVar = (role, fb) => { const c = byRole(role); return c ? 'var(--color-' + c.id + ')' : fb; };
  const rgb = (v) => {
    v = String(v || '').trim().toLowerCase();
    let m = v.match(/^#([0-9a-f]{3,4})$/); if (m) return [0, 1, 2].map((i) => parseInt(m[1][i] + m[1][i], 16));
    m = v.match(/^#([0-9a-f]{6})([0-9a-f]{2})?$/); if (m) return [0, 2, 4].map((i) => parseInt(m[1].slice(i, i + 2), 16));
    m = v.match(/^rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)/); if (m) return [+m[1], +m[2], +m[3]];
    return v === 'white' ? [255, 255, 255] : v === 'black' ? [0, 0, 0] : null;
  };
  const lum = (c) => { const l = c.map((x) => { x /= 255; return x <= 0.03928 ? x / 12.92 : Math.pow((x + 0.055) / 1.055, 2.4); }); return 0.2126 * l[0] + 0.7152 * l[1] + 0.0722 * l[2]; };
  const contrast = (a, b) => { const x = rgb(a), y = rgb(b); if (!x || !y) return null; const [h, l] = [Math.max(lum(x), lum(y)), Math.min(lum(x), lum(y))]; return Math.round((h + 0.05) / (l + 0.05) * 10) / 10; };
  const grade = (r) => r === null ? '' : r >= 7 ? 'AAA' : r >= 4.5 ? 'AA' : r >= 3 ? 'AA large' : 'Low';
  const groupOf = (c) => {
    if (c.group && GROUPS[c.group]) return c.group;
    const n = String(c.name || '').toLowerCase();
    if (/^(btn|button|cta)/.test(n)) return 'buttons';
    if (/^(eyebrow|lead|kicker|overline|title|heading|h[1-6]$|subtitle|caption|label|quote|prose|small|display|text-(xs|sm|lg|xl))/.test(n)) return 'text';
    if (/^(container|section|grid|row|cols?|stack|flow|flex|cluster|wrap|split|hero|band|layout|sidebar|center)/.test(n)) return 'layout';
    if (/^(card|box|panel|tile|icon|stat|feature|testimonial|pricing|team|media|badge|pill|tag)/.test(n)) return 'cards';
    return 'utilities';
  };
  const kindOf = (x) => {
    const n = String(x.name || '').toLowerCase(), v = String(x.value || '').trim().toLowerCase();
    if (/shadow|elevation/.test(n) || /^(inset\s+)?-?\d[\w.]*\s+-?\d[\w.]*\s+.*(rgba?|hsla?|#)/.test(v)) return 'shadow';
    if (/^(space|spacing|gap|pad|margin|stack|section)/.test(n)) return 'spacing';
    if (/^(fs|font|text|type|leading|tracking)/.test(n)) return 'font';
    if (/gradient|^(color|colour|bg|brand|tint|shade)/.test(n) || /^(#|rgba?\(|hsla?\(|(linear|radial|conic)-gradient|var\(--color)/.test(v)) return 'color';
    if (/^(size|width|height|radius|icon|max|min|w-|h-)/.test(n) || /^-?[\d.]+(px|rem|em|%|vw|vh|ch)$/.test(v)) return 'size';
    return 'other';
  };
  const decls = (css) => String(css || '').split(/[;\n]/).map((d) => d.split(':')).filter((d) => d.length > 1 && d[0].trim() && d.slice(1).join(':').trim())
    .map((d) => d[0].trim().toLowerCase() + ':' + d.slice(1).join(':').trim().replace(/\s+/g, ' ')).sort().join(';');
  const squash = (css) => String(css || '').replace(/\s+/g, '');

  // ---- fonts and preview CSS ----
  const loaded = new Set();
  const own = cfg.ownFonts || {};
  const loadFont = (f) => {
    if (!f || loaded.has(f) || cfg.systemFonts[f] || own[f]) return;
    loaded.add(f);
    const l = document.createElement('link');
    l.rel = 'stylesheet';
    l.href = 'https://fonts.googleapis.com/css2?family=' + f.replace(/ /g, '+') + (cfg.singleWeightFonts.includes(f) ? ':ital@0;1' : ':wght@300;400;500;600;700;800') + '&display=swap';
    document.head.appendChild(l);
  };
  const family = (f) => own[f] ? own[f] : cfg.systemFonts[f] ? (f === 'Georgia' ? 'Georgia, serif' : f === 'ui-monospace' ? 'ui-monospace, monospace' : 'system-ui, sans-serif') : '"' + f + '", system-ui, sans-serif';
  const clean = (css) => String(css || '').replace(/[<>{}]/g, '');
  let styleEl = null;
  function preview() {
    if (!styleEl) { styleEl = document.createElement('style'); document.head.appendChild(styleEl); }
    const v = [];
    ds.colors.forEach((c) => v.push('--color-' + c.id + ':' + clean(c.value)));
    v.push('--font-heading:' + family(ds.fonts.heading), '--font-body:' + family(ds.fonts.body), '--font-accent:' + (ds.fonts.accent ? family(ds.fonts.accent) : 'var(--font-heading)'));
    // Sizes as they are at the chosen preview width (Desktop / Tablet / Phone), like the website's fluid sizes.
    Object.entries(ds.type).forEach(([k, t]) => { const px = sizeAt(t.size, devW()); v.push('--fs-' + k + ':' + px + 'px', '--type-' + k + ':' + t.weight + ' ' + px + 'px/' + t.line + ' var(--font-' + t.font + ')'); });
    const L = ds.layout;
    const phone = device === 'mobile';
    v.push('--container:' + L.container + 'px', '--gutter:' + (phone ? L.gutter_mobile : L.gutter) + 'px', '--gutter-mobile:' + L.gutter_mobile + 'px', '--radius:' + L.radius + 'px', '--radius-button:' + L.button_radius + 'px',
      '--section-space:' + (phone ? L.section_space_mobile : L.section_space) + 'px', '--section-space-mobile:' + L.section_space_mobile + 'px', '--bp-tablet:' + L.bp_tablet + 'px', '--bp-mobile:' + L.bp_mobile + 'px', '--accent:var(--color-primary)');
    ds.vars.forEach((x) => { if (x.name && x.value) v.push('--' + x.name + ':' + clean(x.value)); });
    let css = '.dse-scope{' + v.join(';') + '}.dse-stage{font:var(--type-body);color:var(--color-text, #1f1f1f)}';
    // Only inside the preview stage, so classes such as .btn never restyle the dashboard itself.
    // Tablet and phone styles follow the website's breakpoints (they show when this window is that narrow).
    const resp = { tablet: '', mobile: '' };
    ds.classes.forEach((c) => {
      if (!c.name) return;
      if (c.css) css += '.dse-stage .' + c.name + '{' + clean(c.css) + '}';
      if (c.hover) css += '.dse-stage .' + c.name + ':hover{' + clean(c.hover) + '}';
      ['tablet', 'mobile'].forEach((k) => { if (c[k]) resp[k] += '.dse-stage .' + c.name + '{' + clean(c[k]) + '}'; });
      // The Tablet and Phone preview widths show those styles whatever the size of this window.
      if (c.tablet) css += '.dse-stage[data-w="tablet"] .' + c.name + ',.dse-stage[data-w="mobile"] .' + c.name + '{' + clean(c.tablet) + '}';
      if (c.mobile) css += '.dse-stage[data-w="mobile"] .' + c.name + '{' + clean(c.mobile) + '}';
    });
    if (resp.tablet) css += '@media (max-width:' + (+L.bp_tablet) + 'px){' + resp.tablet + '}';
    if (resp.mobile) css += '@media (max-width:' + (+L.bp_mobile) + 'px){' + resp.mobile + '}';
    styleEl.textContent = css;
    loadFont(ds.fonts.heading);
    loadFont(ds.fonts.body);
    loadFont(ds.fonts.accent);
  }

  // ---- shell ----
  function render() {
    root.innerHTML = '<nav class="dse-tabs" role="tablist">' + TABS.map(([k, l, ic]) => '<button type="button" role="tab" aria-selected="' + (k === tab) + '" class="' + (k === tab ? 'is-on' : '') + '" data-tab="' + k + '">' + ic + '<span>' + l + '</span></button>').join('') + '</nav>' +
      '<div class="dse-pane dse-scope" data-pane>' + ({ colours, variables, typography, classes, layout, check })[tab]() + '</div>';
    sync(false);
  }
  const pane = () => $('[data-pane]', root);
  const rerender = (changed = true) => { pane().innerHTML = ({ colours, variables, typography, classes, layout, check })[tab](); sync(changed); };
  const deviceSeg = (label) => '<div class="dse-seg dse-devices" role="group" aria-label="' + esc(label || 'Preview width') + '">' + Object.entries(DEVICES).map(([k, [l]]) =>
    '<button type="button" class="' + (k === device ? 'is-on' : '') + '" data-device="' + k + '" aria-pressed="' + (k === device) + '">' + IC[k] + ' ' + l + '</button>').join('') + '</div>';

  // ---- colours ----
  const roleSelect = (c) => '<select class="input input-sm dse-role" data-c="role" aria-label="Role of this colour" title="What this colour is for">' +
    '<option value="">No role</option>' + Object.entries(ROLES).map(([k, d]) => '<option value="' + k + '"' + (roleOf(c) === k ? ' selected' : '') + ' title="' + esc(d) + '">' + esc(k[0].toUpperCase() + k.slice(1)) + '</option>').join('') + '</select>';
  // Contrast of the colour against the page background (text roles) or of white text on it (buttons, dark sections).
  const contrastBadge = (c) => {
    const bg = byRole('background');
    const role = roleOf(c);
    const onWhite = ['primary', 'secondary', 'danger', 'success'].includes(role);
    // Only where it matters: text colours on the background, white text on button and section colours.
    const r = onWhite ? contrast('#ffffff', c.value) : bg && c !== bg && ['text', 'heading', 'muted', 'warning'].includes(role) ? contrast(c.value, bg.value) : null;
    if (r === null) return '';
    const g = grade(r);
    return '<span class="dse-badge is-' + (g === 'Low' ? 'bad' : g === 'AA large' ? 'meh' : 'ok') + '" data-contrast title="' + (onWhite ? 'White text on this colour' : 'This colour on the background') + '">' + (onWhite ? 'White text ' : 'On background ') + r + ':1 · ' + g + '</span>';
  };
  const paletteDemo = () => {
    const v = (role, fb) => roleVar(role, fb);
    return '<div class="dse-demo" data-demo style="background:' + v('background', '#fff') + ';color:' + v('text', '#1f1f1f') + '">' +
      '<p class="dse-demo-eyebrow" style="color:' + v('primary', '#333') + '">Eyebrow</p>' +
      '<p class="dse-demo-h" style="color:' + v('heading', v('text', '#1f1f1f')) + ';font-family:var(--font-heading)">A heading in your colours</p>' +
      '<p style="margin:0 0 4px">Body text on the page background, with <a href="#" onclick="return false" style="color:' + v('primary', '#333') + '">a link</a>.</p>' +
      '<p style="margin:0 0 12px;font-size:13px;color:' + v('muted', '#6b6b6b') + '">Muted text for captions and notes.</p>' +
      '<div class="dse-demo-row"><span class="dse-demo-btn" style="background:' + v('primary', '#333') + '">Primary button</span>' +
        '<span class="dse-demo-btn is-outline" style="color:' + v('primary', '#333') + '">Outline</span>' +
        '<span class="dse-demo-badge" style="background:' + v('accent', '#eee') + '">Accent</span></div>' +
      '<div class="dse-demo-card" style="background:' + v('surface', 'transparent') + ';border-color:' + v('border', 'rgba(0,0,0,.12)') + '">Card on the surface colour with a border</div>' +
      '<div class="dse-demo-dark" style="background:' + v('secondary', '#111') + ';color:' + v('background', '#fff') + '">Dark section</div>' +
    '</div>';
  };
  function colours() {
    const missing = ['primary', 'text', 'background'].filter((r) => !byRole(r));
    return '<p class="dse-intro">Your brand colours. Give each one a <strong>role</strong> (what it is for) so pages, templates and AI agents use them the same way. Use them anywhere as <code>var(--color-…)</code>, or add the classes <code>text-…</code> and <code>bg-…</code> to an element.</p>' +
      (missing.length ? '<p class="dse-warn" data-role-warn>No colour has the role ' + missing.map((r) => '<strong>' + r + '</strong>').join(', ') + ' yet.</p>' : '') +
      '<div class="dse-colors-wrap"><div class="dse-colors">' + ds.colors.map((c, i) =>
        '<div class="dse-color" data-i="' + i + '">' +
          '<label class="dse-swatch" style="background:' + esc(c.value) + '" title="Pick a colour"><input type="color" data-c="picker" value="' + esc(isHex(c.value) ? c.value : '#000000') + '"></label>' +
          '<div class="dse-color-body">' +
            '<input class="dse-plain dse-strong" data-c="name" value="' + esc(c.name) + '" aria-label="Colour name">' +
            '<input class="input input-sm dse-mono" data-c="value" value="' + esc(c.value) + '" aria-label="Colour value" spellcheck="false">' +
            roleSelect(c) +
            '<button type="button" class="dse-chip" data-copy="var(--color-' + esc(c.id) + ')" title="Copy">' + IC.copy + '--color-' + esc(c.id) + '</button>' +
            contrastBadge(c) +
          '</div>' +
          '<button type="button" class="icon-btn dse-del" data-c="del" title="Remove colour" aria-label="Remove ' + esc(c.name) + '">' + IC.trash + '</button>' +
        '</div>').join('') +
        '<button type="button" class="dse-add-card" data-add-color>' + IC.plus + '<span>Add colour</span></button>' +
      '</div>' +
      '<aside class="dse-demo-wrap"><span class="muted small">Live preview</span>' + paletteDemo() + '</aside></div>';
  }

  // ---- variables ----
  const PRESETS = [
    ['Spacing', 'space-m', '24px'], ['Shadow', 'shadow-soft', '0 10px 30px rgba(0, 0, 0, .08)'],
    ['Gradient', 'gradient-brand', 'linear-gradient(135deg, var(--color-primary), var(--color-accent))'],
    ['Size', 'size-icon', '48px'], ['Font size', 'fs-lead', '20px'], ['Custom', '', ''],
    ['Spacing scale', [['space-xs', '8px'], ['space-s', '16px'], ['space-m', '24px'], ['space-l', '40px'], ['space-xl', '64px']]],
    ['Shadow set', [['shadow-sm', '0 1px 3px rgba(0, 0, 0, .08)'], ['shadow-card', '0 10px 30px rgba(0, 0, 0, .08)'], ['shadow-lg', '0 24px 60px rgba(0, 0, 0, .14)']]],
  ];
  const KIND_ORDER = ['spacing', 'shadow', 'color', 'size', 'font', 'other'];
  const varPreview = (val) => {
    const v = String(val || '').trim();
    if (/gradient\(|^#|^rgb|^hsl|^var\(--color/i.test(v)) return '<span class="dse-vp" style="background:' + esc(clean(v)) + '"></span>';
    if (/^-?\d|^0 /.test(v) && /\d(px|rem|em|%|vw|vh)?\s+\d/.test(v) && /rgba?|#/.test(v)) return '<span class="dse-vp is-shadow" style="box-shadow:' + esc(clean(v)) + '"></span>';
    const m = v.match(/^(\d+(?:\.\d+)?)(px|rem|em)$/);
    if (m) { const px = m[2] === 'px' ? +m[1] : +m[1] * 16; return '<span class="dse-vp is-size"><i style="width:' + Math.min(100, Math.max(4, px)) + '%"></i></span>'; }
    return '<span class="dse-vp is-text">Aa</span>';
  };
  function builtins() {
    const list = ds.colors.map((c) => '--color-' + c.id).concat(['--font-heading', '--font-body', '--font-accent'], Object.keys(ds.type).map((k) => '--type-' + k), Object.keys(ds.type).map((k) => '--fs-' + k), ['--container', '--gutter', '--gutter-mobile', '--radius', '--radius-button', '--section-space', '--section-space-mobile', '--bp-tablet', '--bp-mobile']);
    return list;
  }
  const varRow = (x, i) =>
        '<div class="dse-var" data-i="' + i + '">' + varPreview(x.value) +
          '<label class="dse-var-name"><span>--</span><input class="input input-sm dse-mono" data-v="name" value="' + esc(x.name) + '" placeholder="name" aria-label="Variable name" spellcheck="false"></label>' +
          '<input class="input input-sm dse-mono dse-var-value" data-v="value" value="' + esc(x.value) + '" placeholder="value, e.g. 24px" aria-label="Value" spellcheck="false">' +
          '<button type="button" class="icon-btn" data-copy="var(--' + esc(x.name) + ')" title="Copy var(--' + esc(x.name) + ')" aria-label="Copy">' + IC.copy + '</button>' +
          '<button type="button" class="icon-btn dse-del" data-v="del" title="Remove" aria-label="Remove variable">' + IC.trash + '</button>' +
        '</div>';
  function variables() {
    // Grouped by kind (guessed from the name and value), so a spacing scale or a set of shadows reads as one list.
    const groups = {};
    ds.vars.forEach((x, i) => { (groups[kindOf(x)] = groups[kindOf(x)] || []).push([x, i]); });
    return '<p class="dse-intro">Your own values for spacing, shadows, gradients and sizes. Change a value once and every place that uses <code>var(--name)</code> follows. Classes and pages should use these instead of repeating the same numbers.</p>' +
      '<div class="dse-presets"><span class="muted small">Add</span>' + PRESETS.map(([l], i) => '<button type="button" class="btn btn-sm" data-preset="' + i + '">' + IC.plus + ' ' + l + '</button>').join('') + '</div>' +
      (ds.vars.length ? KIND_ORDER.filter((k) => groups[k]).map((k) => '<div class="dse-vgroup" data-kind="' + k + '"><h4 class="dse-group-title">' + esc(KINDS[k] || k) + ' <span class="muted">' + groups[k].length + '</span></h4>' +
        '<div class="dse-vars">' + groups[k].map(([x, i]) => varRow(x, i)).join('') + '</div></div>').join('')
        : '<div class="dse-empty">' + IC.vars + '<strong>No variables yet</strong><span class="muted small">Pick one of the starters above.</span></div>') +
      '<details class="dse-builtins"><summary>Built-in variables (' + builtins().length + ')</summary><div>' +
        builtins().map((n) => '<button type="button" class="dse-chip" data-copy="var(' + n + ')">' + IC.copy + n + '</button>').join('') + '</div></details>';
  }

  // ---- typography ----
  const fontOptions = (cur, optional) => {
    const list = !cur || cfg.fonts.includes(cur) || cfg.systemFonts[cur] || own[cur] ? cfg.fonts : [cur].concat(cfg.fonts);
    const mine = Object.keys(own);
    return (optional ? '<option value=""' + (cur ? '' : ' selected') + '>None (uses the heading font)</option>' : '') +
      (mine.length ? '<optgroup label="Self-hosted">' + mine.map((f) => '<option' + (f === cur ? ' selected' : '') + '>' + esc(f) + '</option>').join('') + '</optgroup>' : '') + '<optgroup label="Google Fonts">' + list.map((f) => '<option' + (f === cur ? ' selected' : '') + '>' + esc(f) + '</option>').join('') + '</optgroup>' +
      '<optgroup label="System">' + Object.entries(cfg.systemFonts).map(([k, l]) => '<option value="' + esc(k) + '"' + (k === cur ? ' selected' : '') + '>' + esc(l) + '</option>').join('') + '</optgroup>';
  };
  const fontFamily = (k) => ds.fonts[k] ? family(ds.fonts[k]) : family(ds.fonts.heading);
  const num = (k, f, v, step, min, max, label) => '<label class="dse-num"><span>' + label + '</span><input class="input input-sm" type="number" data-t="' + k + '" data-f="' + f + '" value="' + v + '" step="' + step + '" min="' + min + '" max="' + max + '"></label>';
  const RATIOS = [['1.125', 'Major second'], ['1.2', 'Minor third'], ['1.25', 'Major third'], ['1.333', 'Perfect fourth'], ['1.414', 'Augmented fourth'], ['1.5', 'Perfect fifth'], ['1.618', 'Golden ratio']];
  let genBase = Math.round(+ds.type.body.size) || 16;
  let genRatio = '1.25';
  const genScale = () => {
    const b = Math.max(12, Math.min(24, +genBase || 16)), r = +genRatio;
    const o = {};
    ['h6', 'h5', 'h4', 'h3', 'h2', 'h1'].forEach((k, n) => { o[k] = Math.round(b * Math.pow(r, n)); });
    o.body = b; o.small = Math.round(b / r * 10) / 10;
    return o;
  };
  const genPreview = () => { const s = genScale(); return ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'body', 'small'].map((k) => '<span><b>' + k + '</b> ' + s[k] + '</span>').join(''); };
  const sizesLine = (px) => Object.entries(DEVICES).map(([k, [l]]) => {
    const w = k === 'desktop' ? DEVICES.desktop[1] : k === 'tablet' ? Math.min(DEVICES.tablet[1], +ds.layout.bp_tablet) : Math.min(DEVICES.mobile[1], +ds.layout.bp_mobile);
    return '<span class="' + (k === device ? 'is-on' : '') + '" title="' + l + '">' + IC[k] + sizeAt(px, w) + 'px</span>';
  }).join(' ');
  function typography() {
    return '<div class="dse-fonts">' +
        [['heading', 'Heading font', 'Aa Bb Cc'], ['body', 'Body font', 'The quick brown fox jumps over the lazy dog.'], ['accent', 'Accent font <small>(optional) · var(--font-accent)</small>', '<em>Aa</em> Bb Cc']].map(([k, label, text]) =>
          '<div class="dse-font card"><span class="muted small">' + label + '</span>' +
          '<div class="dse-font-sample" style="font-family:' + esc(fontFamily(k)) + '">' + text + '</div>' +
          '<select class="input" data-font="' + k + '">' + fontOptions(ds.fonts[k] || '', k === 'accent') + '</select></div>').join('') +
      '</div>' +
      '<label class="switch-row"><input type="checkbox" class="switch" data-flag="fonts.google"' + (ds.fonts.google ? ' checked' : '') + '><span>Load fonts from Google Fonts</span></label>' +
      '<h3 class="section-title">Type scale</h3>' +
      '<div class="dse-gen card"><div class="dse-gen-row">' +
        '<label class="dse-num"><span>Base size</span><input class="input input-sm" type="number" data-gen="base" value="' + esc(genBase) + '" min="12" max="24" step="1"></label>' +
        '<label class="dse-num"><span>Ratio</span><select class="input input-sm" data-gen="ratio">' + RATIOS.map(([r, l]) => '<option value="' + r + '"' + (+r === +genRatio ? ' selected' : '') + '>' + r + ' · ' + esc(l) + '</option>').join('') + '</select></label>' +
        '<div class="dse-gen-out" data-gen-out>' + genPreview() + '</div>' +
        '<button type="button" class="btn btn-sm" data-gen-apply>' + IC.wand + ' Apply to h1–h6 and small</button>' +
      '</div><p class="muted small" style="margin:0">Each heading level is the one below it × the ratio (h6 = base, h1 = base × ratio⁵); body text gets the base size. Adjust single sizes below afterwards.</p></div>' +
      '<div class="dse-type-head"><h3 class="section-title">Text styles</h3>' + deviceSeg('Preview the sizes on') + '</div>' +
      '<p class="muted small" style="margin:0">' + (ds.responsive ? 'Sizes over 20px shrink on smaller screens (down to about 62%). The samples show the size at ' + devW() + 'px wide.' : 'Fluid sizes are off: every screen gets the same sizes.') + '</p>' +
      '<div class="dse-scale" data-w="' + device + '">' + Object.entries(cfg.typeKeys).map(([k, label]) => {
        const t = ds.type[k];
        return '<div class="dse-type" data-k="' + k + '">' +
          '<div class="dse-type-sample"><small class="muted">' + esc(label) + ' · <code>var(--type-' + k + ')</code> · <span data-sizes>' + sizesLine(t.size) + '</span></small>' +
            '<div style="font:var(--type-' + k + ');letter-spacing:' + t.tracking + 'em">' + (k === 'body' || k === 'small' ? 'Readable copy for every page of the site.' : k === 'button' ? 'Get started' : 'The quick brown fox') + '</div></div>' +
          '<div class="dse-type-controls">' +
            '<label class="dse-num"><span>Font</span><select class="input input-sm" data-t="' + k + '" data-f="font"><option value="heading"' + (t.font === 'heading' ? ' selected' : '') + '>Heading</option><option value="body"' + (t.font === 'body' ? ' selected' : '') + '>Body</option></select></label>' +
            num(k, 'size', t.size, 1, 8, 160, 'Size') +
            '<label class="dse-num"><span>Weight</span><select class="input input-sm" data-t="' + k + '" data-f="weight">' + [300, 400, 500, 600, 700, 800, 900].map((w) => '<option' + (+t.weight === w ? ' selected' : '') + '>' + w + '</option>').join('') + '</select></label>' +
            num(k, 'line', t.line, 0.05, 0.8, 3, 'Line') + num(k, 'tracking', t.tracking, 0.01, -0.2, 0.5, 'Spacing') +
          '</div></div>';
      }).join('') + '</div>' +
      '<div class="stack-sm" style="margin-top:16px">' +
        '<label class="switch-row"><input type="checkbox" class="switch" data-flag="responsive"' + (ds.responsive ? ' checked' : '') + '><span>Fluid sizes: large headings scale down on phones</span></label>' +
        '<label class="switch-row"><input type="checkbox" class="switch" data-flag="apply_elements"' + (ds.apply_elements ? ' checked' : '') + '><span>Apply these styles to body text and h1 to h6 automatically <small class="muted">(turn off for mirrored designs that style their own elements)</small></span></label>' +
      '</div>';
  }

  // ---- classes ----
  const SNIPPETS = [
    ['Padding', 'padding: 16px 24px;'], ['Rounded', 'border-radius: var(--radius);'], ['Shadow', 'box-shadow: 0 10px 30px rgba(0, 0, 0, .08);'],
    ['Primary background', 'background: var(--color-primary);\ncolor: #fff;'], ['Text colour', 'color: var(--color-primary);'], ['Border', 'border: 1px solid rgba(0, 0, 0, .1);'],
    ['Flex row', 'display: flex;\nalign-items: center;\ngap: 12px;'], ['Grid', 'display: grid;\ngrid-template-columns: repeat(auto-fit, minmax(240px, 1fr));\ngap: 24px;'],
    ['Centre text', 'text-align: center;'], ['Smooth change', 'transition: all .2s ease;'], ['Lift', 'transform: translateY(-2px);'],
  ];
  const sample = (type, name) => type === 'button' ? '<a class="' + esc(name) + '" href="#" onclick="return false">Button text</a>'
    : type === 'text' ? '<p class="' + esc(name) + '">A line of text styled with this class. Hover to see the hover style.</p>'
      : type === 'layout' ? '<div class="' + esc(name) + '">' + [1, 2, 3, 4, 5, 6].map((n) => '<div class="dse-ph">Item ' + n + '</div>').join('') + '</div>'
        : '<div class="' + esc(name) + '"><strong>Card title</strong><p style="margin:.4em 0 0">Some content inside the element.</p></div>';
  const PV_BY_GROUP = { buttons: 'button', text: 'text', layout: 'layout', cards: 'card', utilities: 'card' };
  let pvType = 'card';
  const GROUP_ORDER = ['buttons', 'text', 'layout', 'cards', 'utilities'];
  const clsItem = (x, i) => '<button type="button" class="' + (i === curClass ? 'is-on' : '') + '" data-cls="' + i + '"><code>.' + esc(x.name || 'unnamed') + '</code>' +
    (BUILTIN[x.name] !== undefined ? '<small class="dse-tag">built-in</small>' : '') +
    (x.hover || x.tablet || x.mobile ? '<small>' + ['hover', 'tablet', 'mobile'].filter((k) => x[k]).join(' · ') + '</small>' : '') + '</button>';
  function classes() {
    const q = classQuery.toLowerCase();
    const list = ds.classes.map((c, i) => [c, i]).filter(([c]) => (!q || c.name.toLowerCase().includes(q) || String(c.css || '').toLowerCase().includes(q)) && (!clsGroup || groupOf(c) === clsGroup));
    if (curClass >= ds.classes.length) curClass = Math.max(0, ds.classes.length - 1);
    const c = ds.classes[curClass];
    if (c && pvAuto) pvType = PV_BY_GROUP[groupOf(c)] || 'card';
    const dupe = c && ds.classes.some((x, i) => i !== curClass && x.name && x.name === c.name);
    const same = c && decls(c.css) ? ds.classes.find((x, i) => i !== curClass && decls(x.css) === decls(c.css)) : null;
    const allVars = builtins().concat(ds.vars.filter((x) => x.name).map((x) => '--' + x.name));
    const counts = {};
    ds.classes.forEach((x) => { counts[groupOf(x)] = (counts[groupOf(x)] || 0) + 1; });
    const have = new Set(ds.classes.map((x) => x.name));
    const lib = Object.keys(STARTERS).filter((n) => !have.has(n));
    const isContainer = c && c.name === 'container';
    const containerOff = isContainer && squash(c.css) !== squash(cfg.containerCss);
    return '<p class="dse-intro">Reusable styles. Add the class to any element (<code>class="name"</code>) in the editor, templates or on-page editing. Pages should be built from these classes instead of their own one-off CSS.</p>' +
      '<div class="dse-classes">' +
        '<aside class="dse-cls-list">' +
          '<label class="dse-q">' + IC.search + '<input class="input input-sm" type="search" data-cls-q value="' + esc(classQuery) + '" placeholder="Find a class or a property"></label>' +
          '<div class="dse-gchips" role="group" aria-label="Show group"><button type="button" class="dse-gchip' + (!clsGroup ? ' is-on' : '') + '" data-cls-group="">All <span>' + ds.classes.length + '</span></button>' +
            GROUP_ORDER.map((g) => '<button type="button" class="dse-gchip' + (clsGroup === g ? ' is-on' : '') + '" data-cls-group="' + g + '">' + esc(GROUPS[g] || g) + ' <span>' + (counts[g] || 0) + '</span></button>').join('') + '</div>' +
          '<div class="dse-cls-items">' + (list.length ? GROUP_ORDER.map((g) => {
            const items = list.filter(([x]) => groupOf(x) === g);
            return items.length ? '<div class="dse-cls-group" data-group="' + g + '"><span class="dse-group-label">' + esc(GROUPS[g] || g) + '</span>' + items.map(([x, i]) => clsItem(x, i)).join('') + '</div>' : '';
          }).join('') : '<p class="muted small">No class matches.</p>') + '</div>' +
          '<button type="button" class="btn btn-sm btn-block" data-new-cls>' + IC.plus + ' New class</button>' +
          (lib.length ? '<details class="dse-lib"><summary>' + IC.plus + ' Add from library (' + lib.length + ')</summary><div>' +
            lib.map((n) => '<button type="button" class="dse-chip" data-starter="' + esc(n) + '" title="' + esc(STARTERS[n].css) + '"><code>.' + esc(n) + '</code><small>' + esc(GROUPS[STARTERS[n].group] || '') + '</small></button>').join('') + '</div></details>' : '') +
        '</aside>' +
        (c ? '<section class="dse-cls-edit">' +
          '<div class="dse-cls-head">' +
            '<label class="dse-cls-name"><span>.</span><input class="input dse-mono" data-k="name" value="' + esc(c.name) + '" placeholder="card-shadow" spellcheck="false" aria-label="Class name"></label>' +
            '<button type="button" class="btn btn-sm btn-ghost" data-copy=\'class="' + esc(c.name) + '"\'>' + IC.copy + ' Copy</button>' +
            '<button type="button" class="btn btn-sm btn-ghost" data-dup-cls>' + IC.dup + ' Duplicate</button>' +
            '<button type="button" class="btn btn-sm btn-ghost btn-danger" data-del-cls>' + IC.trash + ' Delete</button>' +
          '</div>' +
          (dupe ? '<p class="dse-warn">Another class already has this name. Rename one of them.</p>' : '') +
          (same ? '<p class="dse-warn" data-same-css>.' + esc(same.name) + ' has exactly the same styles. Use one class for both.</p>' : '') +
          (isContainer ? '<div class="dse-note" data-container-note><p>The content width and side padding of <code>.container</code> come from <strong>Layout</strong> (<code>var(--container)</code>, <code>var(--gutter)</code>). Change those there; keep this rule as it is.</p>' +
            (containerOff ? '<p class="dse-warn" style="margin-top:6px">' + (/var\(--container\)/.test(c.css) ? 'This rule differs from the built-in one.' : 'This rule does not use var(--container): the Content width setting has no effect.') + '</p>' +
              '<button type="button" class="btn btn-sm" data-reset-container>' + IC.reset + ' Use the built-in rule</button>' : '') + '</div>' : '') +
          '<div class="dse-cls-meta"><label class="dse-num"><span>Group</span><select class="input input-sm" data-k="group">' +
            '<option value="">Automatic (' + esc(GROUPS[groupOf({ name: c.name })] || '') + ')</option>' + GROUP_ORDER.map((g) => '<option value="' + g + '"' + (c.group === g ? ' selected' : '') + '>' + esc(GROUPS[g]) + '</option>').join('') + '</select></label>' +
            (BUILTIN[c.name] !== undefined && squash(BUILTIN[c.name]) !== squash(c.css) && !isContainer ? '<button type="button" class="btn btn-sm btn-ghost" data-reset-builtin>' + IC.reset + ' Built-in styles</button>' : '') + '</div>' +
          '<div class="dse-cls-preview"><div class="dse-seg dse-seg-split"><span>' + [['card', 'Box'], ['button', 'Button'], ['text', 'Text'], ['layout', 'Grid']].map(([k, l]) => '<button type="button" class="' + (k === pvType ? 'is-on' : '') + '" data-pv="' + k + '">' + l + '</button>').join('') + '</span>' +
            '<span>' + Object.entries(DEVICES).map(([k, [l]]) => '<button type="button" class="' + (k === device ? 'is-on' : '') + '" data-device="' + k + '" title="' + l + ' styles">' + IC[k] + '<span class="sr-only">' + l + '</span></button>').join('') + '</span></div>' +
            '<div class="dse-stage-wrap"><div class="dse-stage" data-stage data-w="' + device + '" style="max-width:' + (device === 'desktop' ? '100%' : devW() + 'px') + '">' + sample(pvType, c.name) + '</div></div></div>' +
          '<div class="dse-insert"><span class="muted small">Insert</span>' + SNIPPETS.map(([l], i) => '<button type="button" class="dse-chip" data-snip="' + i + '">' + esc(l) + '</button>').join('') +
            '<select class="input input-sm" data-insert-var aria-label="Insert a variable"><option value="">Variable…</option>' + allVars.map((n) => '<option>' + esc(n) + '</option>').join('') + '</select></div>' +
          '<label class="field"><span>Styles</span><textarea class="input code" rows="7" data-k="css" spellcheck="false" placeholder="padding: 24px;\nborder-radius: var(--radius);">' + esc(fmt(c.css)) + '</textarea></label>' +
          '<label class="field"><span>On hover <small class="muted">(optional)</small></span><textarea class="input code" rows="3" data-k="hover" spellcheck="false" placeholder="transform: translateY(-2px);">' + esc(fmt(c.hover || '')) + '</textarea></label>' +
          '<label class="field"><span>Tablet <small class="muted">(optional, screens up to ' + esc(ds.layout.bp_tablet) + 'px)</small></span><textarea class="input code" rows="3" data-k="tablet" spellcheck="false" placeholder="grid-template-columns: 1fr 1fr;">' + esc(fmt(c.tablet || '')) + '</textarea></label>' +
          '<label class="field"><span>Mobile <small class="muted">(optional, screens up to ' + esc(ds.layout.bp_mobile) + 'px)</small></span><textarea class="input code" rows="3" data-k="mobile" spellcheck="false" placeholder="grid-template-columns: 1fr;">' + esc(fmt(c.mobile || '')) + '</textarea></label>' +
          '<p class="muted small">Write CSS declarations, one per line. No selectors or braces needed. Use variables (<code>var(--color-primary)</code>, <code>var(--radius)</code>, <code>var(--space-m)</code>) rather than fixed colours and sizes, so a change in Colours or Layout reaches every class.</p>' +
        '</section>' : '<section class="dse-cls-edit"><div class="dse-empty">' + IC.cls + '<strong>No classes yet</strong><span class="muted small">Create one with New class.</span></div></section>') +
      '</div>';
  }
  const fmt = (css) => String(css || '').replace(/;\s*(?!\n)/g, ';\n').replace(/\n{2,}/g, '\n').trim();

  // ---- layout ----
  const slider = (k, label, min, max, step, hint) => '<div class="dse-slider"><div class="dse-slider-head"><strong>' + label + '</strong><span class="muted small">' + hint + '</span></div>' +
    '<div class="dse-slider-row"><input type="range" data-l="' + k + '" min="' + min + '" max="' + max + '" step="' + step + '" value="' + ds.layout[k] + '">' +
    '<span class="input-suffix-wrap"><input class="input input-sm input-num" type="number" data-l="' + k + '" min="' + min + '" max="' + max + '" value="' + ds.layout[k] + '"><span class="muted small">px</span></span></div></div>';
  function layout() {
    const L = ds.layout;
    return '<p class="dse-intro">Page width, spacing and corner shapes. <code>.container</code> keeps the content exactly <strong>' + esc(L.container) + 'px</strong> wide and adds the side padding outside it (' + esc(L.gutter) + 'px each side, ' + esc(L.gutter_mobile) + 'px on phones), so the widest it gets is ' + (+L.container + 2 * +L.gutter) + 'px.</p>' +
      '<div class="dse-cdiag" aria-hidden="true"><span class="dse-cdiag-g">' + esc(L.gutter) + '</span><span class="dse-cdiag-c">Content ' + esc(L.container) + 'px</span><span class="dse-cdiag-g">' + esc(L.gutter) + '</span></div>' +
      '<div class="dse-layout">' +
      slider('container', 'Content width', 600, 2400, 10, 'var(--container)') +
      slider('gutter', 'Side padding', 0, 120, 1, 'var(--gutter)') +
      slider('section_space', 'Space between sections', 0, 300, 4, 'var(--section-space)') +
      slider('radius', 'Corner radius', 0, 60, 1, 'var(--radius)') +
      slider('button_radius', 'Button radius', 0, 60, 1, 'var(--radius-button)') +
      '</div>' +
      '<h3 class="section-title">Screen sizes</h3>' +
      '<p class="dse-intro">Widths where the tablet and mobile styles start (global classes can have their own tablet and mobile styles). On phones the side padding and section space switch to the values below.</p>' +
      '<div class="dse-layout">' +
      slider('bp_tablet', 'Tablet breakpoint', 320, 2400, 1, 'screens up to this width') +
      slider('bp_mobile', 'Mobile breakpoint', 320, 2400, 1, 'screens up to this width') +
      slider('gutter_mobile', 'Side padding on phones', 0, 120, 1, 'var(--gutter-mobile)') +
      slider('section_space_mobile', 'Section space on phones', 0, 300, 4, 'var(--section-space-mobile)') +
      '</div>' +
      '<p class="dse-warn" data-bp-warn' + (+ds.layout.bp_mobile >= +ds.layout.bp_tablet ? '' : ' hidden') + '>The mobile breakpoint must be smaller than the tablet one; it is set just below it when you save.</p>' +
      '<div class="dse-shapes"><div class="dse-shape" style="border-radius:var(--radius)">Card</div><a class="dse-shape-btn" style="border-radius:var(--radius-button)">Button</a></div>' +
      '<h3 class="section-title">Dashboard</h3>' +
      '<label class="switch-row"><input type="checkbox" class="switch" data-flag="admin_match"' + (ds.admin_match ? ' checked' : '') + '><span>Use these colours and fonts in the Slate dashboard too</span></label>';
  }

  // ---- check ----
  function check() {
    const a = cfg.audit || { issues: [], summary: {} };
    const live = [];
    ['primary', 'text', 'background'].forEach((r) => { if (!byRole(r)) live.push(['warning', 'No colour has the role ' + r + '.']); });
    const t = byRole('text'), b = byRole('background');
    const r = t && b ? contrast(t.value, b.value) : null;
    if (r !== null && r < 4.5) live.push(['error', 'Body text on the background: contrast ' + r + ':1 (needs 4.5:1).']);
    const hs = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'];
    hs.slice(1).forEach((h, i) => { if (+ds.type[h].size >= +ds.type[hs[i]].size) live.push(['warning', h + ' is not smaller than ' + hs[i] + '.']); });
    const seen = {};
    ds.classes.forEach((c) => { const d = decls(c.css); if (d && seen[d]) live.push(['warning', '.' + c.name + ' has the same styles as .' + seen[d] + '.']); seen[d] = seen[d] || c.name; });
    const ct = ds.classes.find((c) => c.name === 'container');
    if (!ct) live.push(['error', 'There is no .container class.']); else if (!/var\(--container\)/.test(ct.css)) live.push(['warning', '.container does not use var(--container).']);
    const row = (sev, msg, fix, details) => '<li class="is-' + sev + '"><span class="dse-sev">' + esc(sev) + '</span><div><strong>' + esc(msg) + '</strong>' + (fix ? '<p class="muted small">' + esc(fix) + '</p>' : '') +
      (details && details.length ? '<ul class="dse-details">' + details.map((d) => '<li>' + esc(d) + '</li>').join('') + '</ul>' : '') + '</div></li>';
    return '<p class="dse-intro">Checks for things that make a site inconsistent: colours without roles or with low contrast, a broken type scale, duplicate classes, hard-coded colours and fonts. AI agents get the same list with the <code>audit_design_system</code> tool (it also checks designed pages and templates).</p>' +
      '<h3 class="section-title">While you edit</h3>' +
      (live.length ? '<ul class="dse-issues" data-live-issues>' + live.map(([s, m]) => row(s, m)).join('') + '</ul>' : '<p class="dse-ok" data-live-issues>No problems in the current edits.</p>') +
      '<h3 class="section-title">Saved design system <small class="muted">(' + (a.summary.error || 0) + ' errors, ' + (a.summary.warning || 0) + ' warnings, ' + (a.summary.suggestion || 0) + ' suggestions; save to check again)</small></h3>' +
      (a.issues.length ? '<ul class="dse-issues" data-audit>' + a.issues.map((i) => row(i.severity, i.message, i.fix, i.details)).join('') + '</ul>' : '<p class="dse-ok" data-audit>Nothing to fix.</p>');
  }

  // ---- events ----
  const insertAt = (ta, text) => {
    if (!ta) return;
    const s = ta.selectionStart ?? ta.value.length;
    const before = ta.value.slice(0, s);
    const glue = before && !/\n$/.test(before) && /;\s*$/.test(text) && /\n/.test(text + '\n') && !/^var\(/.test(text) ? '\n' : '';
    ta.value = before + glue + text + ta.value.slice(ta.selectionEnd ?? s);
    ta.focus();
    ta.selectionStart = ta.selectionEnd = (before + glue + text).length;
    ta.dispatchEvent(new Event('input', { bubbles: true }));
  };
  root.addEventListener('focusin', (e) => { if (e.target.matches('textarea[data-k]')) lastArea = e.target; });
  root.addEventListener('input', (e) => {
    const el = e.target;
    const card = el.closest('[data-i]');
    if (el.dataset.c && card) {
      const c = ds.colors[+card.dataset.i];
      if (el.dataset.c === 'picker') { c.value = el.value; $('[data-c="value"]', card).value = el.value; }
      if (el.dataset.c === 'value') { c.value = el.value.trim(); if (isHex(c.value)) $('[data-c="picker"]', card).value = c.value; }
      if (el.dataset.c === 'role') { c.role = el.value; rerender(); return; }
      if (el.dataset.c === 'name') {
        c.name = el.value;
        if (c._new) { c.id = slug(el.value) || c.id; const chip = $('.dse-chip', card); chip.dataset.copy = 'var(--color-' + c.id + ')'; chip.lastChild.textContent = '--color-' + c.id; }
      }
      $('.dse-swatch', card).style.background = c.value;
      // Contrast badges and the live preview follow the new value.
      $$('.dse-color', root).forEach((cd) => { const b = $('[data-contrast]', cd); const x = ds.colors[+cd.dataset.i]; if (x) { const nb = contrastBadge(x); if (b) b.outerHTML = nb || '<span hidden data-contrast></span>'; else if (nb) $('.dse-color-body', cd).insertAdjacentHTML('beforeend', nb); } });
      const demo = $('[data-demo]', root); if (demo) demo.outerHTML = paletteDemo();
      sync();
      return;
    }
    if (el.matches('[data-gen]')) {
      e.stopPropagation(); // trying out a scale is not a change until it is applied
      if (el.dataset.gen === 'base') genBase = el.value; else genRatio = el.value;
      const o = $('[data-gen-out]', root); if (o) o.innerHTML = genPreview();
      return;
    }
    if (el.dataset.v && card) {
      const x = ds.vars[+card.dataset.i];
      if (el.dataset.v === 'name') { x.name = slug(el.value.replace(/^-+/, '')); }
      else { x.value = el.value; card.firstElementChild.outerHTML = varPreview(x.value); }
      $('[data-copy]', card).dataset.copy = 'var(--' + x.name + ')';
      sync();
      return;
    }
    if (el.matches('[data-t]')) {
      const t = ds.type[el.dataset.t];
      t[el.dataset.f] = el.dataset.f === 'font' ? el.value : +el.value;
      if (el.dataset.f === 'tracking') el.closest('.dse-type').querySelector('.dse-type-sample div').style.letterSpacing = el.value + 'em';
      if (el.dataset.f === 'size') { const s = $('[data-sizes]', el.closest('.dse-type')); if (s) s.innerHTML = sizesLine(t.size); }
      sync();
      return;
    }
    if (el.matches('[data-l]')) {
      ds.layout[el.dataset.l] = +el.value;
      $$('[data-l="' + el.dataset.l + '"]', root).forEach((o) => { if (o !== el) o.value = el.value; });
      const warn = $('[data-bp-warn]', root);
      if (warn) warn.hidden = +ds.layout.bp_mobile < +ds.layout.bp_tablet;
      sync();
      return;
    }
    if (el.matches('[data-cls-q]')) {
      e.stopPropagation(); // searching is not a change
      classQuery = el.value;
      const pos = el.selectionStart;
      rerender(false);
      const q = $('[data-cls-q]', root); q.focus(); q.selectionStart = q.selectionEnd = pos;
      return;
    }
    if (el.matches('[data-k]') && ds.classes[curClass]) {
      const c = ds.classes[curClass];
      if (el.dataset.k === 'name') {
        const v = clsName(el.value);
        if (v !== el.value) { const p = el.selectionStart - (el.value.length - v.length); el.value = v; el.selectionStart = el.selectionEnd = Math.max(0, p); }
        c.name = v;
        const btn = $('[data-cls="' + curClass + '"] code', root);
        if (btn) btn.textContent = '.' + (v || 'unnamed');
        const st = $('[data-stage]', root); st.innerHTML = sample(pvType, v);
        $('.dse-cls-head [data-copy]', root).dataset.copy = 'class="' + v + '"';
      } else if (el.dataset.k === 'group') {
        c.group = el.value;
      } else {
        c[el.dataset.k] = el.value.replace(/[{}<>]/g, '');
      }
      sync();
    }
  });
  root.addEventListener('change', (e) => {
    const el = e.target;
    if (el.matches('[data-font]')) { ds.fonts[el.dataset.font] = el.value; loadFont(el.value); el.parentElement.querySelector('.dse-font-sample').style.fontFamily = fontFamily(el.dataset.font); sync(); return; }
    if (el.matches('[data-flag]')) { const [a, b] = el.dataset.flag.split('.'); if (b) ds[a][b] = el.checked; else ds[a] = el.checked; if (a === 'responsive') rerender(); else sync(); return; }
    if (el.matches('select[data-k="group"]')) { rerender(); return; }
    if (el.matches('[data-insert-var]') && el.value) { insertAt(lastArea || $('textarea[data-k="css"]', root), 'var(' + el.value + ')'); el.value = ''; return; }
    if (el.matches('[data-t][data-f="font"],[data-t][data-f="weight"]')) sync();
  });
  root.addEventListener('keydown', (e) => { if (e.key === 'Enter' && e.target.matches('input')) e.preventDefault(); });
  root.addEventListener('click', (e) => {
    const t = e.target.closest('button');
    if (!t) return;
    if (t.dataset.copy) { copy(t.dataset.copy); return; }
    if (t.dataset.tab) { tab = t.dataset.tab; history.replaceState(null, '', '#ds-' + tab); render(); return; }
    if (t.dataset.device) { device = t.dataset.device; rerender(false); return; }
    if (t.dataset.clsGroup !== undefined) { clsGroup = t.dataset.clsGroup; rerender(false); return; }
    if (t.matches('[data-gen-apply]')) {
      const s = genScale();
      ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'body', 'small'].forEach((k) => { ds.type[k].size = s[k]; });
      rerender(); toast('Type scale applied: h1 ' + s.h1 + 'px … h6 ' + s.h6 + 'px');
      return;
    }
    if (t.dataset.starter) {
      const n = t.dataset.starter, st = STARTERS[n];
      if (!st || ds.classes.some((c) => c.name === n)) return;
      ds.classes.push({ name: n, css: fmt(st.css), hover: st.hover || '', tablet: st.tablet || '', mobile: st.mobile || '', group: st.group || '' });
      curClass = ds.classes.length - 1; classQuery = ''; clsGroup = ''; pvAuto = true; rerender();
      return;
    }
    if (t.matches('[data-reset-container]')) { ds.classes[curClass].css = fmt(cfg.containerCss); rerender(); return; }
    if (t.matches('[data-reset-builtin]')) { const c = ds.classes[curClass]; c.css = fmt(BUILTIN[c.name] || c.css); rerender(); return; }
    if (t.matches('[data-add-color]')) {
      let n = ds.colors.length + 1;
      while (ds.colors.some((c) => c.id === 'color-' + n)) n++;
      ds.colors.push({ id: 'color-' + n, name: '', value: '#888888', _new: true });
      rerender();
      const inp = $$('[data-c="name"]', root).pop(); inp.placeholder = 'Name, e.g. Highlight'; inp.focus();
      return;
    }
    const card = t.closest('[data-i]');
    if (t.dataset.c === 'del' && card) {
      const c = ds.colors[+card.dataset.i];
      if (!confirm('Remove the colour “' + (c.name || c.id) + '”? Places that use var(--color-' + c.id + ') lose it.')) return;
      ds.colors.splice(+card.dataset.i, 1); rerender(); return;
    }
    if (t.dataset.preset !== undefined && Array.isArray(PRESETS[+t.dataset.preset][1])) {
      // A set (spacing scale, shadows): adds the ones that do not exist yet.
      PRESETS[+t.dataset.preset][1].forEach(([n, v]) => { if (!ds.vars.some((x) => x.name === n)) ds.vars.push({ name: n, value: v }); });
      rerender();
      return;
    }
    if (t.dataset.preset !== undefined) {
      const [, name, value] = PRESETS[+t.dataset.preset];
      let n = name, k = 2;
      while (n && ds.vars.some((x) => x.name === n)) n = name + '-' + k++;
      ds.vars.push({ name: n, value });
      rerender();
      const inp = $$('[data-v="' + (name ? 'value' : 'name') + '"]', root).pop(); if (inp) inp.focus();
      return;
    }
    if (t.dataset.v === 'del' && card) { ds.vars.splice(+card.dataset.i, 1); rerender(); return; }
    if (t.dataset.cls !== undefined) { curClass = +t.dataset.cls; pvAuto = true; rerender(false); return; }
    if (t.matches('[data-new-cls]')) {
      let n = 'my-class', k = 2;
      while (ds.classes.some((c) => c.name === n)) n = 'my-class-' + k++;
      ds.classes.push({ name: n, css: '', hover: '', tablet: '', mobile: '' }); curClass = ds.classes.length - 1; classQuery = ''; clsGroup = ''; rerender();
      const inp = $('[data-k="name"]', root); inp.focus(); inp.select();
      return;
    }
    if (t.matches('[data-dup-cls]')) {
      const c = ds.classes[curClass];
      let n = c.name + '-copy', k = 2;
      while (ds.classes.some((x) => x.name === n)) n = c.name + '-copy-' + k++;
      ds.classes.splice(curClass + 1, 0, { name: n, css: c.css, hover: c.hover || '', tablet: c.tablet || '', mobile: c.mobile || '' }); curClass++; rerender(); return;
    }
    if (t.matches('[data-del-cls]')) {
      const c = ds.classes[curClass];
      if (!confirm('Delete the class .' + c.name + '? Elements that use it lose these styles.')) return;
      ds.classes.splice(curClass, 1); curClass = Math.max(0, curClass - 1); rerender(); return;
    }
    if (t.dataset.pv) { pvType = t.dataset.pv; pvAuto = false; rerender(false); return; }
    if (t.dataset.snip !== undefined) { insertAt(lastArea || $('textarea[data-k="css"]', root), SNIPPETS[+t.dataset.snip][1]); }
  });

  // Saved through the settings form: strip editor-only flags first.
  if (form) form.addEventListener('submit', () => { ds.colors.forEach((c) => { delete c._new; if (!c.id) c.id = slug(c.name); }); out.value = JSON.stringify(ds); });
  render();
  ready = true;
})();
