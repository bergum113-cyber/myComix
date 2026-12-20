<?php
/**
 * 작품 상세 — 일반 책·소설 정보 가져오기 창(관리자) · series.php 가 히토미 창 다음에 넣음
 * ★ (2026-12-17 13:18, 펜닐 요청 — 시안 확인 후) 신규
 *   ① 책 찾기: 작품 이름·작가로 바로 찾음(EPUB 안 정보 + 카카오 책) · 안 맞으면 제목·작가를 고치거나 ISBN 을 넣어 다시
 *   ② 미리보기·적용: 항목마다 지금 값 → 가져올 값, 고른 항목만 적용. 직접 정한 항목(🔒)·이미 있는 파일 표지는 바꾸지 않음
 *   [적용]을 눌러도 창은 그대로(저장됨 알림) — 닫기는 [닫기]·✕ 로만(바뀐 게 있으면 닫을 때 화면 새로 고침)
 * 필요한 변수: $series, $csrf_token, $hm_cfg (스타일 .lib-modal* 은 library_edit_form.php, .hm-* 는 library_hitomi_form.php 와 같게 여기서도 정의)
 */
if (!isset($series) || !$series) return;
$__T = [];
foreach (['lib_hm_next', 'lib_hm_prev', 'lib_hm_apply', 'lib_hm_saved', 'lib_hm_close', 'lib_hm_same', 'lib_hm_none', 'lib_hm_locked', 'lib_author',
          'lib_save_failed', 'lib_saving', 'lib_bk_finding', 'lib_bk_err_net', 'lib_bk_why_isbn', 'lib_bk_why_match', 'lib_bk_why_title', 'lib_bk_why_file', 'lib_bk_why_series',
          'lib_bk_src_epub', 'lib_bk_src_kakao', 'lib_bk_picked', 'lib_bk_pick_first', 'lib_bk_ill', 'lib_bk_trl', 'lib_bk_pub', 'lib_bk_date',
          'lib_bk_isbn', 'lib_bk_desc', 'lib_bk_cover', 'lib_bk_desc_part', 'lib_bk_cover_epub', 'lib_bk_cover_keep', 'lib_bk_cover_ours',
          'lib_bk_nohit', 'lib_bk_w_auth', 'lib_bk_w_ill', 'lib_bk_w_trl', 'lib_bk_nokakao'] as $__k) $__T[$__k] = __($__k);
