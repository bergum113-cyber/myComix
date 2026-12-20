<?php
/**
 * 작품 상세 — 히토미 정보 가져오기 창(관리자) · series.php 가 편집 창(library_edit_form.php) 다음에 넣음
 * ★ (2026-12-17 11:17, 펜닐 요청 — 시안 2차) 신규
 *   ① 작품 찾기: 파일 이름 끝 (번호)로 바로 찾음 · 다른 작품이면 번호나 히토미 주소를 넣음
 *   ② 미리보기·적용: 항목마다 지금 값 → 가져올 값, 고른 항목만 적용. 직접 정한 항목(🔒)은 바꾸지 않음
 *   [적용]을 눌러도 창은 그대로(저장됨 알림) — 닫기는 [닫기]·✕ 로만(바뀐 게 있으면 닫을 때 화면 새로 고침)
 * 필요한 변수: $series, $csrf_token (스타일 .lib-modal* 은 library_edit_form.php)
 */
if (!isset($series) || !$series) return;
$__T = [];
foreach (['lib_hm_finding', 'lib_hm_found_name', 'lib_hm_match', 'lib_hm_next', 'lib_hm_prev', 'lib_hm_apply', 'lib_hm_saved', 'lib_hm_close', 'lib_hm_same',
          'lib_hm_none', 'lib_hm_locked', 'lib_hm_pages_same', 'lib_hm_pages_diff', 'lib_hm_pages', 'lib_hm_jtitle', 'lib_author', 'lib_group', 'lib_tag',
          'lib_hm_parody', 'lib_hm_character', 'lib_hm_lang', 'lib_hm_picked', 'lib_save_failed', 'lib_saving', 'lib_hm_err_net', 'common_cancel',
          'lib_hm_lang_ko', 'lib_hm_lang_ja', 'lib_hm_lang_en', 'lib_hm_lang_zh', 'lib_hm_pick_first', 'lib_hm_pages_k'] as $__k) $__T[$__k] = __($__k);
