// ===== SHARED HELPERS =====
const S = { user: null, csrf: '', offset: 0 };   // offset = server time minus phone time
const pages = {};                                 // every page registers here
let timers = [];

const $ = (q, el = document) => el.querySelector(q);
const $$ = (q, el = document) => [...el.querySelectorAll(q)];

// html`` escapes every value, so typed text can never run as code
class Safe { constructor(s) { this.s = s; } toString() { return this.s; } }
const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const part = v => v instanceof Safe ? v.s : Array.isArray(v) ? v.map(part).join('') : (v === false || v == null) ? '' : esc(v);
const html = (s, ...v) => new Safe(s.reduce((a, x, i) => a + x + (i < v.length ? part(v[i]) : ''), ''));
const put = (el, content) => { if (el) el.innerHTML = part(content); };

const isAdmin = () => S.user?.role === 'admin';

// ----- Talk to the server -----
async function api(action, params = {}, body = null) {
  const url = 'api.php?' + new URLSearchParams({ action, ...params });
  let res, data;
  try {
    res = await fetch(url, body ? { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': S.csrf }, body: JSON.stringify(body) } : {});
    data = await res.json();
  } catch { throw new Error('Cannot reach the server. Check your internet connection.'); }
  if (!res.ok) {
    if (res.status === 401 && S.user) { S.user = null; start(); }
    throw new Error(data.error || 'Something went wrong');
  }
  return data;
}

function toast(msg, bad = false) {
  const t = $('#toast'); t.textContent = msg; t.className = 'show' + (bad ? ' bad' : '');
  clearTimeout(t.h); t.h = setTimeout(() => t.className = '', 4000);
}
// Run an action and show any error message
async function attempt(fn) { try { return await fn(); } catch (e) { toast(e.message, true); } }

// ----- Date and time (always Malaysia, GMT+8) -----
const MY = 'Asia/Kuala_Lumpur';
const serverNow = () => new Date(Date.now() + S.offset);
const today = () => new Intl.DateTimeFormat('en-CA', { timeZone: MY }).format(serverNow());
const asDate = d => new Date(d + 'T00:00:00Z');
const iso = d => d.toISOString().slice(0, 10);
const addDays = (d, n) => { const x = asDate(d); x.setUTCDate(x.getUTCDate() + n); return iso(x); };
const addMonths = (d, n) => { const x = asDate(d.slice(0, 7) + '-01'); x.setUTCMonth(x.getUTCMonth() + n); return iso(x); };
const weekStart = d => addDays(d, -asDate(d).getUTCDay());
const monthRange = d => [d.slice(0, 7) + '-01', addDays(addMonths(d, 1), -1)];
const fmt = (d, o = { day: 'numeric', month: 'short', year: 'numeric' }) => new Intl.DateTimeFormat('en-GB', { timeZone: 'UTC', ...o }).format(asDate(d));
const clockOf = s => s ? s.slice(11, 16) : '';
const hm = sec => { const m = Math.floor(sec / 60); return `${Math.floor(m / 60)}h ${String(m % 60).padStart(2, '0')}m`; };
const span = (a, b) => a === b ? fmt(a) : `${fmt(a, { day: 'numeric', month: 'short' })} to ${fmt(b)}`;
const initials = n => n.split(/\s+/).slice(0, 2).map(w => w[0] || '').join('').toUpperCase();
const money = n => 'RM ' + Number(n).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

// ----- Reusable pieces -----
const avatar = name => html`<span class="avatar" aria-hidden="true">${initials(name)}</span>`;
const badge = (text, kind = text) => html`<span class="badge ${kind}">${text}</span>`;
const empty = text => html`<p class="empty">${text}</p>`;
const tabs = (name, list, active) => html`<div class="tabs" role="tablist" data-tabs="${name}">${list.map(([k, label]) =>
  html`<button type="button" role="tab" aria-selected="${k === active}" class="${k === active ? 'on' : ''}" data-tab="${k}">${label}</button>`)}</div>`;
// Export buttons appear for admin only (the server checks again)
const csvBtn = (type, params = {}) => !isAdmin() ? '' :
  html`<a class="btn ghost small" href="api.php?${new URLSearchParams({ action: 'export', type, ...params }).toString()}" download>Export CSV</a>`;
const table = (heads, bodyRows, emptyText = 'Nothing here yet.') => !bodyRows.length ? empty(emptyText) :
  html`<div class="scroll"><table><thead><tr>${heads.map(h => html`<th>${h}</th>`)}</tr></thead><tbody>${bodyRows}</tbody></table></div>`;
const mapFrame = (q, title) => html`<iframe class="map" loading="lazy" title="Map of ${title}" referrerpolicy="no-referrer-when-downgrade" src="https://www.google.com/maps?q=${encodeURIComponent(q)}&z=16&output=embed"></iframe>`;

function bindTabs(root, name, fn) { $$(`[data-tabs="${name}"] [data-tab]`, root).forEach(b => b.onclick = () => fn(b.dataset.tab)); }
function on(root, selector, fn) { $$(selector, root).forEach(el => el.onclick = e => fn(el, e)); }

// ----- Pop-up window and forms -----
function field(f) {
  const v = f.value ?? '';
  let input;
  if (f.type === 'select') input = html`<select name="${f.name}" ${f.required ? new Safe('required') : ''}>${f.options.map(([k, l]) => html`<option value="${k}" ${String(k) === String(v) ? new Safe('selected') : ''}>${l}</option>`)}</select>`;
  else if (f.type === 'textarea') input = html`<textarea name="${f.name}" rows="3" maxlength="${f.max || 500}" ${f.required ? new Safe('required') : ''}>${v}</textarea>`;
  else if (f.type === 'file') input = html`<input name="${f.name}" type="file" accept="image/*">`;
  else if (f.type === 'checkbox') return html`<label class="check ${f.wide ? 'wide' : ''}"><input type="checkbox" name="${f.name}" ${v && v !== '0' ? new Safe('checked') : ''}> ${f.label}</label>`;
  else if (f.type === 'days') {
    const sel = String(v).split(',');
    return html`<fieldset class="wide"><legend>${f.label}</legend><div class="dayboxes">${['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].map((d, i) =>
      html`<label class="check"><input type="checkbox" data-day="${f.name}" value="${i}" ${sel.includes(String(i)) ? new Safe('checked') : ''}> ${d}</label>`)}</div></fieldset>`;
  } else input = html`<input name="${f.name}" type="${f.type || 'text'}" value="${v}" ${f.required ? new Safe('required') : ''} ${f.step ? new Safe(`step="${Number(f.step) || 'any'}"`) : ''} autocomplete="${f.auto || 'off'}">`;
  return html`<label class="${f.wide || f.type === 'textarea' ? 'wide' : ''}"><span>${f.label}${f.required ? ' *' : ''}</span>${input}${f.hint ? html`<small>${f.hint}</small>` : ''}</label>`;
}
function readForm(form) {
  const out = {};
  $$('input[name],select[name],textarea[name]', form).forEach(el => out[el.name] = el.type === 'checkbox' ? (el.checked ? '1' : '') : el.value);
  $$('[data-day]', form).forEach(el => { out[el.dataset.day] ??= []; if (el.checked) out[el.dataset.day].push(el.value); });
  for (const k in out) if (Array.isArray(out[k])) out[k] = out[k].join(',');
  return out;
}
function openModal(title, content) {
  const m = $('#modal');
  put(m, html`<header><h2>${title}</h2><button type="button" class="icon-btn" data-close aria-label="Close">✕</button></header>${content}`);
  on(m, '[data-close]', () => m.close());
  if (!m.open) m.showModal();
  return m;
}
function formModal(title, groups, saveLabel, onSave) {
  const m = openModal(title, html`<form>${groups.map(g => html`<h3>${g.title}</h3>${g.note ? html`<p class="notice">${g.note}</p>` : ''}<div class="grid2">${g.fields.map(field)}</div>`)}
    <p class="error" role="alert"></p><footer><button type="button" class="btn ghost" data-close>Cancel</button><button class="btn">${saveLabel}</button></footer></form>`);
  on(m, '[data-close]', () => m.close());
  $('form', m).onsubmit = async e => {
    e.preventDefault(); const btn = $('footer .btn:not(.ghost)', m); btn.disabled = true;
    try { await onSave(readForm(e.target)); m.close(); } catch (err) { $('.error', m).textContent = err.message; }
    btn.disabled = false;
  };
}
// Ask before deleting, then reload the page
async function confirmDo(question, action, body, done = 'Deleted') {
  if (!confirm(question)) return;
  await attempt(async () => { await api(action, {}, body); toast(done); route(); });
}

// If images/logo_nurkidz.jpg is not uploaded yet, show the old icon instead of a broken picture
addEventListener('error', e => {
  const t = e.target;
  if (t && t.tagName === 'IMG' && t.dataset.logo !== undefined && !t.dataset.fallback) { t.dataset.fallback = '1'; t.src = 'icons/icon-192.png'; }
}, true);

// Make a photo small (max 1600 px) before sending it, so phone photos upload quickly
function shrinkImage(file, max = 1600) {
  return new Promise((ok, no) => {
    const bad = () => no(new Error('This picture cannot be read. Please choose a JPG or PNG image.'));
    const img = new Image(), reader = new FileReader();
    reader.onerror = bad; img.onerror = bad;
    reader.onload = () => { img.src = reader.result; };
    img.onload = () => {
      const k = Math.min(1, max / Math.max(img.width, img.height)), c = document.createElement('canvas');
      c.width = Math.round(img.width * k); c.height = Math.round(img.height * k);
      const g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(img, 0, 0, c.width, c.height);
      ok(c.toDataURL('image/jpeg', .82));
    };
    reader.readAsDataURL(file);
  });
}
