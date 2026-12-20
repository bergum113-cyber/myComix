<?php
/**
 * 서재(browse.php) 관리자 줄 — [📥 작품 정보] 단추와 설정 창
 * ★ (2026-12-17 11:17, 펜닐 요청 — 시안 2차) 신규
 *   켜기·새 작품 자동 / 연결 확인 / 진행 상황(대기·오늘·번호 없음·확인 필요·실패) / 실패 다시 / 서재 전체 다시 가져오기
 *   [저장]을 눌러도 창은 그대로(저장됨 알림) — 닫기는 [닫기]·✕ 로만
 * ★ (2026-12-17 13:18) 탭 두 개 — [히토미] [일반 책·소설](파일 안 정보·카카오 책 키·새 작품 자동·진행 상황·실패 다시·서재 전체) · [저장]은 두 탭 모두 저장
 * ★ (2026-12-17 18:11, 펜닐 요청 '몇만 개') 히토미 탭에 [남은 작품 끝까지 받기] 줄 — 시작·멈춤, 진행(이번에·남은 수·남은 시간), 끊겨 있으면 창이 열린 동안 이어 가게 한 번 깨움
 * 필요한 변수: $csrf_token
 */
$__T = [];
foreach (['lib_hm_saved', 'lib_save_failed', 'lib_saving', 'lib_hm_test_ok', 'lib_hm_test_fail', 'lib_hm_testing', 'lib_hm_stat_line', 'lib_hm_net_rest',
          'lib_hm_queued', 'lib_hm_never', 'lib_hm_last_ok', 'lib_hm_watch_line', 'lib_hm_watch_none', 'lib_hm_fail_why', 'lib_hm_gone_lbl', 'lib_hm_stat2', 'lib_hm_miss', 'lib_hm_noid_lbl', 'lib_hm_fail_lbl', 'lib_hm_miss_help', 'lib_hm_chk_lbl', 'lib_hm_chk_open', 'lib_hm_chk_help', 'lib_hm_chk_pages', 'lib_hm_chk_moved', 'lib_hm_chk_all', 'lib_hm_chk_apply', 'lib_hm_chk_none', 'lib_hm_chk_done', 'lib_hm_chk_every', 'lib_hm_chk_every_q', 'lib_hm_chk_going', 'lib_hm_fail_list', 'lib_hm_fail_hide', 'lib_hm_fail_try', 'lib_bk_stat_line', 'lib_bk_key_set', 'lib_bk_key_ph', 'lib_bk_key_bad_now', 'lib_bk_quota_rest',
          'lib_bk_test_ok', 'lib_hm_cfg_bulk_d', 'lib_hm_cfg_all_btn', 'lib_hm_bulk_stop', 'lib_hm_bulk_run', 'lib_hm_bulk_resume', 'lib_hm_bulk_done', 'lib_hm_min', 'lib_hm_hour', 'lib_hm_bulk_held', 'lib_ca_via_own', 'lib_ca_via_win', 'lib_ca_title', 'lib_ca_checking', 'lib_ca_st_ok', 'lib_ca_st_alt', 'lib_ca_st_bad', 'lib_ca_st_net', 'lib_ca_empty', 'lib_ca_have', 'lib_ca_missing',
          'lib_ca_own', 'lib_ca_own_none', 'lib_ca_own_n', 'lib_ca_msg_alt', 'lib_ca_msg_bad', 'lib_ca_msg_bad_cfg', 'lib_ca_msg_net', 'lib_ca_step1', 'lib_ca_step1_have', 'lib_ca_step2', 'lib_ca_step_noini', 'lib_ca_step3',
          'lib_ca_restart_apache', 'lib_ca_restart_fpm', 'lib_ca_restart_iis', 'lib_ca_restart_other', 'lib_ca_btn_get', 'lib_ca_btn_copy', 'lib_ca_copied', 'lib_ca_getting', 'lib_ca_got', 'lib_ca_get_fail'] as $__k) $__T[$__k] = __($__k);
