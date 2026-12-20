<?php
/**
 * 작품 정보(라이브러리) 자동 스캔 확인 — ★ (2026-10-30) 신규
 *
 * 로그인한 사람이 홈·작품 탐색·작품 상세 화면을 열면(mc_lib_auto_tick_script 가 필요할 때만 넣음) POST 로 한 번 호출
 *   - 업로드·삭제 뒤 15초 조용해졌거나, 마지막 스캔 뒤 설정한 시간이 지났으면 → 응답을 먼저 보내고 서버에서 빠른 스캔
 *   - 멈춘 스캔(서버 재시작·시간 제한 등으로 끊김)이 있으면 → 이어서 진행
 *   - 아직이면 {next: 몇 초 뒤 다시 확인} 만 돌려줌
 * 입력은 bidx 하나뿐이고, 할 일은 서버가 정함(정해진 조건일 때만, 동시에 하나만) — 다른 효과 없음
 */
define('MC_NO_ACTIVITY_TOUCH', true); // ★ 백그라운드 요청 — 자동 로그아웃용 활동 기록을 건드리지 않음(init.php)
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/library.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_SESSION['user_id'])) {
    http_response_code(403);
    echo json_encode(['run' => '', 'next' => 0]);
    exit;
}
$bidx = (int)($_POST['bidx'] ?? 0);
if (!mc_lib_available() || !mc_lib_db_exists() || !mc_lib_base($bidx) || !mc_lib_db()) {
    echo json_encode(['run' => '', 'next' => 0]);
    exit;
}
try { mc_lib_watch_bidx(mc_lib_db(), $bidx); } catch (\Throwable $e) {} // ★ (2026-12-18 08:31) 지킴이가 지켜볼 서재
try {
    $d = mc_lib_auto_due($bidx);
} catch (\Throwable $e) {
    error_log('[library_auto] ' . $e->getMessage());
    echo json_encode(['run' => '', 'next' => 0]);
    exit;
}
// ★ (2026-12-17 11:17, 펜닐 요청) 스캔할 일이 없으면 히토미 작품 정보 자동 가져오기 한 차례(새 작품만, 몇 개씩) — 남았으면 40초 뒤 다시 확인
if ($d['run'] === '') {
    $hm = false;
    try { require_once __DIR__ . '/library_hitomi.php'; $hm = mc_hm_due(mc_lib_db()); } catch (\Throwable $e) { error_log('[library_auto] hm: ' . $e->getMessage()); }
    // ★ (2026-12-17 13:18) 히토미 할 일이 없으면 일반 책·소설 정보(EPUB 안 정보·카카오 책) 한 차례
    $bk = false;
    if (!$hm) { try { require_once __DIR__ . '/library_book.php'; $bk = mc_bk_due(mc_lib_db()); } catch (\Throwable $e) { error_log('[library_auto] bk: ' . $e->getMessage()); } }
    if (!$hm && !$bk) {
        // ★ (2026-12-17 17:23) 다른 요청이 히토미·책 정보를 가져오는 중이면 20초 뒤 다시(전에는 여기서 이어 확인이 끊겼음)
        if ($d['next'] <= 0 && !(function_exists('mc_hm_bulk_get') && mc_hm_bulk_get(mc_lib_db())['on'])) { // 끝까지 받기가 도는 중이면 맡기고 끝냄
            $now = time();
            foreach (['hm_lock', 'bk_lock'] as $lk) { if ($now - (int)substr(mc_lib_meta_get(mc_lib_db(), $lk, ''), 17) < 90) { $d = ['run' => 'wait', 'next' => 20]; break; } }
        }
        // ★ (2026-12-18 08:31, 펜닐 요청 '자동으로 다 되게') 할 일은 없어도 지킴이가 없으면 — 응답은 그대로 먼저 보내고 이 요청이 지킴이가 됨
        try { $w = mc_lib_db(); if (!mc_lib_watch_live($w) && mc_lib_watch_want($w)) { mc_lib_detach_json($d); mc_lib_watch(); exit; } } catch (\Throwable $e) { error_log('[library_auto] watch: ' . $e->getMessage()); }
        echo json_encode($d); exit;
    }
    mc_lib_detach_json(['run' => $hm ? 'hm' : 'bk', 'next' => 30]); // ★ (2026-12-17 17:23) 40 → 30초
    if ($hm) {
        try {
            // ★ (2026-12-17 18:11) 끝까지 받기가 켜져 있는데 끊겨 있으면(서버 재시작 등) 여기서 이어 감
            // ★ (2026-12-17 18:48, 펜닐 요청 '자동으로도') '새 작품 자동'이 켜져 있으면 받을 게 있을 때 끝까지 받기로 시작(관리자가 [멈춤]해 둔 동안은 예전처럼 몇 개씩)
            $b = mc_hm_bulk_get(mc_lib_db());
            if (!$b['on'] && !$b['stop'] && mc_hm_cfg(mc_lib_db())['auto']) { mc_hm_bulk_on(mc_lib_db(), true); $b['on'] = true; }
            if ($b['on']) mc_hm_bulk_run(mc_lib_db()); // ★ (2026-12-17 19:25) 끝까지(FileStation 과 같은 방식)
            else mc_hm_auto_step(mc_lib_db());
        } catch (\Throwable $e) { error_log('[library_auto] hm: ' . $e->getMessage()); }
    }
    else { try { mc_bk_auto_step(mc_lib_db()); } catch (\Throwable $e) { error_log('[library_auto] bk: ' . $e->getMessage()); } }
    mc_lib_watch(); // ★ (2026-12-18 08:31) 일을 마친 뒤 지킴이가 없으면 이어서 지킴이가 됨(있으면 바로 끝)
    exit;
}
// ★ (2026-12-17 17:23) 스캔 뒤에도 히토미·책 정보 가져올 게 남았으면 30초 뒤 다시 확인(전에는 스캔 차례가 오면 그 화면에서는 끊겼음)
$more = false;
try { require_once __DIR__ . '/library_hitomi.php'; $more = mc_hm_due(mc_lib_db()); } catch (\Throwable $e) {}
if (!$more) { try { require_once __DIR__ . '/library_book.php'; $more = mc_bk_due(mc_lib_db()); } catch (\Throwable $e) {} }
mc_lib_detach_json(['run' => $d['run'], 'next' => $more ? 30 : 0]);
mc_lib_scan_run($bidx, $d['run'], 'auto');
mc_lib_watch(); // ★ (2026-12-18 08:31) 스캔 뒤 지킴이가 없으면 이어서 지킴이가 됨(있으면 바로 끝)
exit;
