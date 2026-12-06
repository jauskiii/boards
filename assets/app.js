/* Boards – client. Talks to api.php; all text from the server is escaped before it is shown. */
(() => {
'use strict';
const $ = id => document.getElementById(id);
const CSRF = document.querySelector('meta[name=csrf]').content;
const COLORS = ['#c99a2e', '#2a8c82', '#c2413b', '#3b63c4', '#7a4fb5', '#5f8a2f', '#6b7176'];
const linkFor = window.BoardLinks || (n => 'https://eso-hub.com/en/');

/* ---------- helpers ---------- */
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const unesc = s => s.replace(/&#39;/g, "'").replace(/&quot;/g, '"').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&');
const inl = s => esc(s)
  .replace(/\*\*(.+?)\*\*/g, '<b>$1</b>')
  .replace(/\[\[(.+?)\]\]/g, '<span class="tag">$1</span>')
  .replace(/\{(.+?)\}/g, (m, n) => `<a class="wk" href="${esc(linkFor(unesc(n)))}" target="_blank" rel="noopener">${n}</a>`);
const prefs = (() => { let p = {}; try { p = JSON.parse(localStorage.getItem('boards-prefs') || '{}') } catch (e) {} return p; })();
const savePrefs = () => { try { localStorage.setItem('boards-prefs', JSON.stringify(prefs)) } catch (e) {} };
prefs.view = prefs.view || (innerWidth < 760 ? 'read' : 'board');
prefs.zoom = prefs.zoom || 1;

async function call(a, data, params) {
  const qs = new URLSearchParams({ a, ...(params || {}) });
  const r = await fetch('api.php?' + qs, {
    method: data === undefined ? 'GET' : 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF': CSRF },
    body: data === undefined ? undefined : JSON.stringify(data),
    credentials: 'same-origin'
  });
  if (r.status === 401) { location.href = 'login.php'; throw new Error('Signed out'); }
  let j; try { j = await r.json() } catch (e) { j = { error: 'Unexpected server response' } }
  if (!r.ok || j.error) throw new Error(j.error || 'Error ' + r.status);
  return j;
}
const api = (a, data) => call(a, data || {});
const get = (a, params) => call(a, undefined, params);
let toastT;
function toast(msg, err) {
  const t = $('toast'); t.textContent = msg; t.className = 'toast on' + (err ? ' err' : '');
  clearTimeout(toastT); toastT = setTimeout(() => t.className = 'toast', 2600);
}
const guard = fn => async (...a) => { try { await fn(...a) } catch (e) { toast(e.message, true) } };

/* ---------- state ---------- */
let S = null;      // { me, users, folders, templates, version }
let B = null;      // { board, cards, role, folder }
let lastLoad = 0;
const user = id => S.users.find(u => +u.id === +id);
const folderById = id => S.folders.find(f => +f.id === +id);
const folderOfBoard = bid => S.folders.find(f => f.boards.some(b => +b.id === +bid));
const okTag = (tag, choice) => !tag || tag.split(',').map(s => s.trim()).includes(choice || '');
const visBoard = (b, f) => okTag(b.only_tag, f.choice);
const canEdit = () => B && (B.role === 'owner' || B.role === 'edit');
const av = u => u ? `<span class="av" style="background:${esc(u.color)}" title="${esc(u.display_name)}">${esc(u.display_name.slice(0, 2).toUpperCase())}</span>` : '';

async function loadState() {
  S = await get('state');
  lastLoad = Date.now();
  renderSide();
}
async function openBoard(id) {
  const f = folderOfBoard(id);
  if (!f) return openFirst();
  const r = await get('board', { id });
  B = { ...r, folder: f };
  prefs.board = +id; savePrefs();
  renderBoard();
  renderSide();
  $('side').classList.remove('open');
}
function openFirst(folder) {
  const fs = folder ? [folder] : S.folders;
  for (const f of fs) { const b = f.boards.find(x => visBoard(x, f)); if (b) return openBoard(b.id); }
  B = null; renderBoard(); renderSide();
}

/* ---------- sidebar ---------- */
function renderSide() {
  const mine = S.folders.filter(f => f.role === 'owner'), shared = S.folders.filter(f => f.role !== 'owner');
  const folderHTML = f => {
    const boards = f.boards.filter(b => visBoard(b, f));
    const owner = f.role === 'owner' ? '' : ` · ${esc(user(f.owner_id)?.display_name || '')}`;
    return `<div class="fold"><div class="fhd"><span class="fn">${esc(f.name)}<small>${esc(f.choice_label || '')}${owner}</small></span>
      <button data-fmenu="${f.id}" aria-label="Folder options" title="Folder options">⋯</button></div>
      ${boards.map(b => `<button class="bd ${B && +B.board.id === +b.id ? 'on' : ''}" data-b="${b.id}"><span>${esc(b.name)}</span></button>`).join('')}</div>`;
  };
  $('folders').innerHTML = '<h4>My folders</h4>' + (mine.map(folderHTML).join('') || '<p class="hint" style="padding:0 10px">No folders yet</p>')
    + (shared.length ? '<h4>Shared with me</h4>' + shared.map(folderHTML).join('') : '');
  $('meB').innerHTML = av(S.me);
}

/* ---------- card rendering ---------- */
function body(c) {
  const all = String(c.body || '').split('\n');
  const W = all.filter(l => /^\?\?/.test(l)), L = all.filter(l => !/^\?\?/.test(l));
  return body0(c, L) + W.map(l => { const [q, ...a] = l.slice(2).split('|'); return `<details class="why"><summary>${inl(q.trim())}</summary><p>${inl(a.join('|').trim())}</p></details>` }).join('');
}
function body0(c, L) {
  if (c.type === 'list') return L.filter(Boolean).map((l, i) => {
    const [a, ...r] = l.split('|');
    const nm = a.replace(/[{}]/g, '').replace(/^ULTI:\s*/i, '').trim();
    const ini = nm.split(/[\s']+/).filter(w => /^[A-Za-z]/.test(w)).slice(0, 2).map(w => w[0]).join('').toUpperCase();
    const sub = r.join('|').trim();
    return `<div class="row"><i>${esc(ini || i + 1)}</i><div><b>${inl(a.trim())}</b>${sub ? `<small>${inl(sub)}</small>` : ''}</div></div>`;
  }).join('');
  if (c.type === 'table') {
    const R = L.filter(Boolean).map(l => l.split('|').map(x => x.trim())); if (!R.length) return '';
    return `<div class="tw"><table><thead><tr>${R[0].map(h => `<th>${esc(h)}</th>`).join('')}</tr></thead><tbody>${R.slice(1).map(r => `<tr>${r.map(x => `<td>${inl(x)}</td>`).join('')}</tr>`).join('')}</tbody></table></div>`;
  }
  if (c.type === 'picker') {
    const f = B.folder, own = f.role === 'owner';
    return L.filter(Boolean).map(l => {
      const [k, n, base, best] = l.split('|').map(x => (x || '').trim());
      return `<button class="pick ${k === f.choice ? 'on' : ''}" data-pick="${esc(k)}" data-label="${esc(n)}" ${own ? '' : 'disabled'}><b>${esc(n)}</b><small>${esc(base)}</small>${best ? `<small>Best for: ${esc(best)}</small>` : ''}</button>`;
    }).join('') + `<p class="pnote">${own ? 'Only boards and cards for your choice are shown.' : 'Chosen by ' + esc(user(f.owner_id)?.display_name || 'the owner') + ' (folder owner).'}</p>`;
  }
  if (c.type === 'boards') {
    const f = B.folder;
    return L.filter(Boolean).filter(n => { const t = f.boards.find(x => x.name === n.trim()); return t && visBoard(t, f) })
      .map(n => `<button class="go" data-goto="${esc(n.trim())}">${esc(n.trim())}<span>→</span></button>`).join('');
  }
  if (c.type === 'link') {
    const u = L[0] || '', ok = /^https?:\/\//.test(u);
    return `<p>${ok ? `<a href="${esc(u)}" target="_blank" rel="noopener">${esc(u.replace(/^https?:\/\//, ''))}</a>` : esc(u)}</p>${L.slice(1).map(l => `<p>${inl(l)}</p>`).join('')}`;
  }
  let h = '', ul = false;
  for (const l of L) {
    if (/^- /.test(l)) { if (!ul) { h += '<ul>'; ul = true } h += `<li>${inl(l.slice(2))}</li>` }
    else { if (ul) { h += '</ul>'; ul = false } if (l.trim()) h += `<p>${inl(l)}</p>` }
  }
  return h + (ul ? '</ul>' : '');
}
const cardHTML = c => `<div class="card ${c.type === 'title' ? 'title' : ''}" data-id="${c.id}" style="--c:${esc(c.color)};left:${+c.x}px;top:${+c.y}px;width:${+c.w}px"><div class="hd"><b>${esc(c.title)}</b>${canEdit() ? `<button data-edit aria-label="Edit card">✎</button>` : ''}</div><div class="bd2">${body(c)}</div></div>`;
const visibleCards = () => B.cards.filter(c => okTag(c.only_tag, B.folder.choice));

/* ---------- board ---------- */
function setView() {
  const read = prefs.view === 'read';
  for (const el of [document.body, $('app'), $('stage')]) el.classList.toggle('read', read);
  for (const x of $('viewSeg').children) x.classList.toggle('on', x.dataset.v === prefs.view);
  $('surf').style.transform = `scale(${prefs.zoom})`; $('zl').textContent = Math.round(prefs.zoom * 100) + '%';
}
function renderBoard() {
  if (!B) {
    $('bTitle').textContent = 'No boards'; $('surf').innerHTML = '<p class="empty">Create a folder or start from a build template in the sidebar.</p>'; $('cols').innerHTML = '';
    $('tools').style.display = 'none'; $('shareB').style.display = 'none'; $('boardMenu').style.display = 'none'; $('avs').innerHTML = ''; setView(); return;
  }
  const f = B.folder, ed = canEdit();
  document.body.classList.toggle('can-edit', ed);
  $('bTitle').innerHTML = `<span class="tf">${esc(f.name)} › </span>${esc(B.board.name)}${ed ? '' : ' <span class="tf">(view only)</span>'}`;
  document.title = B.board.name + ' – Boards';
  $('avs').innerHTML = [f.owner_id, ...f.shares.map(s => s.user_id)].map(user).filter(Boolean).map(av).join('');
  $('shareB').style.display = '';
  $('shareB').textContent = f.role === 'owner' ? 'Share' : 'Shared';
  $('boardMenu').style.display = ed ? '' : 'none';
  $('tools').style.display = ed ? '' : 'none';
  const vc = visibleCards();
  $('surf').innerHTML = vc.map(cardHTML).join('') || (ed ? '<p class="empty">Empty board – add a card with the tools on the left.</p>' : '<p class="empty">This board is empty.</p>');
  $('cols').innerHTML = vc.slice().sort((a, c) => a.x - c.x || a.y - c.y).map(cardHTML).join('');
  if (+B.board.needs_layout) { arrange(); return; }
  setView();
}
async function arrange() {
  for (const el of [document.body, $('app'), $('stage')]) el.classList.remove('read');
  const CW = 340, N = 5, X0 = 110; let col = 0, y = 40, rowH = 0;
  const vc = visibleCards();
  vc.forEach(c => {
    const sp = +c.w > 320 ? 2 : 1;
    if (col + sp > N) { col = 0; y += rowH + 24; rowH = 0 }
    c.x = X0 + col * CW; c.y = y; c.w = sp === 2 ? CW * 2 - 40 : 300;
    const el = $('surf').querySelector(`[data-id="${c.id}"]`);
    rowH = Math.max(rowH, (el && el.offsetHeight) || (80 + String(c.body).split('\n').length * 30)); col += sp;
  });
  B.board.needs_layout = 0;
  renderBoard();
  try { await api('board.layout', { id: B.board.id, cards: vc.map(c => ({ id: c.id, x: c.x, y: c.y, w: c.w })) }) } catch (e) { toast(e.message, true) }
}

/* drag cards & pan board */
let drag = null, pan = null;
$('surf').addEventListener('pointerdown', e => {
  const hd = e.target.closest('.hd');
  if (!hd || e.target.closest('button') || !canEdit()) return;
  const el = hd.parentElement, c = B.cards.find(x => +x.id === +el.dataset.id);
  drag = { el, c, sx: e.clientX, sy: e.clientY, ox: +c.x, oy: +c.y, moved: false };
  el.classList.add('drag'); hd.setPointerCapture(e.pointerId); e.stopPropagation();
});
$('surf').addEventListener('pointermove', e => {
  if (!drag) return; const z = prefs.zoom;
  drag.c.x = Math.max(0, Math.round(drag.ox + (e.clientX - drag.sx) / z)); drag.c.y = Math.max(0, Math.round(drag.oy + (e.clientY - drag.sy) / z));
  drag.moved = true; drag.el.style.left = drag.c.x + 'px'; drag.el.style.top = drag.c.y + 'px';
});
const endDrag = () => {
  if (!drag) return; const d = drag; drag = null; d.el.classList.remove('drag');
  if (d.moved) api('card.move', { id: d.c.id, x: d.c.x, y: d.c.y }).catch(e => toast(e.message, true));
};
$('surf').addEventListener('pointerup', endDrag); $('surf').addEventListener('pointercancel', endDrag);
$('vp').addEventListener('pointerdown', e => { if (e.target.closest('.card') || e.pointerType === 'touch') return; pan = { x: e.clientX, y: e.clientY, l: $('vp').scrollLeft, t: $('vp').scrollTop }; $('vp').classList.add('pan') });
addEventListener('pointermove', e => { if (!pan) return; $('vp').scrollLeft = pan.l - (e.clientX - pan.x); $('vp').scrollTop = pan.t - (e.clientY - pan.y) });
addEventListener('pointerup', () => { pan = null; $('vp').classList.remove('pan') });
const setZoom = z => { prefs.zoom = Math.min(1.6, Math.max(.4, Math.round(z * 10) / 10)); savePrefs(); setView() };
$('zi').onclick = () => setZoom(prefs.zoom + .1); $('zo').onclick = () => setZoom(prefs.zoom - .1);
$('viewSeg').onclick = e => { const v = e.target.dataset.v; if (v) { prefs.view = v; savePrefs(); setView() } };
$('menuT').onclick = () => $('side').classList.toggle('open');
$('arrange').onclick = () => arrange();

/* ---------- dialogs ---------- */
const dlg = (html, bind) => { $('box').innerHTML = html; $('dlg').classList.add('on'); bind && bind($('box')); const f = $('box').querySelector('input,textarea'); f && setTimeout(() => f.focus(), 30) };
const close = () => $('dlg').classList.remove('on');
$('dlg').addEventListener('click', e => { if (e.target === $('dlg') || e.target.closest('[data-close]')) close() });
addEventListener('keydown', e => { if (e.key === 'Escape') close() });
const confirmDlg = (title, text, ok = 'Delete') => new Promise(res => dlg(
  `<h2>${esc(title)}</h2><p class="sub">${esc(text)}</p><div class="acts"><button class="btn" data-close>Cancel</button><button class="btn pri" id="cOk">${esc(ok)}</button></div>`,
  b => b.querySelector('#cOk').onclick = () => { close(); res(true) }));
const askName = (title, value, okLabel = 'Save', label = 'Name', type = 'text') => new Promise(res => dlg(
  `<form id="nf"><h2>${esc(title)}</h2><label for="nIn">${esc(label)}</label><input id="nIn" type="${type}" maxlength="150" autocomplete="off" value="${esc(value || '')}"><div class="acts"><button type="button" class="btn" data-close>Cancel</button><button class="btn pri">${esc(okLabel)}</button></div></form>`,
  b => b.querySelector('#nf').onsubmit = e => { e.preventDefault(); const v = b.querySelector('#nIn').value.trim(); if (v) { close(); res(v) } }));

/* card editor */
const HELP = {
  note: 'Lines starting with "- " become bullets. **bold**, [[tag]], {Name} links to ESO-Hub, "?? Question | answer" adds a Why? note.',
  list: 'One item per line: Name | description. {Name} links to ESO-Hub. "?? Question | answer" adds a Why? note.',
  table: 'First line is the header. Separate columns with |. {Name} links to ESO-Hub.',
  link: 'First line is the URL, the rest is a description.',
  title: 'Free text.', boards: 'One board name per line – they become links.',
  picker: 'One option per line: key | Name | info | best for. Keys are used by board/card "only" tags.'
};
const TPL = { note: ['Note', '- '], list: ['List', '{Skill name} | what it does'], table: ['Table', 'Column 1 | Column 2\nA | B'], link: ['Link', 'https://'] };
function editCard(c) {
  const isNew = !c.id;
  let color = c.color;
  dlg(`<form id="ef"><h2>${isNew ? 'New card' : 'Edit card'}</h2><p class="sub">${esc(HELP[c.type] || '')}</p>
    <label for="eT">Title</label><input id="eT" maxlength="255" value="${esc(c.title)}">
    <label for="eB">Content</label><textarea id="eB">${esc(c.body)}</textarea>
    <label>Colour</label><div class="cols5" id="eC">${COLORS.map(k => `<button type="button" class="sw ${k === color ? 'on' : ''}" style="background:${k}" data-col="${k}" aria-label="Colour ${k}"></button>`).join('')}</div>
    <div class="acts">${isNew ? '' : '<button type="button" class="btn danger left" id="eDel">Delete card</button>'}<button type="button" class="btn" data-close>Cancel</button><button class="btn pri">Save</button></div></form>`, b => {
    b.querySelector('#eC').onclick = e => { const k = e.target.dataset.col; if (!k) return; color = k; b.querySelectorAll('.sw').forEach(x => x.classList.toggle('on', x.dataset.col === k)) };
    b.querySelector('#ef').onsubmit = guard(async e => {
      e.preventDefault();
      const data = { title: b.querySelector('#eT').value, body: b.querySelector('#eB').value, color };
      if (isNew) { const r = await api('card.create', { ...c, ...data, board_id: B.board.id }); B.cards.push(r.card) }
      else { const r = await api('card.update', { id: c.id, ...data }); Object.assign(c, r.card) }
      close(); renderBoard();
    });
    const del = b.querySelector('#eDel');
    if (del) del.onclick = guard(async () => { await api('card.delete', { id: c.id }); B.cards = B.cards.filter(x => x !== c); close(); renderBoard() });
  });
}
$('tools').addEventListener('click', e => {
  const t = e.target.closest('[data-add]')?.dataset.add; if (!t) return;
  const vp = $('vp');
  editCard({ type: t, title: TPL[t][0], body: TPL[t][1], color: COLORS[0], x: Math.round((vp.scrollLeft + 160) / prefs.zoom), y: Math.round((vp.scrollTop + 60) / prefs.zoom), w: t === 'table' ? 460 : 300 });
});

/* clicks inside cards */
const onCardClick = guard(async e => {
  const pk = e.target.closest('[data-pick]');
  if (pk) {
    if (e.type !== 'click' || pk.disabled) return;
    await api('folder.choice', { id: B.folder.id, choice: pk.dataset.pick, label: pk.dataset.label });
    const bid = B.board.id; await loadState();
    const f = folderById(B.folder.id), b = f.boards.find(x => +x.id === +bid);
    return b && visBoard(b, f) ? openBoard(bid) : openFirst(f);
  }
  const g = e.target.closest('[data-goto]');
  if (g) { if (e.type === 'click') { const t = B.folder.boards.find(x => x.name === g.dataset.goto); if (t) { await openBoard(t.id); $('vp').scrollTo(0, 0); $('readv').scrollTo(0, 0) } } return }
  const btn = e.target.closest('[data-edit]'), cd = e.target.closest('.card');
  if (!cd || !canEdit() || e.target.closest('a,summary')) return;
  if (!btn && e.type !== 'dblclick') return;
  editCard(B.cards.find(x => +x.id === +cd.dataset.id));
});
for (const t of ['click', 'dblclick']) { $('surf').addEventListener(t, onCardClick); $('cols').addEventListener(t, onCardClick) }

/* sidebar */
$('side').addEventListener('click', guard(async e => {
  const b = e.target.closest('[data-b]'); if (b) return openBoard(+b.dataset.b);
  const fm = e.target.closest('[data-fmenu]'); if (fm) return folderMenu(folderById(+fm.dataset.fmenu));
}));
$('newFolder').onclick = guard(async () => {
  const name = await askName('New folder', '', 'Create');
  const r = await api('folder.create', { name }); await loadState(); await openBoard(r.board_id);
});
$('fromTpl').onclick = () => dlg(`<h2>New from build template</h2><p class="sub">Copies a ready build into a new folder that you own. You can edit and share it.</p>
  ${S.templates.map(t => `<button class="tpl" data-tpl="${esc(t.slug)}"><b>${esc(t.name)}</b><small>${esc(t.description)} · ${+t.boards} boards</small></button>`).join('') || '<p>No templates installed.</p>'}
  <div class="acts"><button class="btn" data-close>Close</button></div>`, b => b.addEventListener('click', guard(async e => {
  const t = e.target.closest('[data-tpl]'); if (!t) return;
  t.disabled = true; const r = await api('template.import', { slug: t.dataset.tpl }); close(); await loadState(); await openBoard(r.board_id); toast('Build added to your folders');
})));

function folderMenu(f) {
  const own = f.role === 'owner', ed = own || f.role === 'edit';
  dlg(`<h2>${esc(f.name)}</h2><p class="sub">${own ? 'You own this folder.' : 'Shared with you by ' + esc(user(f.owner_id)?.display_name || '') + (ed ? ' – you can edit.' : ' – view only.')}</p>
    <div class="acts" style="justify-content:flex-start">
      ${ed ? '<button class="btn" id="fNew">+ New board</button>' : ''}
      ${own ? '<button class="btn" id="fRen">Rename</button><button class="btn" id="fShare">Share</button><button class="btn danger" id="fDel">Delete folder</button>' : ''}
    </div><div class="acts"><button class="btn" data-close>Close</button></div>`, b => {
    const on = (id, fn) => { const el = b.querySelector(id); if (el) el.onclick = guard(fn) };
    on('#fNew', async () => { const name = await askName('New board', '', 'Create'); const r = await api('board.create', { folder_id: f.id, name }); await loadState(); await openBoard(r.id) });
    on('#fRen', async () => { const name = await askName('Rename folder', f.name); await api('folder.rename', { id: f.id, name }); await loadState(); if (B) { B.folder = folderById(f.id) || B.folder; renderBoard() } });
    on('#fShare', async () => shareDlg(f));
    on('#fDel', async () => {
      if (!await confirmDlg('Delete folder?', `"${f.name}" and all its boards will be deleted for everyone it is shared with. This cannot be undone.`)) return;
      await api('folder.delete', { id: f.id }); await loadState(); openFirst();
    });
  });
}
function shareDlg(f) {
  const draw = () => {
    const shared = f.shares.map(s => ({ ...s, u: user(s.user_id) })).filter(s => s.u);
    const free = S.users.filter(u => +u.id !== +f.owner_id && !f.shares.some(s => +s.user_id === +u.id));
    dlg(`<form id="sf"><h2>Share "${esc(f.name)}"</h2><p class="sub">Sharing works per folder – people see every board in it. Only you can choose the build setup.</p>
      <ul class="ul"><li>${av(user(f.owner_id))}<span>${esc(user(f.owner_id)?.display_name)}</span><small>Owner</small></li>
      ${shared.map(s => `<li>${av(s.u)}<span>${esc(s.u.display_name)}</span><select data-u="${s.user_id}"><option value="view" ${s.role === 'view' ? 'selected' : ''}>Can view</option><option value="edit" ${s.role === 'edit' ? 'selected' : ''}>Can edit</option><option value="remove">Remove</option></select></li>`).join('')}</ul>
      ${free.length ? `<label for="sU">Add person</label><div class="inl"><select id="sU">${free.map(u => `<option value="${u.id}">${esc(u.display_name)} (${esc(u.username)})</option>`).join('')}</select><select id="sR"><option value="view">Can view</option><option value="edit">Can edit</option></select><button class="btn pri" style="flex:0 0 auto">Share</button></div>`
        : '<p class="hint">Everyone already has access. The admin can add more users from the account menu.</p>'}
      <div class="acts"><button type="button" class="btn" data-close>Done</button></div></form>`, b => {
      b.querySelector('#sf').onsubmit = guard(async e => { e.preventDefault(); await api('folder.share', { id: f.id, user_id: +b.querySelector('#sU').value, role: b.querySelector('#sR').value }); await refresh() });
      b.querySelectorAll('select[data-u]').forEach(sel => sel.onchange = guard(async () => { await api('folder.share', { id: f.id, user_id: +sel.dataset.u, role: sel.value }); await refresh() }));
    });
  };
  const refresh = async () => { await loadState(); f = folderById(f.id); if (B && +B.folder.id === +f.id) { B.folder = f; renderBoard() } draw() };
  draw();
}
$('shareB').onclick = () => B && (B.folder.role === 'owner' ? shareDlg(B.folder) : folderMenu(B.folder));
$('boardMenu').onclick = () => {
  if (!B) return;
  dlg(`<h2>${esc(B.board.name)}</h2><div class="acts" style="justify-content:flex-start"><button class="btn" id="bRen">Rename board</button><button class="btn" id="bNew">+ New board in this folder</button><button class="btn danger" id="bDel">Delete board</button></div><div class="acts"><button class="btn" data-close>Close</button></div>`, b => {
    b.querySelector('#bRen').onclick = guard(async () => { const name = await askName('Rename board', B.board.name); await api('board.rename', { id: B.board.id, name }); await loadState(); await openBoard(B.board.id) });
    b.querySelector('#bNew').onclick = guard(async () => { const name = await askName('New board', '', 'Create'); const r = await api('board.create', { folder_id: B.folder.id, name }); await loadState(); await openBoard(r.id) });
    b.querySelector('#bDel').onclick = guard(async () => {
      if (!await confirmDlg('Delete board?', `"${B.board.name}" and its cards will be deleted. This cannot be undone.`)) return;
      const fid = B.folder.id; await api('board.delete', { id: B.board.id }); await loadState(); openFirst(folderById(fid));
    });
  });
};

/* account + admin */
$('meB').onclick = () => {
  const me = S.me, admin = +me.is_admin;
  let color = me.color;
  dlg(`<h2>Account</h2><p class="sub">Signed in as <b>${esc(me.username)}</b> · Boards v${esc(S.version)}</p>
    <form id="pf"><div class="inl"><div><label for="dn">Display name</label><input id="dn" maxlength="100" value="${esc(me.display_name)}"></div><button class="btn" style="flex:0 0 auto">Save</button></div>
    <div class="cols5" id="mc" style="margin-top:8px">${COLORS.map(k => `<button type="button" class="sw ${k === color ? 'on' : ''}" style="background:${k}" data-col="${k}" aria-label="Colour ${k}"></button>`).join('')}</div></form>
    <h2>Change password</h2><form id="pw"><div class="inl"><div><label for="o">Current</label><input id="o" type="password" autocomplete="current-password"></div><div><label for="n">New (8+ chars)</label><input id="n" type="password" autocomplete="new-password"></div><button class="btn" style="flex:0 0 auto">Change</button></div></form>
    ${admin ? `<h2>Users</h2><ul class="ul">${S.users.map(u => `<li>${av(u)}<span>${esc(u.display_name)} <small class="hint">${esc(u.username)}${+u.is_admin ? ' · admin' : ''}</small></span>${+u.id === +me.id ? '' : `<button class="btn" data-reset="${u.id}">Reset password</button><button class="btn danger" data-del="${u.id}">Delete</button>`}</li>`).join('')}</ul>
      <form id="nu"><h2>Add user</h2><div class="inl"><div><label for="nu1">Username</label><input id="nu1" maxlength="64" autocomplete="off"></div><div><label for="nu2">Display name</label><input id="nu2" maxlength="100"></div></div>
      <div class="inl"><div><label for="nu3">Password (8+ chars)</label><input id="nu3" type="text" autocomplete="off"></div><label class="chk" style="flex:0 0 auto"><input type="checkbox" id="nu4"> Admin</label><button class="btn pri" style="flex:0 0 auto">Add</button></div></form>` : ''}
    <div class="acts"><button class="btn left" id="lo">Sign out</button><button class="btn" data-close>Close</button></div>`, b => {
    b.querySelector('#mc').onclick = e => { const k = e.target.dataset.col; if (!k) return; color = k; b.querySelectorAll('#mc .sw').forEach(x => x.classList.toggle('on', x.dataset.col === k)) };
    b.querySelector('#pf').onsubmit = guard(async e => { e.preventDefault(); await api('me.update', { display_name: b.querySelector('#dn').value, color }); await loadState(); B && renderBoard(); toast('Saved') });
    b.querySelector('#pw').onsubmit = guard(async e => { e.preventDefault(); await api('me.password', { old: b.querySelector('#o').value, new: b.querySelector('#n').value }); b.querySelector('#o').value = b.querySelector('#n').value = ''; toast('Password changed') });
    b.querySelector('#lo').onclick = () => $('logoutF').submit();
    if (!admin) return;
    b.querySelector('#nu').onsubmit = guard(async e => {
      e.preventDefault();
      await api('user.create', { username: b.querySelector('#nu1').value.trim(), display_name: b.querySelector('#nu2').value.trim(), password: b.querySelector('#nu3').value, is_admin: b.querySelector('#nu4').checked });
      await loadState(); toast('User added'); $('meB').onclick();
    });
    b.querySelectorAll('[data-reset]').forEach(x => x.onclick = guard(async () => {
      const u = user(x.dataset.reset); const pw = await askName('New password for ' + u.display_name, '', 'Set password', 'Password (8+ chars)');
      await api('user.reset', { id: u.id, password: pw }); toast('Password changed');
    }));
    b.querySelectorAll('[data-del]').forEach(x => x.onclick = guard(async () => {
      const u = user(x.dataset.del);
      if (!await confirmDlg('Delete ' + u.display_name + '?', 'Their folders and boards are deleted too. This cannot be undone.')) return;
      await api('user.delete', { id: u.id }); await loadState(); toast('User deleted');
    }));
  });
};

/* pick up changes made by others when you come back to the tab */
addEventListener('focus', guard(async () => {
  if (Date.now() - lastLoad < 30000 || drag || $('dlg').classList.contains('on')) return;
  await loadState(); if (B) await openBoard(B.board.id);
}));

/* ---------- start ---------- */
guard(async () => {
  await loadState();
  const f = prefs.board && folderOfBoard(prefs.board);
  const b = f && f.boards.find(x => +x.id === +prefs.board);
  if (b && visBoard(b, f)) await openBoard(b.id); else openFirst();
})();
})();