?>
<style>
  /* ★ (2026-12-17 11:17) 가져오기 창 — 좁고 세로로(편집 창보다 작게) */
  #libHmModal .lib-modal-box { max-width:540px; }
  .hm-step { display:flex; gap:6px; margin:0 0 10px; font-size:.78rem; }
  .hm-step span { padding:2px 10px; border-radius:999px; background:#eef0f3; color:#777; }
  .hm-step span.on { background:#0d6efd; color:#fff; }
  .hm-sec { font-size:.8rem; color:#666; margin:10px 0 6px; font-weight:600; }
  .hm-hit { display:flex; gap:10px; padding:8px; border:1px solid #0d6efd; box-shadow:0 0 0 2px rgba(13,110,253,.15); border-radius:8px; align-items:flex-start; background:#fff; }
  .hm-hit img { width:46px; height:64px; object-fit:cover; border-radius:4px; flex:0 0 46px; background:#ddd; }
  .hm-hit .tt { font-size:.9rem; font-weight:600; line-height:1.3; overflow-wrap:anywhere; }
  .hm-hit .jp, .hm-hit .sm { font-size:.78rem; color:#777; overflow-wrap:anywhere; }
  .hm-badge { display:inline-block; font-size:.7rem; padding:0 6px; border-radius:999px; margin-left:4px; vertical-align:1px; background:#e6f4ea; color:#1e7a3c; font-weight:600; }
  .hm-id { display:inline-block; font-size:.72rem; padding:0 6px; border-radius:999px; background:#eef0f3; color:#555; margin-top:2px; }
  .hm-q { display:flex; gap:6px; } .hm-q input { flex:1; min-width:0; }
  .hm-note { font-size:.75rem; color:#999; margin-top:8px; line-height:1.45; white-space:pre-line; }
  .hm-err { font-size:.85rem; color:#b23121; margin:8px 0; overflow-wrap:anywhere; }
  .hm-tbl { width:100%; font-size:.83rem; border-collapse:collapse; }
  .hm-tbl th { font-weight:600; color:#666; font-size:.74rem; text-align:left; padding:4px; border-bottom:1px solid #e5e7eb; }
  .hm-tbl td { padding:6px 4px; border-bottom:1px solid #f0f1f3; vertical-align:top; overflow-wrap:anywhere; }
  .hm-tbl td.k { white-space:nowrap; color:#555; width:1%; }
  .hm-tbl td.o { color:#999; max-width:30%; }
  .hm-tbl td.c { width:26px; text-align:center; }
  .hm-new { color:#1e7a3c; font-weight:600; }
  .hm-same { color:#999; font-size:.76rem; }
  .hm-lock { font-size:.72rem; color:#7a5b00; background:#fff3cd; border-radius:999px; padding:0 6px; white-space:nowrap; }
  .hm-warn { color:#b26a00; font-weight:600; }
  .hm-ok { color:#1e7a3c; font-weight:600; }
  .dark-mode .hm-hit, [data-theme="dark"] .hm-hit { background:#262626; }
  .dark-mode .hm-step span, [data-theme="dark"] .hm-step span, .dark-mode .hm-id, [data-theme="dark"] .hm-id { background:#333; color:#bbb; }
  .dark-mode .hm-tbl th, [data-theme="dark"] .hm-tbl th, .dark-mode .hm-tbl td, [data-theme="dark"] .hm-tbl td { border-color:#333; }
  .dark-mode .hm-tbl td.k, [data-theme="dark"] .hm-tbl td.k, .dark-mode .hm-sec, [data-theme="dark"] .hm-sec { color:#bbb; }
  .dark-mode .hm-new, [data-theme="dark"] .hm-new, .dark-mode .hm-ok, [data-theme="dark"] .hm-ok { color:#7fd69b; }
  .dark-mode .hm-lock, [data-theme="dark"] .hm-lock { background:#4a3c12; color:#ffe08a; }
</style>
<div class="lib-modal" id="libHmModal" role="dialog" aria-modal="true" aria-labelledby="libHmTitle">
  <div class="lib-modal-box">
    <div class="lib-modal-head">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
        <h3 id="libHmTitle" style="margin:0 0 8px;">📥 <?php echo __h('lib_hm_btn'); ?></h3>
        <button type="button" class="btn btn-sm" id="libHmX" aria-label="<?php echo __h('lib_hm_close'); ?>" style="font-size:1.2rem;line-height:1;padding:0 6px;margin-bottom:8px;">✕</button>
      </div>
      <div class="hm-step"><span id="libHmS1" class="on"><?php echo __h('lib_hm_step1'); ?></span><span id="libHmS2"><?php echo __h('lib_hm_step2'); ?></span></div>
    </div>
    <div class="lib-modal-body">
      <div id="libHmP1">
        <div class="hm-sec" id="libHmHitHead"><?php echo __h('lib_hm_found_name'); ?></div>
        <div id="libHmHit"></div>
        <div class="hm-sec"><?php echo __h('lib_hm_other'); ?></div>
        <div class="hm-q"><input type="text" class="form-control form-control-sm" id="libHmQ" maxlength="300" autocomplete="off" placeholder="<?php echo __h('lib_hm_q_ph'); ?>" aria-label="<?php echo __h('lib_hm_q_ph'); ?>"><button type="button" class="btn btn-sm btn-outline-secondary" id="libHmFind"><?php echo __h('lib_hm_find'); ?></button></div>
        <div class="hm-note"><?php echo __h('lib_hm_note1'); ?></div>
        <?php if (!empty($bk_on)): // ★ (2026-12-17 13:18) 일반 책이면 책 창으로 ?><div style="font-size:.78rem;margin-top:8px;"><a href="#" id="libHmToBk"><?php echo __h('lib_hm_to_bk'); ?></a></div><?php endif; ?>
      </div>
      <div id="libHmP2" hidden>
        <div style="font-size:.83rem;margin-bottom:6px;" id="libHmP2Head"></div>
        <table class="hm-tbl"><thead><tr><th><?php echo __h('lib_hm_col_k'); ?></th><th><?php echo __h('lib_hm_col_now'); ?></th><th><?php echo __h('lib_hm_col_new'); ?></th><th></th></tr></thead><tbody id="libHmRows"></tbody></table>
        <div class="hm-note"><?php echo __h('lib_hm_note2'); ?></div>
      </div>
    </div>
    <div class="lib-modal-foot">
      <span class="lib-msg" id="libHmMsg" role="status" aria-live="polite"></span>
      <button type="button" class="btn btn-sm btn-outline-secondary" id="libHmPrev" hidden>‹ <?php echo __h('lib_hm_prev'); ?></button>
      <button type="button" class="btn btn-sm btn-secondary" id="libHmCancel"><?php echo __h('lib_hm_close'); ?></button>
      <button type="button" class="btn btn-sm btn-primary" id="libHmNext" disabled><?php echo __h('lib_hm_next'); ?> ›</button>
      <button type="button" class="btn btn-sm btn-primary" id="libHmApply" hidden><?php echo __h('lib_hm_apply'); ?></button>
    </div>
  </div>
</div>
<script>
(function () {
  var M = document.getElementById('libHmModal'); if (!M) return;
  var CSRF = <?php echo json_encode($csrf_token); ?>, SID = <?php echo (int)$series['id']; ?>;
  var T = <?php echo json_encode($__T, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
  var $ = function (id) { return document.getElementById(id); };
  var hit = $('libHmHit'), msg = $('libHmMsg'), q = $('libHmQ'), rows = $('libHmRows');
  var cur = null, changed = false, busy = false;
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function post(o) { var f = new FormData(); f.append('csrf_token', CSRF); f.append('sid', SID); Object.keys(o).forEach(function (k) { if (Array.isArray(o[k])) o[k].forEach(function (v) { f.append(k + '[]', v); }); else f.append(k, o[k]); });
    return fetch('library_api.php', { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
  function lang(l) { var m = { korean: T.lib_hm_lang_ko, japanese: T.lib_hm_lang_ja, english: T.lib_hm_lang_en, chinese: T.lib_hm_lang_zh }; l = String(l || ''); return m[l] || (l ? l.charAt(0).toUpperCase() + l.slice(1) : ''); }
  function step(n) {
    $('libHmP1').hidden = n !== 1; $('libHmP2').hidden = n !== 2;
    $('libHmS1').className = n === 1 ? 'on' : ''; $('libHmS2').className = n === 2 ? 'on' : '';
    $('libHmPrev').hidden = n !== 2; $('libHmNext').hidden = n !== 1; $('libHmApply').hidden = n !== 2;
    msg.textContent = ''; msg.className = 'lib-msg';
  }
  function showHit(r, fromName) {
    cur = r;
    var d = r.data, cov = document.getElementById('srCover');
    var sm = [d.artists.join(', '), d.groups.join(', '), lang(d.lang), d.pages ? T.lib_hm_pages.replace('%d', d.pages) : ''].filter(Boolean).join(' · ');
    $('libHmHitHead').hidden = false;
    hit.innerHTML = '<div class="hm-hit">' + (fromName && cov && cov.src ? '<img alt="" src="' + esc(cov.src) + '">' : '') +
      '<div style="flex:1;min-width:0"><div class="tt">' + esc(d.title) + (fromName ? '<span class="hm-badge">' + esc(T.lib_hm_match) + '</span>' : '') + '</div>' +
      (d.jtitle ? '<div class="jp" lang="ja">' + esc(d.jtitle) + '</div>' : '') + '<div class="sm">' + esc(sm) + '</div>' +
      '<span class="hm-id">#' + (d.id | 0) + '</span></div></div>';
    $('libHmNext').disabled = false;
    msg.textContent = T.lib_hm_picked.replace('%d', d.id | 0);
  }
  function lookup(qv) {
    if (busy) return; busy = true;
    $('libHmNext').disabled = true; msg.className = 'lib-msg'; msg.textContent = T.lib_hm_finding;
    if (!qv) hit.innerHTML = '';
    post({ action: 'hm_lookup', q: qv || '' }).then(function (r) {
      busy = false;
      if (r && r.success) { showHit(r, !qv || r.from_name); return; }
      if (!qv) { $('libHmHitHead').hidden = true; hit.innerHTML = ''; }
      msg.textContent = ''; var e = document.createElement('div'); e.className = 'hm-err'; e.textContent = ((r && r.error) || T.lib_hm_err_net) + (r && r.detail ? ' (' + r.detail + ')' : ''); if (r && r.detail) e.title = r.detail; // ★ (2026-12-19 09:52, 펜닐 요청 '실패 로그 나오게') 원인(HTTP 403·parse 등)을 글로도 — 종전엔 마우스를 올려야만 보였음
      if (qv && cur) { msg.textContent = e.textContent; msg.className = 'lib-msg hm-err'; } else { hit.innerHTML = ''; hit.appendChild(e); }
    }).catch(function () { busy = false; msg.textContent = T.lib_hm_err_net; });
  }
  // 비교: 대소문자·띄어쓰기 무시, 순서 무시
  function key(a) { return (a || []).map(function (x) { return String(x).toLowerCase().replace(/\s+/g, ''); }).sort().join('|'); }
  function build() {
    var d = cur.data, c = cur.cur || {}, old = c.old || {}, man = cur.manual | 0, skip = cur.skip || [];
    $('libHmP2Head').innerHTML = '#' + (d.id | 0) + ' · <b>' + esc(d.title) + '</b>';
    var defs = [
      ['jtitle', T.lib_hm_jtitle, old.jtitle ? [old.jtitle] : [], d.jtitle ? [d.jtitle] : [], 0],
      ['artist', T.lib_author, c.author || [], d.artists, 2],
      ['group', T.lib_group, c.group || [], d.groups, 32],
      ['parody', T.lib_hm_parody, old.parodies || [], d.parodies, 0],
      ['character', T.lib_hm_character, old.characters || [], d.characters, 0],
      ['lang', T.lib_hm_lang, old.lang ? [lang(old.lang)] : [], d.lang ? [lang(d.lang)] : [], 0],
      ['tag', T.lib_tag, c.tag || [], d.tags, 16]
    ];
    var h = '';
    defs.forEach(function (x) {
      var f = x[0], o = x[2], n = x[3], locked = x[4] && (man & x[4]);
      var oTxt = o.length ? esc(o.join(', ')) : '—', nTxt, box = '';
      if (locked) nTxt = '<span class="hm-lock">🔒 ' + esc(T.lib_hm_locked) + '</span>';
      else if (!n.length) nTxt = '<span class="hm-same">' + esc(T.lib_hm_none) + '</span>';
      else nTxt = key(o) === key(n) ? '<span class="hm-same">' + esc(T.lib_hm_same) + '</span>' : '<span class="hm-new">' + esc(n.join(', ')) + '</span>';
      // 값이 있는 줄은 '같음'이어도 체크 상자 — 이미 넣은 원작·캐릭터 등을 나중에 빼고 싶을 때(빼면 작품 화면에서 숨김)
      if (!locked && n.length) box = '<input type="checkbox" data-f="' + f + '"' + (skip.indexOf(f) < 0 ? ' checked' : '') + ' aria-label="' + esc(x[1]) + '">';
      // 고르지 않아도 되는 줄(같음·없음·🔒)은 그대로 둠 = 적용 항목에 넣음(전에 뺀 항목은 계속 뺌)
      h += '<tr data-f="' + f + '" data-keep="' + (box ? '' : (skip.indexOf(f) < 0 ? '1' : '0')) + '"><td class="k">' + esc(x[1]) + '</td><td class="o">' + oTxt + '</td><td>' + nTxt + '</td><td class="c">' + box + '</td></tr>';
    });
    var mp = cur.my_pages | 0, pTxt = d.pages ? T.lib_hm_pages.replace('%d', d.pages) : '—';
    if (mp > 0 && d.pages) pTxt += ' · ' + (cur.pages_ok ? '<span class="hm-same">' + esc(T.lib_hm_pages_same) + '</span>' : '<span class="hm-warn">' + esc(T.lib_hm_pages_diff.replace('%d', mp)) + '</span>');
    h += '<tr><td class="k">' + esc(T.lib_hm_pages_k) + '</td><td class="o">' + (mp > 0 ? esc(T.lib_hm_pages.replace('%d', mp)) : '—') + '</td><td>' + pTxt + '</td><td class="c"></td></tr>';
    rows.innerHTML = h;
  }
  function apply() {
    if (busy || !cur) return;
    var fields = [];
    rows.querySelectorAll('tr[data-f]').forEach(function (tr) {
      var cb = tr.querySelector('input[type=checkbox]');
      if (cb ? cb.checked : tr.getAttribute('data-keep') === '1') fields.push(tr.getAttribute('data-f'));
    });
    busy = true; msg.className = 'lib-msg'; msg.textContent = T.lib_saving; $('libHmApply').disabled = true;
    post({ action: 'hm_apply', gid: cur.data.id | 0, fields: fields }).then(function (r) {
      busy = false; $('libHmApply').disabled = false;
      if (r && r.success) { changed = true; msg.className = 'lib-msg hm-ok'; msg.textContent = '✔ ' + T.lib_hm_saved; }
      else { msg.className = 'lib-msg hm-err'; msg.textContent = (r && r.error) || T.lib_save_failed; }
    }).catch(function () { busy = false; $('libHmApply').disabled = false; msg.className = 'lib-msg hm-err'; msg.textContent = T.lib_save_failed; });
  }
  function open() { M.classList.add('open'); document.body.style.overflow = 'hidden'; step(1); cur = null; q.value = ''; lookup(''); }
  function close() { M.classList.remove('open'); document.body.style.overflow = ''; if (changed) location.reload(); }
  window.mcHmOpen = open; // ★ (2026-12-17 13:18) 책 창에서 넘어올 때
  var b = document.getElementById('srHmBtn'); if (b && b.getAttribute('data-which') !== 'bk') b.addEventListener('click', open); // 일반 책 작품이면 책 창(library_book_form.php)이 받음
  var tb = document.getElementById('libHmToBk'); if (tb) tb.addEventListener('click', function (e) { e.preventDefault(); if (changed) { location.reload(); return; } if (typeof window.mcBkOpen === 'function') { M.classList.remove('open'); document.body.style.overflow = ''; window.mcBkOpen(); } });
  document.querySelectorAll('[data-hm-open]').forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); open(); }); });
  $('libHmX').addEventListener('click', close); $('libHmCancel').addEventListener('click', close);
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && M.classList.contains('open')) close(); });
  $('libHmFind').addEventListener('click', function () { var v = q.value.trim(); if (v) lookup(v); });
  q.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); var v = q.value.trim(); if (v) lookup(v); } });
  $('libHmNext').addEventListener('click', function () { if (!cur) { msg.textContent = T.lib_hm_pick_first; return; } build(); step(2); });
  $('libHmPrev').addEventListener('click', function () { step(1); if (cur) msg.textContent = T.lib_hm_picked.replace('%d', cur.data.id | 0); });
  $('libHmApply').addEventListener('click', apply);
})();
</script>