?>
<style>
  /* ★ (2026-12-17 11:17) 작품 정보 설정 창 — 좁고 세로로, 스크롤 없이 */
  .hmc-modal { position:fixed; inset:0; background:rgba(0,0,0,.55); z-index:10050; display:none; align-items:flex-start; justify-content:center; overflow:auto; padding:30px 10px; }
  .hmc-modal.open { display:flex; }
  .hmc-box { background:#fff; border-radius:8px; width:100%; max-width:440px; padding:14px 16px 12px; box-shadow:0 10px 30px rgba(0,0,0,.35); color:#222; }
  .hmc-box h3 { font-size:1.1rem; margin:0; }
  .hmc-row { display:flex; align-items:center; justify-content:space-between; gap:10px; padding:9px 0; border-bottom:1px solid #f0f1f3; font-size:.88rem; }
  #libHmFail b { font-weight:600; color:#c0392b; } #libHmFail a { cursor:pointer; text-decoration:underline; margin-left:4px; } /* ★ (2026-12-19 09:52, 펜닐 요청 '실패 로그 나오게') */
  .hmc-wrap { flex-wrap:wrap; row-gap:2px; } .hmc-wrap > #libHmChk { flex:0 0 100%; } /* ★ (2026-12-19 10:42, 펜닐 제보 '확인 필요 체크하고 실패 다시 눌러도 반응 없음') 확인 필요 목록을 [실패 다시] 옆이 아닌 아래 한 줄 전체로 — 옆에 있으면 목록의 버튼처럼 보였음([실패 다시]는 실패만 다시 받음) */
  #libHmChk .hc-it { display:flex; gap:6px; align-items:flex-start; margin:3px 0; } #libHmChk .hc-it input { margin-top:3px; flex:0 0 auto; } /* ★ (2026-12-19 10:28, 펜닐 요청 '확인 필요 — 알아서 안전하게') */
  #libHmChk .hc-it a { color:inherit; } #libHmChk .hc-pg { font-weight:600; color:#b26a00; white-space:nowrap; } #libHmChk .hc-ft { display:flex; gap:6px; align-items:center; flex-wrap:wrap; margin-top:4px; }
  #libHmChk .hc-ft button { font-size:.75rem; padding:1px 8px; } #libHmChk > b { font-weight:600; color:#b26a00; } #libHmChk > a { cursor:pointer; text-decoration:underline; margin-left:4px; }
  #libHmFail ol { margin:3px 0 0; padding-left:1.3em; } #libHmFail li { margin:1px 0; }
  #libHmFail b { color:#666; } #libHmFail .hmc-why { display:block; color:#aaa; } /* ★ (2026-12-19 11:24, 펜닐 요청 '진행 상황 아무나 봐도 헷갈리지 않게 · 못 찾은 건 목록 말고 작품 상세에 이유') 못 가져옴 줄 — 목록 없이 숫자와 뜻만 */
  .hmc-row small { display:block; color:#999; font-size:.75rem; line-height:1.35; margin-top:1px; overflow-wrap:anywhere; }
  .hmc-row .btn { flex:0 0 auto; }
  .hmc-sw { position:relative; flex:0 0 42px; width:42px; height:24px; }
  .hmc-sw input { opacity:0; width:100%; height:100%; margin:0; position:absolute; inset:0; cursor:pointer; z-index:1; }
  .hmc-sw i { position:absolute; inset:0; border-radius:999px; background:#c9ced6; transition:background .15s; }
  .hmc-sw i::after { content:''; position:absolute; top:3px; left:3px; width:18px; height:18px; border-radius:50%; background:#fff; transition:left .15s; }
  .hmc-sw input:checked + i { background:#0d6efd; } .hmc-sw input:checked + i::after { left:21px; }
  .hmc-sw input:focus-visible + i { box-shadow:0 0 0 3px rgba(13,110,253,.3); }
  .hmc-note { font-size:.75rem; color:#999; margin-top:8px; line-height:1.45; white-space:pre-line; }
  .hmc-foot { display:flex; gap:6px; justify-content:flex-end; align-items:center; margin-top:12px; }
  .hmc-msg { margin-right:auto; font-size:.85rem; }
  /* ★ (2026-12-18 08:22, 펜닐 제보 — 폰에서 글에 밀려 단추가 이상) 아래 알림 글이 길면 [닫기]·[저장]이 '닫/기·저/장' 두 줄로 깨졌음(재현: 390px 폭 단추 38×52) → 단추는 줄바꿈·줄어듦 없이, 글만 남은 폭에서 줄바꿈 */
  .hmc-foot .hmc-msg { flex:1 1 auto; min-width:0; }
  .hmc-foot .btn, .hmc-row .btn, .hmc-key .btn { flex:0 0 auto; white-space:nowrap; }
  .hmc-good { color:#1e7a3c !important; } .hmc-bad { color:#b23121 !important; }
  .hmc-tabs { display:flex; gap:2px; margin:4px 0 0; border-bottom:1px solid #e5e7eb; }
  .hmc-tabs button { border:0; background:none; padding:5px 12px; font-size:.84rem; color:#777; border-bottom:2px solid transparent; margin-bottom:-1px; }
  .hmc-tabs button.on { color:#0d6efd; border-color:#0d6efd; font-weight:600; }
  .hmc-key { display:flex; gap:6px; align-items:center; margin-top:6px; } .hmc-key input { flex:1; min-width:0; font-size:.8rem; }
  .hmc-sub { display:block; }
  /* ★ (2026-12-18 10:50, 펜닐 요청) [연결 확인]이 인증서 문제일 때 그 자리에 펼치는 인증서(cacert.pem) 칸 */
  .hmc-ca { margin:4px 0 6px; padding:8px 10px; border:1px solid #f0d9a8; background:#fffaf0; border-radius:8px; font-size:.76rem; line-height:1.45; color:#333; }
  .hmc-ca.bad { border-color:#f1c0b9; background:#fff6f5; }
  .hmc-ca b.t { display:flex; justify-content:space-between; gap:6px; font-size:.8rem; }
  .hmc-ca .kv { display:grid; grid-template-columns:auto 1fr; gap:1px 8px; margin-top:4px; } .hmc-ca .kv > span:nth-child(odd) { color:#888; white-space:nowrap; }
  .hmc-ca code { font-size:.72rem; word-break:break-all; color:#b02a6b; }
  .hmc-ca ol { padding-left:18px; margin:6px 0 0; } .hmc-ca li { margin:2px 0; word-break:keep-all; }
  .hmc-ca pre { background:#f1f3f5; border-radius:6px; padding:4px 6px; margin:3px 0; white-space:pre-wrap; word-break:break-all; font-size:.7rem; }
  .hmc-ca .bt { display:flex; gap:6px; align-items:center; flex-wrap:wrap; margin-top:6px; } .hmc-ca .bt .btn { white-space:nowrap; }
  .dark-mode .hmc-ca, [data-theme="dark"] .hmc-ca { background:#2a2416; border-color:#5a4a26; color:#ddd; }
  .dark-mode .hmc-ca.bad, [data-theme="dark"] .hmc-ca.bad { background:#2d1c1a; border-color:#5e2e28; }
  .dark-mode .hmc-ca pre, [data-theme="dark"] .hmc-ca pre { background:#333; } .dark-mode .hmc-ca code, [data-theme="dark"] .hmc-ca code { color:#f08cbf; }
  .dark-mode .hmc-tabs, [data-theme="dark"] .hmc-tabs { border-color:#333; } .dark-mode .hmc-tabs button, [data-theme="dark"] .hmc-tabs button { color:#aaa; }
  .dark-mode .hmc-tabs button.on, [data-theme="dark"] .hmc-tabs button.on { color:#6ea8fe; border-color:#6ea8fe; }
  .dark-mode .hmc-box, [data-theme="dark"] .hmc-box { background:#1e1e1e; color:#e0e0e0; }
  .dark-mode .hmc-row, [data-theme="dark"] .hmc-row { border-color:#333; }
  .dark-mode .hmc-good, [data-theme="dark"] .hmc-good { color:#7fd69b !important; } .dark-mode .hmc-bad, [data-theme="dark"] .hmc-bad { color:#ff9c8f !important; }
  @media (max-width:576px), (orientation:landscape) and (max-height:500px) and (pointer:coarse) {
    .lib-admin#libAdmin:not(.la-open) #libHmCfgBtn { display:none; } /* 폰: 다른 도구처럼 ⋯ 를 눌러 펼쳤을 때만 */
  }
</style>
<div class="hmc-modal" id="libHmCfg" role="dialog" aria-modal="true" aria-labelledby="libHmCfgT">
  <div class="hmc-box">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:4px;">
      <h3 id="libHmCfgT">📥 <?php echo __h('lib_hm_cfg_title'); ?></h3>
      <button type="button" class="btn btn-sm" id="libHmCfgX" aria-label="<?php echo __h('lib_hm_close'); ?>" style="font-size:1.2rem;line-height:1;padding:0 6px;">✕</button>
    </div>
    <div class="hmc-tabs" role="tablist"><button type="button" role="tab" id="hmcTabHm" class="on" aria-selected="true"><?php echo __h('lib_bk_tab_hm'); ?></button><button type="button" role="tab" id="hmcTabBk" aria-selected="false"><?php echo __h('lib_bk_tab_bk'); ?></button></div>
    <div id="hmcPaneHm" role="tabpanel" aria-labelledby="hmcTabHm">
    <div class="hmc-row"><label for="libHmOn" style="margin:0;flex:1;"><?php echo __h('lib_hm_cfg_on'); ?><small><?php echo __h('lib_hm_cfg_on_d'); ?></small></label><span class="hmc-sw"><input type="checkbox" id="libHmOn"><i></i></span></div>
    <div class="hmc-row"><label for="libHmAuto" style="margin:0;flex:1;"><?php echo __h('lib_hm_cfg_auto'); ?><small><?php echo __h('lib_hm_cfg_auto_d'); ?></small><small id="libHmWatch" hidden></small></label><span class="hmc-sw"><input type="checkbox" id="libHmAuto"><i></i></span></div>
    <div class="hmc-row"><div style="flex:1;min-width:0;"><?php echo __h('lib_hm_cfg_test'); ?><small id="libHmTestR"></small></div><button type="button" class="btn btn-sm btn-outline-secondary" id="libHmTest"><?php echo __h('lib_hm_cfg_test_btn'); ?></button></div>
    <div class="hmc-ca" id="libCaHm" hidden></div>
    <div class="hmc-row hmc-wrap"><div style="flex:1;min-width:0;"><?php echo __h('lib_hm_cfg_stat'); ?><small id="libHmStat">…</small><small id="libHmFail" hidden></small></div><button type="button" class="btn btn-sm btn-outline-secondary" id="libHmRetry"><?php echo __h('lib_hm_cfg_retry'); ?></button><small id="libHmChk" hidden></small></div>
    <div class="hmc-row"><div style="flex:1;min-width:0;"><?php echo __h('lib_hm_cfg_bulk'); ?><small id="libHmBulkR"><?php echo __h('lib_hm_cfg_bulk_d'); ?></small></div><button type="button" class="btn btn-sm btn-outline-primary" id="libHmBulk"><?php echo __h('lib_hm_cfg_all_btn'); ?></button></div>
    <div class="hmc-row"><div style="flex:1;min-width:0;"><?php echo __h('lib_hm_cfg_all'); ?><small><?php echo __h('lib_hm_cfg_all_d'); ?></small></div><button type="button" class="btn btn-sm btn-outline-secondary" id="libHmAll"><?php echo __h('lib_hm_cfg_all_btn'); ?></button></div>
    <div class="hmc-note"><?php echo __h('lib_hm_cfg_note'); ?></div>
    </div>
    <div id="hmcPaneBk" role="tabpanel" aria-labelledby="hmcTabBk" hidden>
    <div class="hmc-row"><label for="libBkEpub" style="margin:0;flex:1;"><?php echo __h('lib_bk_cfg_epub'); ?><small><?php echo __h('lib_bk_cfg_epub_d'); ?></small></label><span class="hmc-sw"><input type="checkbox" id="libBkEpub"><i></i></span></div>
    <div class="hmc-row hmc-sub"><div style="display:flex;align-items:center;justify-content:space-between;gap:10px;"><label for="libBkKakao" style="margin:0;flex:1;"><?php echo __h('lib_bk_cfg_kakao'); ?><small><?php echo __h('lib_bk_cfg_kakao_d'); ?></small></label><span class="hmc-sw"><input type="checkbox" id="libBkKakao"><i></i></span></div>
      <div class="hmc-key"><input type="password" class="form-control form-control-sm" id="libBkKey" maxlength="100" autocomplete="off" spellcheck="false" aria-label="<?php echo __h('lib_bk_key_ph'); ?>"><button type="button" class="btn btn-sm btn-outline-secondary" id="libBkTest"><?php echo __h('lib_hm_cfg_test_btn'); ?></button><button type="button" class="btn btn-sm btn-outline-danger" id="libBkKeyDel" hidden title="<?php echo __h('lib_bk_key_del'); ?>" aria-label="<?php echo __h('lib_bk_key_del'); ?>">✕</button></div>
      <small id="libBkTestR"></small><div class="hmc-ca" id="libCaBk" hidden></div></div>
    <div class="hmc-row"><label for="libBkAuto" style="margin:0;flex:1;"><?php echo __h('lib_hm_cfg_auto'); ?><small><?php echo __h('lib_bk_cfg_auto_d'); ?></small></label><span class="hmc-sw"><input type="checkbox" id="libBkAuto"><i></i></span></div>
    <div class="hmc-row"><div style="flex:1;min-width:0;"><?php echo __h('lib_hm_cfg_stat'); ?><small id="libBkStat">…</small></div><button type="button" class="btn btn-sm btn-outline-secondary" id="libBkRetry"><?php echo __h('lib_hm_cfg_retry'); ?></button></div>
    <div class="hmc-row"><div style="flex:1;min-width:0;"><?php echo __h('lib_hm_cfg_all'); ?><small><?php echo __h('lib_hm_cfg_all_d'); ?></small></div><button type="button" class="btn btn-sm btn-outline-secondary" id="libBkAll"><?php echo __h('lib_hm_cfg_all_btn'); ?></button></div>
    <div class="hmc-note"><?php echo __h('lib_bk_cfg_note'); ?></div>
    </div>
    <div class="hmc-foot"><span class="hmc-msg" id="libHmCfgMsg" role="status" aria-live="polite"></span>
      <button type="button" class="btn btn-sm btn-secondary" id="libHmCfgClose"><?php echo __h('lib_hm_close'); ?></button>
      <button type="button" class="btn btn-sm btn-primary" id="libHmCfgSave"><?php echo __h('lib_save'); ?></button></div>
  </div>
</div>
<script>
(function () {
  var M = document.getElementById('libHmCfg'), B = document.getElementById('libHmCfgBtn'); if (!M || !B) return;
  var CSRF = <?php echo json_encode($csrf_token); ?>;
  var T = <?php echo json_encode($__T, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
  var $ = function (id) { return document.getElementById(id); }, msg = $('libHmCfgMsg'), timer = 0, bulkOn = false, nudged = 0;
  function post(o) { var f = new FormData(); f.append('csrf_token', CSRF); Object.keys(o).forEach(function (k) { f.append(k, o[k]); });
    return fetch('library_api.php', { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
  // ★ (2026-12-18 10:41) 연결 확인 결과 뒤에 — 대신 쓴 인증서(Windows 저장소·myComix cacert.pem)
  // ★ (10:50, 펜닐 요청 '관리자 페이지는 헷갈림 — 연결 확인에 연계') 인증서 문제(오류이거나 대신 인증서로 붙음)면 그 자리에 인증서 칸을 펼침
  //   서버에서 실제로 읽은 값(php.ini 위치·curl.cainfo·openssl.cafile·myComix 인증서)과 이 서버에 맞춘 고치는 법 + [myComix 에 받기] [두 줄 복사]
  function caNote(R, r, box, to) {
    if (r && r.ok && (r.via === 'own' || r.via === 'win')) R.appendChild(document.createTextNode(' · ' + T['lib_ca_via_' + r.via]));
    if (r && ((!r.ok && r.ssl) || (r.ok && r.via))) caCheck(box, to); else box.hidden = true;
  }
  function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; }
  function caCheck(box, to, keep) {
    box.hidden = false; box.className = 'hmc-ca'; if (!keep) box.textContent = T.lib_ca_checking;
    post({ action: 'ca_check', to: to }).then(function (j) { if (j && j.success) caDraw(box, to, j, keep); }).catch(function () {});
  }
  function caDraw(box, to, j, keep) {
    if (j.state === 'ok' && !((j.cainfo.path && !j.cainfo.exists) || (j.cafile.path && !j.cafile.exists))) { box.hidden = true; return; }
    var win = j.os === 'Windows', own = j.own.path.replace(/\//g, win ? '\\' : '/'), lines = 'curl.cainfo = "' + own + '"\nopenssl.cafile = "' + own + '"';
    var pth = function (p) { return p.path === '' ? esc(T.lib_ca_empty) : '<code>' + esc(p.path) + '</code> ' + (p.exists ? '✓ ' + esc(T.lib_ca_have) : '✗ ' + esc(T.lib_ca_missing)); };
    var st = { ok: T.lib_ca_st_ok, alt: T.lib_ca_st_alt, bad: T.lib_ca_st_bad, net: T.lib_ca_st_net }[j.state] || T.lib_ca_st_bad;
    var m = { ok: T.lib_ca_msg_bad_cfg, alt: T.lib_ca_msg_alt, bad: T.lib_ca_msg_bad, net: T.lib_ca_msg_net }[j.state] || '';
    var rs = { apache2handler: T.lib_ca_restart_apache, 'fpm-fcgi': T.lib_ca_restart_fpm, 'cgi-fcgi': win ? T.lib_ca_restart_iis : T.lib_ca_restart_fpm }[j.sapi] || T.lib_ca_restart_other;
    var h = '<b class="t"><span>' + esc(T.lib_ca_title) + '</span><span>' + esc(st) + '</span></b><div>' + esc(m) + '</div>';
    if (j.state !== 'net') {
      h += '<div class="kv"><span>php.ini</span><span>' + (j.ini ? '<code>' + esc(j.ini) + '</code>' : '-') + '</span><span>curl.cainfo</span><span>' + pth(j.cainfo) + '</span><span>openssl.cafile</span><span>' + pth(j.cafile) + '</span>'
        + '<span>' + esc(T.lib_ca_own) + '</span><span>' + (j.own.exists ? '✓ ' + esc(T.lib_ca_own_n.replace('%d', j.own.n)) : esc(T.lib_ca_own_none)) + '</span></div>'
        + '<ol><li>' + esc((j.own.exists ? T.lib_ca_step1_have : T.lib_ca_step1).replace('%s', own)) + '</li><li>' + (j.ini ? esc(T.lib_ca_step2.replace('%s', j.ini)) : esc(T.lib_ca_step_noini)) + '<pre>' + esc(lines) + '</pre></li>'
        + '<li>' + esc(T.lib_ca_step3.replace('%s', rs)) + '</li></ol>'
        + '<div class="bt"><button type="button" class="btn btn-sm btn-primary" data-ca="get">' + esc(T.lib_ca_btn_get) + '</button><button type="button" class="btn btn-sm btn-outline-secondary" data-ca="copy">' + esc(T.lib_ca_btn_copy) + '</button><small data-ca="msg"></small></div>';
    }
    box.className = 'hmc-ca' + (j.state === 'alt' ? '' : ' bad'); box.innerHTML = h; box.hidden = false;
    var sm = box.querySelector('[data-ca="msg"]'); if (sm && typeof keep === 'string') sm.textContent = keep;
    var g = box.querySelector('[data-ca="get"]'), c = box.querySelector('[data-ca="copy"]');
    if (c) c.addEventListener('click', function () {
      var ok = function () { sm.textContent = T.lib_ca_copied; };
      if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(lines).then(ok, function () {});
      else { var a = document.createElement('textarea'); a.value = lines; document.body.appendChild(a); a.select(); try { document.execCommand('copy'); ok(); } catch (e) {} a.remove(); }
    });
    if (g) g.addEventListener('click', function () {
      g.disabled = true; sm.textContent = T.lib_ca_getting;
      post({ action: 'ca_get' }).then(function (r) {
        if (r && r.success && r.ok) caCheck(box, to, '✓ ' + T.lib_ca_got.replace('%d', r.n));
        else { g.disabled = false; sm.textContent = '✕ ' + T.lib_ca_get_fail + (r && r.err ? ' (' + r.err + ')' : ''); }
      }).catch(function () { g.disabled = false; sm.textContent = '✕ ' + T.lib_ca_get_fail; });
    });
  }
  function say(t, cls) { msg.textContent = t; msg.className = 'hmc-msg' + (cls ? ' ' + cls : ''); }
  function fmt(ts) { if (!ts) return ''; var d = new Date(ts * 1000), p = function (n) { return (n < 10 ? '0' : '') + n; }; return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + ' ' + p(d.getHours()) + ':' + p(d.getMinutes()); }
  // ★ (2026-12-19 10:28, 펜닐 요청 '확인 필요 — 알아서 안전하게') '확인 필요'(쪽수가 크게 달라 자동으로 넣지 않은 것) — [보기] → 쪽수 차이가 작은 것부터 10개씩: 작품 · 내 N쪽 / 히토미 N쪽 · 히토미 제목·번호
  //   고르고 [고른 것 넣기] = 받아 둔 정보 그대로 넣음(다시 받지 않음 · 뺀 항목·직접 정한 항목은 그대로). 고르지 않은 것은 그대로 '확인 필요'
  var CK = { open: false, off: 0, msg: '' };
  function chkDraw(n) {
    var B = $('libHmChk'); if (!B) return;
    B.hidden = !n; if (!n) { CK.open = false; return; }
    if (!CK.open) { B.innerHTML = '<b>' + esc(T.lib_hm_chk_lbl) + ' ' + n + '</b> <a data-ck="open">' + esc(T.lib_hm_chk_open) + '</a>'; return; }
    if (B.dataset.busy) return; B.dataset.busy = '1';
    post({ action: 'hm_checks', off: CK.off }).then(function (r) {
      delete B.dataset.busy; if (!r || !r.success) return;
      if (!r.items.length && CK.off > 0) { CK.off = Math.max(0, CK.off - 10); return chkDraw(n); }
      var h = '<b>' + esc(T.lib_hm_chk_lbl) + ' ' + r.total + '</b> <a data-ck="close">' + esc(T.lib_hm_fail_hide) + '</a><div>' + esc(T.lib_hm_chk_help) + '</div>';
      r.items.forEach(function (x) {
        h += '<label class="hc-it"><input type="checkbox" value="' + x.sid + '"><span><a href="series.php?sid=' + x.sid + '" target="_blank" rel="noopener">' + esc(x.name) + '</a> · <span class="hc-pg">' + esc(T.lib_hm_chk_pages.replace('%1', x.mine).replace('%2', x.theirs)) + '</span>'
          + (x.title && x.title !== x.name ? ' · ' + esc(x.title) : '') + ' · #' + (x.gid | 0) + (x.fgid && x.fgid !== x.gid ? ' (' + esc(T.lib_hm_chk_moved.replace('%d', x.fgid)) + ')' : '') + '</span></label>';
      });
      h += '<div class="hc-ft"><button type="button" class="btn btn-sm btn-outline-secondary" data-ck="all">' + esc(T.lib_hm_chk_all) + '</button><button type="button" class="btn btn-sm btn-primary" data-ck="apply">' + esc(T.lib_hm_chk_apply) + '</button><button type="button" class="btn btn-sm btn-outline-primary" data-ck="every">' + esc(T.lib_hm_chk_every.replace('%d', r.total)) + '</button>'
        + (CK.off > 0 ? '<button type="button" class="btn btn-sm btn-outline-secondary" data-ck="prev">‹</button>' : '') + '<span>' + (CK.off + 1) + '–' + (CK.off + r.items.length) + ' / ' + r.total + '</span>'
        + (CK.off + 10 < r.total ? '<button type="button" class="btn btn-sm btn-outline-secondary" data-ck="next">›</button>' : '') + '<span id="libHmChkMsg">' + esc(CK.msg || '') + '</span></div>';
      B.innerHTML = h; CK.msg = '';
    }).catch(function () { delete B.dataset.busy; });
  }
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('#libHmChk [data-ck]'); if (!a) return;
    var k = a.getAttribute('data-ck'), B = $('libHmChk'), n = 0;
    if (k === 'open') { CK.open = true; CK.off = 0; chkDraw(1); }
    else if (k === 'close') { CK.open = false; status(); }
    else if (k === 'next' || k === 'prev') { CK.off = Math.max(0, CK.off + (k === 'next' ? 10 : -10)); chkDraw(1); }
    else if (k === 'all') { var cs = B.querySelectorAll('input[type=checkbox]'), on = [].some.call(cs, function (c) { return !c.checked; }); [].forEach.call(cs, function (c) { c.checked = on; }); }
    else if (k === 'every') { // ★ (2026-12-19 11:11, 펜닐 요청 '일괄로 넣기') 확인 필요 전체 넣기 — 묻고 나서, 500개씩 끝까지
      var m0 = $('libHmChkMsg'), tot = 0;
      if (!confirm(T.lib_hm_chk_every_q)) return;
      a.disabled = true; B.dataset.busy = '1';
      (function step() {
        var f0 = new FormData(); f0.append('csrf_token', CSRF); f0.append('action', 'hm_check_apply'); f0.append('all', '1');
        fetch('library_api.php', { method: 'POST', body: f0, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
          if (!r || !r.success) { a.disabled = false; delete B.dataset.busy; m0.textContent = T.lib_save_failed; return; }
          tot += r.n | 0; m0.textContent = T.lib_hm_chk_going.replace('%1', tot).replace('%2', r.left | 0);
          if ((r.n | 0) > 0 && (r.left | 0) > 0) return step(); // 넣은 게 없으면(다른 곳에서 바뀜) 멈춤 — 끝없이 돌지 않게
          a.disabled = false; delete B.dataset.busy; CK.off = 0; CK.msg = '✓ ' + T.lib_hm_chk_done.replace('%d', tot); say(CK.msg, 'hmc-good'); status(); // 다 넣으면 목록이 사라지므로 창 아래에도 알림
        }).catch(function () { a.disabled = false; delete B.dataset.busy; m0.textContent = T.lib_save_failed; });
      })();
    }
    else if (k === 'apply') {
      var f = new FormData(); f.append('csrf_token', CSRF); f.append('action', 'hm_check_apply');
      [].forEach.call(B.querySelectorAll('input[type=checkbox]:checked'), function (c) { f.append('sids[]', c.value); n++; });
      var m = $('libHmChkMsg'); if (!n) { m.textContent = T.lib_hm_chk_none; return; }
      a.disabled = true; m.textContent = T.lib_saving;
      fetch('library_api.php', { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
        a.disabled = false; if (!r || !r.success) { m.textContent = T.lib_save_failed; return; }
        [].forEach.call(B.querySelectorAll('input:checked'), function (c) { c.checked = false; }); // 넣은 것은 목록에서 빠지게 다시 그림
        CK.msg = '✓ ' + T.lib_hm_chk_done.replace('%d', r.n); status();
      }).catch(function () { a.disabled = false; m.textContent = T.lib_save_failed; });
    }
  });
  function status() {
    return post({ action: 'hm_status' }).then(function (r) {
      if (!r || !r.success) return;
      var s = r.stats, c = r.cfg;
      if (!M.dataset.loaded) { $('libHmOn').checked = !!c.on; $('libHmAuto').checked = !!c.auto; M.dataset.loaded = '1'; }
      // ★ (2026-12-19 11:24, 펜닐 요청 '진행 상황 아무나 봐도 헷갈리지 않게 · 못 찾은 건 목록 말고 작품 상세에 이유')
      //   윗줄 = 가져온 것(전체·오늘)·대기·마지막 성공 / 아랫줄 = 못 가져옴(히토미에 없음·번호 없음·실패와 이유) + 뜻 한 줄. 작품마다 이유는 작품 화면에(목록 없음)
      var t = T.lib_hm_stat2.replace('%1', (s.ok | 0).toLocaleString()).replace('%2', (s.today | 0).toLocaleString()).replace('%3', ((s.wait | 0) + (c.auto ? (s['new'] | 0) : 0)).toLocaleString());
      if (s.net && (Date.now() / 1000 - s.net) < 1800) t += ' · ' + T.lib_hm_net_rest + (s.net_msg ? ' (' + s.net_msg + ')' : '');
      t += ' · ' + (s.last_ok ? T.lib_hm_last_ok.replace('%s', fmt(s.last_ok)) : T.lib_hm_never);
      $('libHmStat').textContent = t;
      if (!CK.open || !$('libHmChk').querySelector('input:checked')) chkDraw(s.check | 0); // 고르는 중에는 5초마다 다시 그리지 않음
      var F = $('libHmFail'), by = ((r.fails || {}).by || []).filter(function (x) { return x.e !== 'HTTP 404'; }), ps = [];
      if (s.gone | 0) ps.push(esc(T.lib_hm_gone_lbl) + ' ' + (s.gone | 0).toLocaleString());
      if (s.noid | 0) ps.push(esc(T.lib_hm_noid_lbl) + ' ' + (s.noid | 0).toLocaleString());
      if (s.fail | 0) ps.push(esc(T.lib_hm_fail_lbl) + ' ' + (s.fail | 0).toLocaleString() + (by.length ? ' (' + by.map(function (x) { return esc(x.e) + ' ' + x.n; }).join(' · ') + ')' : ''));
      if (F) { F.hidden = !ps.length; F.innerHTML = ps.length ? '<b>' + esc(T.lib_hm_miss) + '</b> ' + ps.join(' · ') + '<span class="hmc-why">' + esc(T.lib_hm_miss_help) + '</span>' : ''; }
      $('libHmRetry').hidden = !(s.fail | 0); // 실패가 있을 때만(없으면 눌러도 할 일이 없어 헷갈렸음)
      // ★ (2026-12-19 01:46, 펜닐 요청 — 이미지 2 방식) 자동 줄 아래: 서버가 N분마다 확인 · 마지막 (자동이 켜져 있을 때만)
      var W = $('libHmWatch'); if (W) { W.hidden = !c.auto; W.textContent = '☑ ' + T.lib_hm_watch_line.replace('%1', s.watch_min || 10).replace('%2', s.watch_chk ? fmt(s.watch_chk) : T.lib_hm_watch_none); }
      // ★ (2026-12-17 18:11) 끝까지 받기 — 남은 수 = 대기 + 아직 대기열에 안 든 새 작품, 남은 시간은 0.5초에 하나로 어림
      var b = r.bulk || {}, BR = $('libHmBulkR'), BB = $('libHmBulk'), left = (s.wait | 0) + (s['new'] | 0);
      bulkOn = !!b.on;
      BB.textContent = bulkOn ? T.lib_hm_bulk_stop : T.lib_hm_cfg_all_btn;
      BB.className = 'btn btn-sm ' + (bulkOn ? 'btn-outline-danger' : 'btn-outline-primary');
      var rest = s.net && (Date.now() / 1000 - s.net) < 1800;
      if (bulkOn) {
        var m = Math.ceil(left / 120), eta = m >= 60 ? T.lib_hm_hour.replace('%1', Math.floor(m / 60)).replace('%2', m % 60) : T.lib_hm_min.replace('%d', Math.max(1, m));
        BR.textContent = b.live || rest ? T.lib_hm_bulk_run.replace('%1', (b.n | 0).toLocaleString()).replace('%2', left.toLocaleString()).replace('%3', eta) : T.lib_hm_bulk_resume;
        // 켜져 있는데 도는 게 없으면(서버 재시작·자기 호출이 막힌 서버 등) 창이 열린 동안 1분에 한 번 깨움
        if (!b.live && !rest && Date.now() - nudged > 60000) { nudged = Date.now(); post({ action: 'hm_bulk', on: '1' }).catch(function () {}); }
      } else if (b.stop && c.auto) BR.textContent = T.lib_hm_bulk_held; // ★ (2026-12-17 18:48) 멈춰 둠 — 자동은 몇 개씩만
      else BR.textContent = b.end && b.n ? T.lib_hm_bulk_done.replace('%1', (b.n | 0).toLocaleString()).replace('%2', fmt(b.end)) : T.lib_hm_cfg_bulk_d;
      BR.className = bulkOn ? 'hmc-good' : '';
    }).catch(function () {});
  }
  // ★ (2026-12-17 13:18) 일반 책·소설 탭
  var keyDel = false;
  function bkStatus() {
    return post({ action: 'bk_status' }).then(function (r) {
      if (!r || !r.success) return;
      var s = r.stats, c = r.cfg;
      if (!M.dataset.bkLoaded) { $('libBkEpub').checked = !!c.epub; $('libBkKakao').checked = !!c.kakao; $('libBkAuto').checked = !!c.auto; M.dataset.bkLoaded = '1'; }
      $('libBkKey').placeholder = c.key_mask ? T.lib_bk_key_set.replace('%s', c.key_mask) : T.lib_bk_key_ph;
      $('libBkKeyDel').hidden = !c.key_mask || keyDel;
      var t = T.lib_bk_stat_line.replace('%1', (s.wait | 0) + (c.auto ? (s['new'] | 0) : 0)).replace('%2', s.today | 0).replace('%3', s.ok | 0).replace('%4', s.pick | 0).replace('%5', (s.none | 0) + (s.fail | 0));
      if (s.key_bad) t += ' · ' + T.lib_bk_key_bad_now;
      else if (s.net && (Date.now() / 1000 - s.net) < (s.net_msg === 'quota' ? 3600 : 1800)) t += ' · ' + (s.net_msg === 'quota' ? T.lib_bk_quota_rest : T.lib_hm_net_rest + (s.net_msg ? ' (' + s.net_msg + ')' : ''));
      t += ' · ' + (s.last_ok ? T.lib_hm_last_ok.replace('%s', fmt(s.last_ok)) : T.lib_hm_never);
      $('libBkStat').textContent = t;
    }).catch(function () {});
  }
  function tab(w) {
    $('hmcPaneHm').hidden = w !== 'hm'; $('hmcPaneBk').hidden = w !== 'bk';
    $('hmcTabHm').className = w === 'hm' ? 'on' : ''; $('hmcTabBk').className = w === 'bk' ? 'on' : '';
    $('hmcTabHm').setAttribute('aria-selected', w === 'hm' ? 'true' : 'false'); $('hmcTabBk').setAttribute('aria-selected', w === 'bk' ? 'true' : 'false');
  }
  $('hmcTabHm').addEventListener('click', function () { tab('hm'); });
  $('hmcTabBk').addEventListener('click', function () { tab('bk'); });
  $('libBkKeyDel').addEventListener('click', function () { keyDel = true; this.hidden = true; $('libBkKey').value = ''; $('libBkKey').placeholder = T.lib_bk_key_ph; });
  $('libBkTest').addEventListener('click', function () {
    var R = $('libBkTestR'), me = this; R.className = ''; R.textContent = T.lib_hm_testing; me.disabled = true;
    post({ action: 'bk_test', key: $('libBkKey').value.trim() }).then(function (r) {
      me.disabled = false;
      if (r && r.success && r.ok) { R.className = 'hmc-good'; R.textContent = '✔ ' + T.lib_bk_test_ok.replace('%s', ((r.ms | 0) / 1000).toFixed(1)); bkStatus(); }
      else { R.className = 'hmc-bad'; R.textContent = '✕ ' + ((r && r.error) || T.lib_hm_test_fail) + (r && r.detail ? ' — ' + r.detail : ''); }
      caNote(R, r, $('libCaBk'), 'bk');
    }).catch(function () { me.disabled = false; R.className = 'hmc-bad'; R.textContent = '✕ ' + T.lib_hm_test_fail; });
  });
  function bkQueue(action) {
    say(T.lib_saving);
    post({ action: action }).then(function (r) { if (r && r.success) { say(T.lib_hm_queued.replace('%d', r.queued | 0), 'hmc-good'); setTimeout(bkStatus, 1500); } else say((r && r.error) || T.lib_save_failed, 'hmc-bad'); })
      .catch(function () { say(T.lib_save_failed, 'hmc-bad'); });
  }
  $('libBkRetry').addEventListener('click', function () { bkQueue('bk_retry'); });
  $('libBkAll').addEventListener('click', function () { bkQueue('bk_refetch'); });
  function both() { status(); bkStatus(); }
  function open() { M.classList.add('open'); document.body.style.overflow = 'hidden'; say(''); both(); clearInterval(timer); timer = setInterval(both, 5000); }
  function close() { M.classList.remove('open'); document.body.style.overflow = ''; clearInterval(timer); }
  B.addEventListener('click', open);
  $('libHmCfgX').addEventListener('click', close); $('libHmCfgClose').addEventListener('click', close);
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && M.classList.contains('open')) close(); });
  $('libHmCfgSave').addEventListener('click', function () {
    say(T.lib_saving);
    // ★ (2026-12-17 13:18) 두 탭 모두 저장(히토미 → 책) — 하나라도 실패하면 그 오류를 보여 줌
    post({ action: 'hm_cfg', on: $('libHmOn').checked ? '1' : '0', auto: $('libHmAuto').checked ? '1' : '0' })
      .then(function (r) {
        if (!r || !r.success) throw r;
        return post({ action: 'bk_cfg', epub: $('libBkEpub').checked ? '1' : '0', kakao: $('libBkKakao').checked ? '1' : '0', auto: $('libBkAuto').checked ? '1' : '0', key: $('libBkKey').value.trim(), key_clear: keyDel ? '1' : '' });
      })
      .then(function (r) {
        if (!r || !r.success) throw r;
        keyDel = false; $('libBkKey').value = ''; say('✔ ' + T.lib_hm_saved, 'hmc-good'); both();
      })
      .catch(function (r) { say((r && r.error) || T.lib_save_failed, 'hmc-bad'); });
  });
  $('libHmTest').addEventListener('click', function () {
    var R = $('libHmTestR'); R.className = ''; R.textContent = T.lib_hm_testing; this.disabled = true; var me = this;
    post({ action: 'hm_test' }).then(function (r) {
      me.disabled = false;
      if (r && r.success && r.ok) { R.className = 'hmc-good'; R.textContent = '✔ ' + T.lib_hm_test_ok.replace('%s', ((r.ms | 0) / 1000).toFixed(1)) + ' (#' + (r.gid | 0) + ', ' + fmt(Date.now() / 1000 | 0) + ')'; status(); }
      else { R.className = 'hmc-bad'; R.textContent = '✕ ' + ((r && r.error) || T.lib_hm_test_fail) + (r && r.detail ? ' — ' + r.detail : ''); }
      caNote(R, r, $('libCaHm'), 'hm');
    }).catch(function () { me.disabled = false; R.className = 'hmc-bad'; R.textContent = '✕ ' + T.lib_hm_test_fail; });
  });
  function queue(action) {
    say(T.lib_saving);
    post({ action: action }).then(function (r) { if (r && r.success) { say(T.lib_hm_queued.replace('%d', r.queued | 0), 'hmc-good'); setTimeout(status, 1500); } else say((r && r.error) || T.lib_save_failed, 'hmc-bad'); })
      .catch(function () { say(T.lib_save_failed, 'hmc-bad'); });
  }
  $('libHmRetry').addEventListener('click', function () { queue('hm_retry'); });
  $('libHmAll').addEventListener('click', function () { queue('hm_refetch'); });
  $('libHmBulk').addEventListener('click', function () {
    var me = this; me.disabled = true; nudged = Date.now();
    post({ action: 'hm_bulk', on: bulkOn ? '0' : '1' }).then(function (r) { me.disabled = false; if (!r || !r.success) say((r && r.error) || T.lib_save_failed, 'hmc-bad'); setTimeout(status, 800); })
      .catch(function () { me.disabled = false; say(T.lib_save_failed, 'hmc-bad'); });
  });
})();
</script>