?>
<style>
  /* ★ (2026-12-17 13:18) 책 정보 가져오기 창 — 히토미 창과 같은 모양(좁고 세로로) */
  #libBkModal .lib-modal-box { max-width:540px; }
  .bk-q { display:flex; gap:6px; flex-wrap:wrap; } .bk-q input { flex:1 1 40%; min-width:0; } .bk-q input:first-child { flex:1 0 100%; }
  .bk-srcs { display:flex; gap:4px; flex-wrap:wrap; font-size:.72rem; margin:6px 0 0; }
  .bk-srcs span { padding:1px 8px; border-radius:999px; background:#eef0f3; color:#555; }
  .bk-srcs span.off { background:#f6f6f6; color:#bbb; text-decoration:line-through; }
  .bk-list { display:flex; flex-direction:column; gap:6px; }
  .bk-hit { display:flex; gap:10px; padding:8px; border:1px solid #dfe3e8; border-radius:8px; align-items:flex-start; background:#fff; cursor:pointer; text-align:left; width:100%; font:inherit; color:inherit; }
  .bk-hit.sel { border-color:#0d6efd; box-shadow:0 0 0 2px rgba(13,110,253,.15); }
  .bk-hit .th { width:46px; height:64px; object-fit:cover; border-radius:4px; flex:0 0 46px; background:#d5dbe2; display:flex; align-items:flex-end; padding:3px; font-size:.6rem; color:#fff; }
  .bk-hit .th.ep { background:#3a6ea5; }
  .bk-hit .tt { font-size:.9rem; font-weight:600; line-height:1.3; overflow-wrap:anywhere; }
  .bk-hit .sm { font-size:.78rem; color:#777; overflow-wrap:anywhere; margin-top:2px; }
  .bk-b { display:inline-block; font-size:.7rem; padding:0 6px; border-radius:999px; margin-left:4px; vertical-align:1px; font-weight:600; }
  .bk-b-ok { background:#e6f4ea; color:#1e7a3c; } .bk-b-w { background:#fff3cd; color:#7a5b00; } .bk-b-src { background:#eef0f3; color:#555; margin:0; font-weight:400; }
  .bk-cv { width:40px; height:56px; object-fit:cover; border-radius:3px; vertical-align:middle; background:#ddd; }
  .bk-swap { font-size:.78rem; margin-top:8px; }
  .dark-mode .bk-hit, [data-theme="dark"] .bk-hit { background:#262626; border-color:#3a3a3a; }
  .dark-mode .bk-hit.sel, [data-theme="dark"] .bk-hit.sel { border-color:#4d8dff; }
  .dark-mode .bk-srcs span, [data-theme="dark"] .bk-srcs span, .dark-mode .bk-b-src, [data-theme="dark"] .bk-b-src { background:#333; color:#bbb; }
  .dark-mode .bk-b-ok, [data-theme="dark"] .bk-b-ok { background:#1d3b27; color:#7fd69b; } .dark-mode .bk-b-w, [data-theme="dark"] .bk-b-w { background:#4a3c12; color:#ffe08a; }
<?php if (empty($hm_cfg['on'])): // 히토미 창이 없으면 공용 모양(.hm-*)을 여기서 ?>
  .hm-step { display:flex; gap:6px; margin:0 0 10px; font-size:.78rem; }
  .hm-step span { padding:2px 10px; border-radius:999px; background:#eef0f3; color:#777; } .hm-step span.on { background:#0d6efd; color:#fff; }
  .hm-sec { font-size:.8rem; color:#666; margin:10px 0 6px; font-weight:600; }
  .hm-note { font-size:.75rem; color:#999; margin-top:8px; line-height:1.45; white-space:pre-line; }
  .hm-err { font-size:.85rem; color:#b23121; margin:8px 0; overflow-wrap:anywhere; }
  .hm-tbl { width:100%; font-size:.83rem; border-collapse:collapse; }
  .hm-tbl th { font-weight:600; color:#666; font-size:.74rem; text-align:left; padding:4px; border-bottom:1px solid #e5e7eb; }
  .hm-tbl td { padding:6px 4px; border-bottom:1px solid #f0f1f3; vertical-align:top; overflow-wrap:anywhere; }
  .hm-tbl td.k { white-space:nowrap; color:#555; width:1%; } .hm-tbl td.o { color:#999; max-width:30%; } .hm-tbl td.c { width:26px; text-align:center; }
  .hm-new { color:#1e7a3c; font-weight:600; } .hm-same { color:#999; font-size:.76rem; } .hm-ok { color:#1e7a3c; font-weight:600; }
  .hm-lock { font-size:.72rem; color:#7a5b00; background:#fff3cd; border-radius:999px; padding:0 6px; white-space:nowrap; }
  .dark-mode .hm-step span, [data-theme="dark"] .hm-step span { background:#333; color:#bbb; }
  .dark-mode .hm-tbl th, [data-theme="dark"] .hm-tbl th, .dark-mode .hm-tbl td, [data-theme="dark"] .hm-tbl td { border-color:#333; }
  .dark-mode .hm-new, [data-theme="dark"] .hm-new, .dark-mode .hm-ok, [data-theme="dark"] .hm-ok { color:#7fd69b; }
  .dark-mode .hm-lock, [data-theme="dark"] .hm-lock { background:#4a3c12; color:#ffe08a; }
<?php endif; ?>
</style>
<div class="lib-modal" id="libBkModal" role="dialog" aria-modal="true" aria-labelledby="libBkTitle">
  <div class="lib-modal-box">
    <div class="lib-modal-head">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
        <h3 id="libBkTitle" style="margin:0 0 8px;">📥 <?php echo __h('lib_hm_btn'); ?></h3>
        <button type="button" class="btn btn-sm" id="libBkX" aria-label="<?php echo __h('lib_hm_close'); ?>" style="font-size:1.2rem;line-height:1;padding:0 6px;margin-bottom:8px;">✕</button>
      </div>
      <div class="hm-step"><span id="libBkS1" class="on"><?php echo __h('lib_bk_step1'); ?></span><span id="libBkS2"><?php echo __h('lib_hm_step2'); ?></span></div>
    </div>
    <div class="lib-modal-body">
      <div id="libBkP1">
        <div class="bk-q">
          <input type="text" class="form-control form-control-sm" id="libBkQ" maxlength="100" autocomplete="off" placeholder="<?php echo __h('lib_bk_q_ph'); ?>" aria-label="<?php echo __h('lib_bk_q_ph'); ?>">
          <input type="text" class="form-control form-control-sm" id="libBkA" maxlength="60" autocomplete="off" placeholder="<?php echo __h('lib_bk_a_ph'); ?>" aria-label="<?php echo __h('lib_bk_a_ph'); ?>">
          <button type="button" class="btn btn-sm btn-outline-secondary" id="libBkFind"><?php echo __h('lib_hm_find'); ?></button>
        </div>
        <div class="bk-srcs" id="libBkSrcs"></div>
        <div class="hm-sec" id="libBkListHead"><?php echo __h('lib_bk_found'); ?></div>
        <div class="bk-list" id="libBkList" role="listbox" aria-labelledby="libBkListHead"></div>
        <div class="hm-note"><?php echo __h('lib_bk_note1'); ?></div>
        <?php if (!empty($hm_cfg['on'])): ?><div class="bk-swap"><a href="#" id="libBkToHm"><?php echo __h('lib_bk_to_hm'); ?></a></div><?php endif; ?>
      </div>
      <div id="libBkP2" hidden>
        <div style="font-size:.83rem;margin-bottom:6px;" id="libBkP2Head"></div>
        <table class="hm-tbl"><thead><tr><th><?php echo __h('lib_hm_col_k'); ?></th><th><?php echo __h('lib_hm_col_now'); ?></th><th><?php echo __h('lib_hm_col_new'); ?></th><th></th></tr></thead><tbody id="libBkRows"></tbody></table>
        <div class="hm-note"><?php echo __h('lib_bk_note2'); ?></div>
      </div>
    </div>
    <div class="lib-modal-foot">
      <span class="lib-msg" id="libBkMsg" role="status" aria-live="polite"></span>
      <button type="button" class="btn btn-sm btn-outline-secondary" id="libBkPrev" hidden>‹ <?php echo __h('lib_hm_prev'); ?></button>
      <button type="button" class="btn btn-sm btn-secondary" id="libBkCancel"><?php echo __h('lib_hm_close'); ?></button>
      <button type="button" class="btn btn-sm btn-primary" id="libBkNext" disabled><?php echo __h('lib_hm_next'); ?> ›</button>
      <button type="button" class="btn btn-sm btn-primary" id="libBkApply" hidden><?php echo __h('lib_hm_apply'); ?></button>
    </div>
  </div>
</div>
<script>
(function () {
  var M = document.getElementById('libBkModal'); if (!M) return;
  var CSRF = <?php echo json_encode($csrf_token); ?>, SID = <?php echo (int)$series['id']; ?>;
  var T = <?php echo json_encode($__T, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
  var $ = function (id) { return document.getElementById(id); };
  var list = $('libBkList'), msg = $('libBkMsg'), q = $('libBkQ'), qa = $('libBkA'), rows = $('libBkRows');
  var res = null, pick = -1, changed = false, busy = false;
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function post(o) { var f = new FormData(); f.append('csrf_token', CSRF); f.append('sid', SID); Object.keys(o).forEach(function (k) { if (Array.isArray(o[k])) o[k].forEach(function (v) { f.append(k + '[]', v); }); else f.append(k, o[k]); });
    return fetch('library_api.php', { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
  function okImg(u) { return /^https:\/\/[a-z0-9.-]+\.(kakaocdn\.net|daumcdn\.net)\//i.test(String(u || '')) ? u : ''; }
  function step(n) {
    $('libBkP1').hidden = n !== 1; $('libBkP2').hidden = n !== 2;
    $('libBkS1').className = n === 1 ? 'on' : ''; $('libBkS2').className = n === 2 ? 'on' : '';
    $('libBkPrev').hidden = n !== 2; $('libBkNext').hidden = n !== 1; $('libBkApply').hidden = n !== 2;
    msg.textContent = ''; msg.className = 'lib-msg';
  }
  var WHY = { isbn: ['bk-b-ok', 'lib_bk_why_isbn'], match: ['bk-b-ok', 'lib_bk_why_match'], title: ['bk-b-w', 'lib_bk_why_title'], file: ['bk-b-ok', 'lib_bk_why_file'], series: ['bk-b-ok', 'lib_bk_why_series'] };
  function people(c) {
    var a = [];
    if (c.authors && c.authors.length) a.push(T.lib_bk_w_auth.replace('%s', c.authors.join(', ')));
    if (c.ill && c.ill.length) a.push(T.lib_bk_w_ill.replace('%s', c.ill.join(', ')));
    if (c.trl && c.trl.length) a.push(T.lib_bk_w_trl.replace('%s', c.trl.join(', ')));
    return a;
  }
  function select(i) {
    pick = i;
    list.querySelectorAll('.bk-hit').forEach(function (b) { var on = (+b.getAttribute('data-k')) === i; b.classList.toggle('sel', on); b.setAttribute('aria-selected', on ? 'true' : 'false'); });
    $('libBkNext').disabled = i < 0;
    if (i >= 0) { msg.className = 'lib-msg'; msg.textContent = T.lib_bk_picked.replace('%d', i + 1); }
  }
  function showList(r) {
    res = r; pick = -1;
    q.value = r.q || ''; qa.value = r.a || '';
    $('libBkSrcs').innerHTML = (r.epub ? '<span>📄 ' + esc(T.lib_bk_src_epub) + '</span>' : '') + '<span class="' + (r.kakao ? '' : 'off') + '">' + esc(T.lib_bk_src_kakao) + '</span>' + (r.isbn ? '<span>ISBN ' + esc(r.isbn) + '</span>' : '');
    var h = '';
    (r.cands || []).forEach(function (c, i) {
      var w = WHY[c.why], th = okImg(c.thumb);
      var sm = people(c).concat([c.pub, c.date].filter(Boolean)).join(' · ');
      h += '<button type="button" class="bk-hit" role="option" aria-selected="false" data-k="' + i + '">' +
        (th ? '<img class="th" alt="" loading="lazy" referrerpolicy="no-referrer" src="' + esc(th) + '">' : '<span class="th' + (c.src === 'epub' ? ' ep' : '') + '">' + (c.src === 'epub' ? 'EPUB' : '') + '</span>') +
        '<span style="flex:1;min-width:0;display:block"><span class="tt" style="display:block">' + esc(c.title || '—') + (w ? '<span class="bk-b ' + w[0] + '">' + esc(T[w[1]]) + '</span>' : '') + '</span>' +
        (sm ? '<span class="sm" style="display:block">' + esc(sm) + '</span>' : '') +
        '<span class="sm" style="display:block"><span class="bk-b bk-b-src">' + esc(c.src === 'epub' ? T.lib_bk_src_epub : T.lib_bk_src_kakao) + '</span>' + (c.isbn ? ' ISBN ' + esc(c.isbn) : '') + '</span></span></button>';
    });
    if (!h) h = '<div class="hm-err">' + esc(r.kakao ? T.lib_bk_nohit : T.lib_bk_nokakao) + '</div>';
    list.innerHTML = h;
    list.querySelectorAll('.bk-hit').forEach(function (b) { b.addEventListener('click', function () { select(+b.getAttribute('data-k')); }); b.addEventListener('dblclick', function () { select(+b.getAttribute('data-k')); next(); }); });
    msg.textContent = '';
    if ((r.cands || []).length) select(r.best >= 0 ? r.best : (r.cands.length === 1 ? 0 : -1));
  }
  function lookup(manual) {
    if (busy) return; busy = true;
    $('libBkNext').disabled = true; msg.className = 'lib-msg'; msg.textContent = T.lib_bk_finding;
    if (!manual) list.innerHTML = '';
    post({ action: 'bk_lookup', q: manual ? q.value.trim() : '', a: manual ? qa.value.trim() : '' }).then(function (r) {
      busy = false;
      if (r && r.success) { showList(r); return; }
      msg.textContent = ''; list.innerHTML = ''; var e = document.createElement('div'); e.className = 'hm-err';
      e.textContent = ((r && r.error) || T.lib_bk_err_net) + (r && r.detail ? ' — ' + r.detail : ''); list.appendChild(e);
    }).catch(function () { busy = false; msg.textContent = T.lib_bk_err_net; });
  }
  function key(a) { return (a || []).map(function (x) { return String(x).toLowerCase().replace(/\s+/g, ''); }).sort().join('|'); }
  function build() {
    var c = res.cands[pick], cur = res.cur || {}, old = cur.old || {}, man = res.manual | 0, skip = res.skip || [];
    $('libBkP2Head').innerHTML = esc(c.src === 'epub' ? T.lib_bk_src_epub : T.lib_bk_src_kakao) + ' · <b>' + esc(c.title || '—') + '</b>';
    var L = function (v) { return v ? [v] : []; };
    var dsc = function (s) { s = String(s || ''); return s.length > 60 ? s.slice(0, 60) + '…' : s; };
    var defs = [
      ['author', T.lib_author, cur.author || [], c.authors || [], 2],
      ['ill', T.lib_bk_ill, old.ill || [], c.ill || [], 0],
      ['trl', T.lib_bk_trl, old.trl || [], c.trl || [], 0],
      ['pub', T.lib_bk_pub, L(old.pub), L(c.pub), 0],
      ['date', T.lib_bk_date, L(old.date), L(c.date), 0],
      ['isbn', T.lib_bk_isbn, L(old.isbn), L(c.isbn), 0],
      ['desc', T.lib_bk_desc, L(dsc(cur.desc)), L(c.desc), 4]
    ];
    var h = '';
    defs.forEach(function (x) {
      var f = x[0], o = x[2], n = x[3], locked = x[4] && (man & x[4]);
      var oTxt = o.length ? esc(o.join(', ')) : '—', nTxt, box = '';
      if (locked) nTxt = '<span class="hm-lock">🔒 ' + esc(T.lib_hm_locked) + '</span>';
      else if (!n.length) nTxt = '<span class="hm-same">' + esc(T.lib_hm_none) + '</span>';
      else if (f === 'desc') nTxt = cur.desc && n[0].indexOf(String(cur.desc)) === 0 ? '<span class="hm-same">' + esc(T.lib_hm_same) + '</span>' : '<span class="hm-new">' + esc(dsc(n[0])) + '</span> <span class="hm-same">' + esc(T.lib_bk_desc_part) + '</span>';
      else nTxt = key(o) === key(n) ? '<span class="hm-same">' + esc(T.lib_hm_same) + '</span>' : '<span class="hm-new">' + esc(n.join(', ')) + '</span>';
      if (!locked && n.length) box = '<input type="checkbox" data-f="' + f + '"' + (skip.indexOf(f) < 0 ? ' checked' : '') + ' aria-label="' + esc(x[1]) + '">';
      h += '<tr data-f="' + f + '" data-keep="' + (box ? '' : (skip.indexOf(f) < 0 ? '1' : '0')) + '"><td class="k">' + esc(x[1]) + '</td><td class="o">' + oTxt + '</td><td>' + nTxt + '</td><td class="c">' + box + '</td></tr>';
    });
    // 표지 — 대표 권이 TXT·EPUB·PDF 이고 파일 표지가 없을 때(또는 전에 여기서 넣은 표지)만 고를 수 있음
    var cs = res.cover;
    if (cs !== 'na') {
      var nowT = cs === 'ours' ? T.lib_bk_cover_ours : (cs === 'none' ? '—' : T.lib_bk_cover_keep), nT, cb = '';
      var th = okImg(c.thumb);
      if (cs === 'mine' || cs === 'file') nT = '<span class="hm-same">' + esc(T.lib_bk_cover_keep) + '</span>';
      else if (c.cover === 'epub') nT = '<span class="hm-new">' + esc(T.lib_bk_cover_epub) + '</span>';
      else if (th) nT = '<img class="bk-cv" alt="" referrerpolicy="no-referrer" src="' + esc(th) + '">';
      else nT = '<span class="hm-same">' + esc(T.lib_hm_none) + '</span>';
      if ((cs === 'none' || cs === 'ours') && (c.cover === 'epub' || th)) cb = '<input type="checkbox" data-f="cover"' + (skip.indexOf('cover') < 0 ? ' checked' : '') + ' aria-label="' + esc(T.lib_bk_cover) + '">';
      h += '<tr data-f="cover" data-keep="' + (cb ? '' : (skip.indexOf('cover') < 0 ? '1' : '0')) + '"><td class="k">' + esc(T.lib_bk_cover) + '</td><td class="o">' + esc(nowT) + '</td><td>' + nT + '</td><td class="c">' + cb + '</td></tr>';
    }
    rows.innerHTML = h;
  }
  function next() { if (!res || pick < 0) { msg.textContent = T.lib_bk_pick_first; return; } build(); step(2); }
  function apply() {
    if (busy || !res || pick < 0) return;
    var fields = [];
    rows.querySelectorAll('tr[data-f]').forEach(function (tr) {
      var cb = tr.querySelector('input[type=checkbox]');
      if (cb ? cb.checked : tr.getAttribute('data-keep') === '1') fields.push(tr.getAttribute('data-f'));
    });
    busy = true; msg.className = 'lib-msg'; msg.textContent = T.lib_saving; $('libBkApply').disabled = true;
    post({ action: 'bk_apply', k: pick, title: res.cands[pick].title || '', isbn: res.cands[pick].isbn || '', fields: fields }).then(function (r) { // 고른 책 확인용(서버 후보가 바뀌었으면 거절)
      busy = false; $('libBkApply').disabled = false;
      if (r && r.success) { changed = true; msg.className = 'lib-msg hm-ok'; msg.textContent = '✔ ' + T.lib_hm_saved; }
      else { msg.className = 'lib-msg hm-err'; msg.textContent = (r && r.error) || T.lib_save_failed; }
    }).catch(function () { busy = false; $('libBkApply').disabled = false; msg.className = 'lib-msg hm-err'; msg.textContent = T.lib_save_failed; });
  }
  function open() { M.classList.add('open'); document.body.style.overflow = 'hidden'; step(1); res = null; pick = -1; lookup(false); }
  function close(noReload) { M.classList.remove('open'); document.body.style.overflow = ''; if (changed && !noReload) location.reload(); }
  window.mcBkOpen = open;
  var b = document.getElementById('srHmBtn'); if (b && b.getAttribute('data-which') === 'bk') b.addEventListener('click', open);
  document.querySelectorAll('[data-bk-open]').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); open(); }); });
  $('libBkX').addEventListener('click', function () { close(); }); $('libBkCancel').addEventListener('click', function () { close(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && M.classList.contains('open')) close(); });
  var toHm = $('libBkToHm'); if (toHm) toHm.addEventListener('click', function (e) { e.preventDefault(); if (changed) { location.reload(); return; } if (typeof window.mcHmOpen === 'function') { close(true); window.mcHmOpen(); } });
  $('libBkFind').addEventListener('click', function () { lookup(true); });
  [q, qa].forEach(function (el) { el.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); lookup(true); } }); });
  $('libBkNext').addEventListener('click', next);
  $('libBkPrev').addEventListener('click', function () { step(1); if (pick >= 0) msg.textContent = T.lib_bk_picked.replace('%d', pick + 1); });
  $('libBkApply').addEventListener('click', apply);
})();
</script>
