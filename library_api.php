<?php
/**
 * myComix 라이브러리 편집 API — 관리자 전용, POST + CSRF 토큰 필수, JSON 응답
 * ★ (2026-10-29) 신규
 *
 * action:
 *   save_series  sid, name, status, description, authors, groups(★ 2026-11-02 그룹), genres, tags   (쉼표 구분)
 *   set_volume   vid, vol_no, vol_label
 *   move_volumes vids[] , series_name, bidx                      (선택한 권을 다른/새 시리즈로)
 *   bulk_assign  files[](encode_url), bidx, series_name?, authors?, groups?, genres?, tags?   (목록 화면 일괄 편집 — 추가 방식)
 *   scan_step    bidx, restart(0|1), mode(quick|full), token     (스캔 — 빠른 스캔/전체 다시, 이어서는 token)
 *   scan_stop    bidx, token                                      (스캔 중지)
 *   scan_start   bidx, mode(quick|full)                           (★ 2026-10-30 서버에서 끝까지 진행 — 응답을 먼저 보냄)
 *   scan_status  bidx                                             (진행 상황)
 *   scan_cancel  bidx                                             (중지 요청)
 *   auto_set     on(0|1), min(5|10|30|60|180|360|1440)            (자동 스캔 설정)
 *   suggest      bidx                                             (편집 창 자동완성 목록)
 *   find_volumes sid, q                                           (★ 2026-11-06 이 시리즈에 넣을 책 찾기)
 *   add_volumes / detach_volumes / auto_volumes  sid, vids[]      (★ 2026-11-06 가져오기 · 빼기 · 자동 판단으로 되돌리기)
 *   order_copies sid, vids[]                                       (★ fix64 같은 권 사본 순서 — 앞에서부터 1,2,3…, 맨 앞이 대표)
 *   ★ (2026-12-17 11:17) 히토미 작품 정보(library_hitomi.php)
 *   hm_lookup    sid, q?(번호·주소 — 없으면 파일 이름 끝 번호)        (받아서 보여 주기만)
 *   hm_apply     sid, gid, fields[](jtitle·artist·group·parody·character·lang·tag)  (다시 받아 고른 항목만 적용)
 *   hm_status / hm_cfg(on, auto) / hm_test / hm_retry / hm_refetch / hm_bulk(on)   (설정 창)
 *   hm_checks(off) / hm_check_apply(sids[] 또는 all=1 = 전체, 500개씩·남은 수 left)   (★ 2026-12-19 10:36 '확인 필요' 목록 10개씩 / 고른 것 넣기 — 확인 필요 상태만, 최대 200개)
 *   ★ (2026-12-17 13:18) 일반 책·소설 정보(library_book.php — EPUB 안 정보·카카오 책)
 *   bk_lookup    sid, q?(제목·ISBN), a?(작가)                          (후보 찾기 — 후보는 서버에 보관)
 *   bk_apply     sid, k(후보 번호), fields[](author·ill·trl·pub·date·isbn·desc·cover)  (보관한 후보로 적용)
 *   bk_status / bk_cfg(epub, kakao, auto, key?, key_clear?) / bk_test(key?) / bk_retry / bk_refetch   (설정 창)
 */

// ★ (2026-10-30) 스캔 진행 상황 읽기(2초마다 자동)는 사람이 한 활동이 아님 → 자동 로그아웃용 활동 기록을 건드리지 않음(init.php)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'scan_status' && !defined('MC_NO_ACTIVITY_TOUCH')) define('MC_NO_ACTIVITY_TOUCH', true);
require_once __DIR__ . "/bootstrap.php";
require_once __DIR__ . "/library.php";
require_once __DIR__ . "/library_hitomi.php"; // ★ (2026-12-17 11:17) 히토미 작품 정보 가져오기(hm_* 동작)
require_once __DIR__ . "/library_book.php";   // ★ (2026-12-17 13:18) 일반 책·소설 정보 가져오기(bk_* 동작)

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function lib_api_out($arr, $code = 200) {
    http_response_code($code);
    echo json_encode($arr, JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') lib_api_out(['success' => false, 'error' => 'POST only'], 405);
if (empty($_SESSION['user_id']) || !mc_lib_is_admin()) lib_api_out(['success' => false, 'error' => __('err_permission_denied')], 403);
if (!verify_csrf_token($_POST['csrf_token'] ?? '')) lib_api_out(['success' => false, 'error' => __('api_csrf_error')], 403);
// ★ (2026-11-02 09:14) 글자 칸은 문자열만(배열이면 'Array' 로 저장될 수 있었음) — 목록 칸(vids·files)은 그대로
foreach ($_POST as $_pk => $_pv) {
    if (is_array($_pv) && !in_array($_pk, ['vids', 'files', 'fields', 'sids'], true)) $_POST[$_pk] = ''; // ★ (2026-12-17) fields = 히토미·책 적용 항목 · ★ (2026-12-19 10:28) sids = 확인 필요 골라 넣기(작품 번호 — 숫자로만 씀)
}

$db = mc_lib_db();
if (!$db) lib_api_out(['success' => false, 'error' => __('lib_no_sqlite')], 500);

$action = (string)($_POST['action'] ?? '');
$allowed_status = ['', 'ongoing', 'completed', 'hiatus'];

try {
    switch ($action) {
        case 'save_series': {
            $sid = (int)($_POST['sid'] ?? 0);
            $st = $db->prepare('SELECT id, status, description FROM series WHERE id=?');
            $st->execute([$sid]);
            $found = $st->fetch();
            $st->closeCursor(); // ★ (2026-10-30) 열어 둔 읽기 커서가 아래 쓰기를 스캔 중 실패하게 하던 것 — 바로 닫음
            if (!$found) lib_api_out(['success' => false, 'error' => 'not found'], 404);
            $status = (string)($_POST['status'] ?? '');
            if (!in_array($status, $allowed_status, true)) $status = '';
            $desc = mc_lib_nfc(str_replace("\r\n", "\n", (string)($_POST['description'] ?? '')));
            if (mb_strlen($desc, 'UTF-8') > 5000) $desc = mb_substr($desc, 0, 5000, 'UTF-8');
            mc_lib_begin_write($db); // ★ (2026-10-30) 쓰기 권한을 먼저 잡고 시작(스캔 중 편집이 실패하지 않게)
            // ★ (2026-10-30) 상태·설명의 '직접 입력' 표시(manual 4)는 이름 바꾸기(합치기 여부)를 본 뒤에 붙임
            //   — 합쳐질 때 이번에 실제로 바꾼 상태·설명만 대상 작품에 쓰고, 안 바꿨으면 대상 작품의 기존 값을 그대로 둠
            $info_changed = ($status !== (string)$found['status']) || ($desc !== (string)$found['description']);
            $db->prepare('UPDATE series SET status=?, description=?, updated_at=? WHERE id=?')->execute([$status, $desc, time(), $sid]);
            // ★ (2026-10-30) 작가·장르·태그도 바꾼 종류만 먼저 저장 — 이름만 바꿔 다른 작품과 합칠 때 대상 작품의 자동 작가 계산·ComicInfo 반영이 꺼지지 않게
            $cur_terms = mc_lib_series_terms($db, $sid);
            $norm = function (array $a) { $a = array_map(function ($x) { return mb_strtolower(trim((string)$x), 'UTF-8'); }, $a); $a = array_values(array_unique(array_filter($a, 'strlen'))); sort($a); return $a; };
            $unchanged = [];
            foreach (['authors' => 'author', 'groups' => 'group', 'genres' => 'genre', 'tags' => 'tag'] as $field => $kind) { // ★ (2026-11-02 01:53) 그룹
                if (!isset($_POST[$field])) continue;
                $new_list = mc_lib_split_terms($_POST[$field]);
                $old_list = array_map(function ($r) { return (string)$r['name']; }, $cur_terms[$kind] ?? []);
                if ($norm($new_list) === $norm($old_list)) { $unchanged[$kind] = $new_list; continue; }
                mc_lib_set_terms($db, $sid, $kind, $new_list, 'replace');
            }
            $final = $sid;
            $name = trim((string)($_POST['name'] ?? ''));
            $st = $db->prepare('SELECT name FROM series WHERE id=?'); $st->execute([$sid]); $__oldName = (string)$st->fetchColumn(); $st->closeCursor();
            if ($name !== '') $final = mc_lib_rename_series($db, $sid, $name);
            // ★ (2026-12-19 02:42, 펜닐 요청 — 시안 2) 이름 칸을 안 고쳤으면 작품 이름을 1권(대표 사본) 이름으로 — 이름이 이 작품의 어느 책 이름과 같을 때만(library.php)
            if ($final === $sid && ($name === '' || $name === $__oldName)) mc_lib_follow_first_name($db, $sid);
            if ($final === $sid) {
                $db->prepare('UPDATE series SET manual=(manual|4) WHERE id=?')->execute([$sid]); // 전과 같음
                foreach ($unchanged as $kind => $list) mc_lib_set_terms($db, $sid, $kind, $list, 'replace'); // 합치지 않으면 전처럼 모두 저장
            } elseif ($info_changed) {
                $db->prepare('UPDATE series SET status=?, description=?, manual=(manual|4), updated_at=? WHERE id=?')->execute([$status, $desc, time(), $final]);
            }
            $db->commit();
            lib_api_out(['success' => true, 'sid' => $final, 'merged' => $final !== $sid]);
        }
        case 'set_volume': {
            $vid = (int)($_POST['vid'] ?? 0);
            // ★ (2026-12-19 13:17, 펜닐 요청 '기타 권도 중복으로') join = 이 책을 그 기타 권(번호 없이 이름만 정한 권)의 중복으로 — 같은 작품의 책이어야 하고, 그 권의 이름·묶음 키를 그대로
            $jv = (int)($_POST['join'] ?? 0);
            if ($jv > 0) {
                $st = $db->prepare('SELECT a.vol_no, a.vol_label, a.dkey FROM volumes a JOIN volumes b ON b.id=? AND b.series_id=a.series_id WHERE a.id=? AND a.id<>b.id');
                $st->execute([$vid, $jv]); $jr = $st->fetch(); $st->closeCursor();
                if (!$jr || $jr['vol_no'] !== null || trim((string)$jr['vol_label']) === '' || strncmp((string)$jr['dkey'], 'L|', 2) !== 0) lib_api_out(['success' => false, 'error' => 'invalid'], 400);
                $db->prepare('UPDATE volumes SET vol_no=NULL, vol_label=?, manual=1, dkey=?, corder=0 WHERE id=?')->execute([(string)$jr['vol_label'], (string)$jr['dkey'], $vid]);
                lib_api_out(['success' => true]);
            }
            $vno = trim((string)($_POST['vol_no'] ?? ''));
            $vno = ($vno === '' || !is_numeric($vno)) ? null : max(0, min(99999, (float)$vno));
            $label = mc_lib_clean(mc_lib_nfc((string)($_POST['vol_label'] ?? '')));
            if (mb_strlen($label, 'UTF-8') > 40) $label = mb_substr($label, 0, 40, 'UTF-8');
            // ★ (2026-10-29) 같은 책 묶음 키(dkey)도 새 권 번호로
            $st = $db->prepare('SELECT subtitle, filename FROM volumes WHERE id=?'); // ★ (2026-12-19 13:00, 펜닐 요청 '권수를 기타로 선택') filename — 이름만 정한 권('기타')은 책마다 따로 묶음
            $st->execute([$vid]);
            $_vr = $st->fetch() ?: ['subtitle' => '', 'filename' => ''];
            $subt = (string)$_vr['subtitle'];
            $st->closeCursor(); // ★ (2026-10-30) 바로 닫음(위와 같은 이유)
            $db->prepare('UPDATE volumes SET vol_no=?, vol_label=?, manual=1, dkey=?, corder=0 WHERE id=?')->execute([$vno, $label, mc_lib_dup_key(['vol_no' => $vno, 'vol_label' => $label, 'subtitle' => $subt, 'filename' => (string)$_vr['filename']]), $vid]);
            lib_api_out(['success' => true]);
        }
        // ★ (2026-11-06 07:20) 손으로 묶기 — 편집 창 '도서 목록'에서 찾아 넣기·빼기·자동으로 되돌리기(펜닐 요청)
        case 'find_volumes': {
            $sid = (int)($_POST['sid'] ?? 0);
            $st = $db->prepare('SELECT bidx FROM series WHERE id=?'); $st->execute([$sid]); $b = $st->fetchColumn(); $st->closeCursor();
            if ($b === false) lib_api_out(['success' => false, 'error' => 'not found'], 404);
            $q = (string)($_POST['q'] ?? '');
            if (mb_strlen(trim($q), 'UTF-8') < 1) lib_api_out(['success' => true, 'items' => []]);
            if (mb_strlen($q, 'UTF-8') > 100) $q = mb_substr($q, 0, 100, 'UTF-8');
            lib_api_out(['success' => true, 'items' => mc_lib_find_volumes($db, (int)$b, $sid, $q, 80)]);
        }
        // ★ (2026-12-19 03:20, 펜닐 요청 — 시안 1) 작품 대표 권 — 이 작품의 책이어야 함(0 = 정하지 않음 → 1권)
        case 'set_rep': {
            $sid = (int)($_POST['sid'] ?? 0); $vid = max(0, (int)($_POST['vid'] ?? 0));
            if ($sid <= 0) lib_api_out(['success' => false, 'error' => 'invalid'], 400);
            if ($vid > 0) { $st = $db->prepare('SELECT 1 FROM volumes WHERE id=? AND series_id=? AND missing=0'); $st->execute([$vid, $sid]); $okv = (bool)$st->fetchColumn(); $st->closeCursor(); if (!$okv) lib_api_out(['success' => false, 'error' => 'invalid'], 400); }
            mc_lib_begin_write($db);
            $db->prepare('UPDATE series SET rep_vid=?, updated_at=? WHERE id=?')->execute([$vid, time(), $sid]);
            $db->commit();
            lib_api_out(['success' => true]);
        }
        // ★ fix64 같은 권 사본 순서(편집 창 ↑↓) — 이 시리즈의 책만, 받은 차례대로 corder 1,2,3…
        case 'order_copies': {
            $sid = (int)($_POST['sid'] ?? 0);
            $vids = array_slice(array_values(array_unique(array_filter(array_map('intval', (array)($_POST['vids'] ?? []))))), 0, 500);
            if ($sid <= 0 || count($vids) < 2) lib_api_out(['success' => false, 'error' => 'invalid'], 400);
            mc_lib_begin_write($db);
            $up = $db->prepare('UPDATE volumes SET corder=? WHERE id=? AND series_id=?');
            $n = 0;
            foreach ($vids as $i => $vid) { $up->execute([$i + 1, $vid, $sid]); $n += $up->rowCount(); }
            $db->commit();
            lib_api_out(['success' => true, 'changed' => $n]);
        }
        case 'add_volumes':
        case 'detach_volumes':
        case 'auto_volumes': {
            $sid = (int)($_POST['sid'] ?? 0);
            $vids = array_slice(array_values(array_filter(array_map('intval', (array)($_POST['vids'] ?? [])))), 0, 2000);
            $st = $db->prepare('SELECT bidx FROM series WHERE id=?'); $st->execute([$sid]); $b = $st->fetchColumn(); $st->closeCursor();
            if ($b === false || !$vids) lib_api_out(['success' => false, 'error' => 'invalid'], 400);
            $folders = [];
            if ($action === 'detach_volumes') {
                if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); // 폴더를 다시 읽어 조금 걸릴 수 있음
                $n = mc_lib_detach_volumes($db, $vids, $sid); // 안에서 단계마다 트랜잭션(폴더 다시 읽기는 그 사이)
            } else {
                mc_lib_begin_write($db);
                if ($action === 'add_volumes') $n = mc_lib_assign_volumes($db, $vids, $sid);
                else { $folders = mc_lib_volumes_to_auto($db, $vids, $sid); $n = count($folders); }
                $db->commit();
            }
            // 자동으로 되돌린 책은 그 폴더를 바로 다시 읽어 자동 판단(다음 스캔을 기다리지 않게 · 폴더마다 트랜잭션)
            if ($folders) { if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); foreach (array_slice($folders, 0, 200) as [$fb, $fd]) mc_lib_index_folder($fb, $fd, null, true); }
            $st = $db->prepare('SELECT COUNT(*) FROM volumes WHERE series_id=?'); $st->execute([$sid]); $left = (int)$st->fetchColumn(); $st->closeCursor();
            lib_api_out(['success' => true, 'changed' => $n, 'left' => $left]);
        }
        case 'move_volumes': {
            $bidx = (int)($_POST['bidx'] ?? 0);
            $vids = array_values(array_filter(array_map('intval', (array)($_POST['vids'] ?? []))));
            $name = (string)($_POST['series_name'] ?? '');
            if (!$vids || trim($name) === '') lib_api_out(['success' => false, 'error' => 'invalid'], 400);
            mc_lib_begin_write($db); // ★ (2026-10-30) 쓰기 권한을 먼저 잡고 시작(스캔 중 편집이 실패하지 않게)
            $target = mc_lib_move_volumes($db, array_slice($vids, 0, 2000), $name, $bidx);
            $db->commit();
            lib_api_out(['success' => (bool)$target, 'sid' => $target]);
        }
        case 'bulk_assign': {
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); // ★ (2026-11-04 09:40) 오래 걸리는 작업 — 세션을 먼저 닫음(그사이 로그아웃이 되살아나지 않게, 세션 값은 그대로 읽힘)
            $bidx = (int)($_POST['bidx'] ?? 0);
            $files = array_slice((array)($_POST['files'] ?? []), 0, 2000);
            $paths = [];
            foreach ($files as $f) {
                if (!is_string($f)) continue; // ★ (2026-11-02 10:08) 겹친 배열이면 경고
                $p = mc_lib_norm_path(decode_file_param($f));
                if ($p === '' || !mc_lib_can_access($bidx, $p) || !mc_lib_inside_base($bidx, $p)) continue;
                if (!in_array(strtolower(pathinfo($p, PATHINFO_EXTENSION)), mc_lib_exts(), true)) continue;
                $paths[$p] = true;
            }
            if (!$paths) lib_api_out(['success' => false, 'error' => __('lib_bulk_none')], 400);
            // 선택한 파일들이 있는 폴더를 먼저 인덱싱
            $folders = [];
            foreach (array_keys($paths) as $p) { $d = dirname($p); $folders[$d === '/' ? '' : $d] = true; }
            foreach (array_keys($folders) as $d) mc_lib_index_folder($bidx, $d);
            mc_lib_begin_write($db); // ★ (2026-10-30) 쓰기 권한을 먼저 잡고 시작(스캔 중 편집이 실패하지 않게)
            $sel = $db->prepare('SELECT id, series_id FROM volumes WHERE bidx=? AND path=?');
            $vids = []; $sids = [];
            foreach (array_keys($paths) as $p) {
                $sel->execute([$bidx, $p]);
                if ($r = $sel->fetch()) { $vids[] = (int)$r['id']; $sids[(int)$r['series_id']] = true; }
            }
            $name = trim((string)($_POST['series_name'] ?? ''));
            if ($name !== '' && $vids) {
                $target = mc_lib_move_volumes($db, $vids, $name, $bidx);
                $sids = $target ? [$target => true] : $sids;
            }
            $added = 0;
            foreach (array_keys($sids) as $sid) {
                if (!$sid) continue;
                foreach (['authors' => 'author', 'groups' => 'group', 'genres' => 'genre', 'tags' => 'tag'] as $field => $kind) { // ★ (2026-11-02 01:53) 그룹
                    $names = mc_lib_split_terms($_POST[$field] ?? '');
                    if ($names) { mc_lib_set_terms($db, $sid, $kind, $names, 'append'); $added++; }
                }
            }
            $db->commit();
            lib_api_out(['success' => true, 'volumes' => count($vids), 'series' => count($sids)]);
        }
        case 'scan_step': {
            // ★ (2026-10-29) restart=1 이면 새로 시작(mode=full 이면 전체 다시 스캔), 이어서는 받은 token 으로
            $bidx = (int)($_POST['bidx'] ?? 0);
            @set_time_limit(60);
            $r = mc_lib_scan_step($bidx, 8.0, !empty($_POST['restart']), ($_POST['mode'] ?? '') === 'full', (string)($_POST['token'] ?? ''));
            if (!empty($r['busy'])) lib_api_out(['success' => false, 'busy' => true, 'error' => __('lib_scan_busy')], 409);
            lib_api_out(['success' => true] + $r);
        }
        case 'suggest': {
            // ★ (2026-10-29) 편집 창 자동완성 — 처음 열 때만 요청(관리자·CSRF 확인은 위에서)
            $bidx = (int)($_POST['bidx'] ?? 0);
            $out = ['author' => [], 'group' => [], 'genre' => [], 'tag' => [], 'series' => []]; // ★ (2026-11-02 01:53) 그룹
            // ★ (2026-11-02 03:04) 종류마다 따로 3000개 — 모두 합쳐 이름순 6000개였을 때는 작가가 많으면 뒤쪽 이름의 그룹·태그가 빠졌음
            $sq = $db->prepare('SELECT name FROM terms WHERE kind=? ORDER BY name LIMIT 3000');
            foreach (['author', 'group', 'genre', 'tag'] as $_k) { $sq->execute([$_k]); $out[$_k] = $sq->fetchAll(PDO::FETCH_COLUMN); }
            $st = $db->prepare('SELECT name FROM series WHERE bidx=? ORDER BY name LIMIT 3000');
            $st->execute([$bidx]);
            $out['series'] = $st->fetchAll(PDO::FETCH_COLUMN);
            lib_api_out(['success' => true] + $out);
        }
        case 'scan_stop': {
            lib_api_out(['success' => mc_lib_scan_stop((int)($_POST['bidx'] ?? 0), (string)($_POST['token'] ?? ''))]);
        }
        // ★ (2026-10-30) 서버 쪽 스캔: 시작(응답 먼저 보내고 서버에서 끝까지) / 진행 상황 / 중지 요청 / 자동 스캔 설정
        case 'scan_start': {
            // ★ (2026-10-31) bidx=all → 모든 콘텐츠 폴더 차례로(작품 탐색 '전체 폴더(통합)' 화면)
            if (($_POST['bidx'] ?? '') === 'all') {
                $mode = ($_POST['mode'] ?? '') === 'full' ? 'full' : 'quick';
                $s = mc_lib_scan_all_status();
                if ($s && $s['live']) lib_api_out(['success' => true, 'running' => true] + $s);
                mc_lib_detach_json(['success' => true, 'started' => true]);
                @set_time_limit(0);
                mc_lib_scan_all_run($mode, (string)($_POST['req'] ?? ''));
                exit;
            }
            $bidx = (int)($_POST['bidx'] ?? 0);
            if (!mc_lib_base($bidx)) lib_api_out(['success' => false, 'error' => 'nobase'], 400);
            $mode = ($_POST['mode'] ?? '') === 'full' ? 'full' : 'quick';
            $s = mc_lib_scan_status($bidx);
            if ($s['live']) lib_api_out(['success' => true, 'running' => true] + $s); // 이미 진행 중(자동 포함) → 그 진행 상황을 보여줌
            mc_lib_detach_json(['success' => true, 'started' => true]);
            mc_lib_scan_run($bidx, $mode, 'manual', 3600, (string)($_POST['req'] ?? ''));
            exit;
        }
        case 'scan_status': {
            if (($_POST['bidx'] ?? '') === 'all') lib_api_out(['success' => true] + mc_lib_scan_all_status()); // ★ (2026-10-31)
            $bidx = (int)($_POST['bidx'] ?? 0);
            lib_api_out(['success' => true] + mc_lib_scan_status($bidx));
        }
        case 'scan_cancel': {
            if (($_POST['bidx'] ?? '') === 'all') lib_api_out(['success' => mc_lib_scan_all_request_stop()]); // ★ (2026-10-31)
            lib_api_out(['success' => mc_lib_scan_request_stop((int)($_POST['bidx'] ?? 0))]);
        }
        case 'auto_set': {
            $min = (int)($_POST['min'] ?? 10);
            if (!in_array($min, [5, 10, 30, 60, 180, 360, 1440], true)) $min = 10;
            mc_lib_meta_set($db, 'auto_scan', json_encode(['on' => !empty($_POST['on']), 'min' => $min]));
            lib_api_out(['success' => true, 'auto' => mc_lib_auto_cfg($db)]);
        }
        // ★ (2026-12-17 11:17, 펜닐 요청) 히토미 작품 정보 — 받기(보여 주기만) / 적용 / 설정·진행 상황
        case 'hm_lookup':
        case 'hm_apply': {
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); // 밖에 다녀옴(최대 15초)
            if (!mc_hm_ready($db)) lib_api_out(['success' => false, 'error' => __('lib_save_failed')], 500);
            $sid = (int)($_POST['sid'] ?? 0);
            $st = $db->prepare('SELECT id, manual FROM series WHERE id=?'); $st->execute([$sid]); $s = $st->fetch(); $st->closeCursor();
            if (!$s) lib_api_out(['success' => false, 'error' => 'not found'], 404);
            [$ng, $mypages] = mc_hm_series_gid($db, $sid);
            $gid = $action === 'hm_apply' ? (int)($_POST['gid'] ?? 0) : (trim((string)($_POST['q'] ?? '')) !== '' ? mc_hm_gid_from_input($_POST['q']) : $ng);
            if ($gid <= 0) lib_api_out(['success' => false, 'code' => 'noid', 'error' => __(trim((string)($_POST['q'] ?? '')) !== '' ? 'lib_hm_bad_input' : 'lib_hm_noid')]);
            $f = mc_hm_fetch($gid);
            if (!$f['ok']) {
                $ek = ['gone' => 'lib_hm_err_gone', 'ssl' => 'lib_hm_err_ssl', 'nocurl' => 'lib_hm_err_nocurl', 'bad' => 'lib_hm_err_bad'][$f['err']] ?? 'lib_hm_err_net';
                lib_api_out(['success' => false, 'code' => $f['err'], 'error' => __($ek), 'detail' => mb_substr((string)$f['msg'], 0, 200, 'UTF-8')]);
            }
            if ($action === 'hm_lookup') {
                $cur = mc_lib_series_terms($db, $sid);
                $names = function ($k) use ($cur) { return array_map(function ($r) { return (string)$r['name']; }, $cur[$k] ?? []); };
                $old = mc_hm_get($db, $sid);
                lib_api_out(['success' => true, 'gid' => $gid, 'from_name' => $gid === $ng, 'data' => $f['data'], 'my_pages' => $mypages,
                    'pages_ok' => mc_hm_pages_ok($mypages, $f['data']['pages']), 'manual' => (int)$s['manual'],
                    'cur' => ['author' => $names('author'), 'group' => $names('group'), 'tag' => $names('tag'), 'old' => $old ? $old['data'] : null],
                    'skip' => $old ? array_values($old['skip']) : []]);
            }
            $fields = array_values(array_filter((array)($_POST['fields'] ?? []), 'is_string'));
            mc_lib_begin_write($db);
            mc_hm_apply($db, $sid, $f['data'], $fields);
            $db->commit();
            mc_lib_meta_set($db, 'hm_last_ok', (string)time());
            lib_api_out(['success' => true]);
        }
        // ★ (2026-12-19 01:46, 펜닐 요청 — FileStation '상세 배경 조정'처럼) 작품 화면 '배경 조정' 창 저장 — 관리자 페이지와 같은 설정(library.detail_cover_bg_adj)
        case 'cbg_adj': {
            $lib = get_app_settings('library', []);
            if (!is_array($lib)) $lib = [];
            $adj = ['op' => max(0, min(100, (int)($_POST['op'] ?? 30))), 'bl' => max(0, min(150, (int)($_POST['bl'] ?? 0))), 'mk' => max(0, min(100, (int)($_POST['mk'] ?? 0)))];
            $lib['detail_cover_bg_adj'] = $adj;
            if (!set_app_settings('library', $lib)) lib_api_out(['success' => false, 'error' => __('lib_save_failed')], 500);
            lib_api_out(['success' => true, 'adj' => $adj]);
        }
        // ★ (2026-12-19 10:28, 펜닐 요청 '확인 필요 427 — 알아서 안전하게') '확인 필요' 목록 / 고른 것 넣기(받아 둔 정보 그대로 — 다시 받지 않음, 작품에서 뺀 항목·직접 정한 항목은 지금처럼 그대로)
        case 'hm_checks': {
            lib_api_out(['success' => true] + mc_hm_check_list($db, (int)($_POST['off'] ?? 0), 10));
        }
        case 'hm_check_apply': {
            if (!mc_hm_ready($db)) lib_api_out(['success' => false, 'error' => __('lib_save_failed')], 500);
            $sids = array_slice(array_values(array_unique(array_filter(array_map('intval', (array)($_POST['sids'] ?? []))))), 0, 200);
            if (($_POST['all'] ?? '') === '1') { // ★ (2026-12-19 11:11, 펜닐 요청 '일괄로 넣기') 확인 필요 전체 — 한 번에 500개씩(남은 수를 돌려주면 화면이 이어서 부름)
                @set_time_limit(120);
                $sids = array_map('intval', $db->query("SELECT series_id FROM series_hm WHERE state='check' ORDER BY series_id LIMIT 500")->fetchAll(PDO::FETCH_COLUMN));
            }
            $n = 0;
            foreach ($sids as $sid) {
                $r = mc_hm_get($db, $sid);
                if (!$r || $r['state'] !== 'check' || empty($r['data'])) continue; // 확인 필요인 것만
                $fields = array_values(array_diff(mc_hm_all_fields(), $r['skip']));
                mc_lib_begin_write($db);
                mc_hm_apply($db, $sid, $r['data'], $fields);
                $db->commit();
                $n++;
            }
            if ($n) mc_lib_meta_set($db, 'hm_last_ok', (string)time());
            lib_api_out(['success' => true, 'n' => $n, 'left' => (int)$db->query("SELECT COUNT(*) FROM series_hm WHERE state='check'")->fetchColumn()]);
        }
        case 'hm_status': {
            mc_hm_ready($db);
            lib_api_out(['success' => true, 'cfg' => mc_hm_cfg($db), 'stats' => mc_hm_stats($db), 'bulk' => mc_hm_bulk_get($db), 'fails' => mc_hm_fail_info($db, 10)]); // ★ (2026-12-19 09:52, 펜닐 요청 '실패 로그 나오게')
        }
        case 'hm_cfg': {
            mc_lib_meta_set($db, 'hm_cfg', json_encode(['on' => !empty($_POST['on']), 'auto' => !empty($_POST['auto'])]));
            mc_lib_meta_set($db, 'hm_idle_until', '0');
            lib_api_out(['success' => true, 'cfg' => mc_hm_cfg($db)]);
        }
        case 'hm_test': {
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            if (!mc_hm_ready($db)) lib_api_out(['success' => false, 'error' => __('lib_save_failed')], 500);
            // 시험할 번호: 이미 아는 번호 → 없으면 파일 이름에서 찾기
            $g = (int)$db->query("SELECT gid FROM series_hm WHERE gid>0 AND state IN ('ok','check') ORDER BY fetched_at DESC LIMIT 1")->fetchColumn();
            if ($g <= 0) $g = (int)$db->query("SELECT gid FROM series_hm WHERE gid>0 LIMIT 1")->fetchColumn();
            if ($g <= 0) { foreach ($db->query('SELECT filename, ext FROM volumes WHERE missing=0 ORDER BY id DESC LIMIT 3000')->fetchAll() as $v) { $g = mc_hm_gid_from_name($v['filename'], (string)$v['ext']); if ($g > 0) break; } }
            if ($g <= 0) lib_api_out(['success' => false, 'error' => __('lib_hm_test_noid')]);
            $t = microtime(true);
            $f = mc_hm_fetch($g);
            $ms = (int)round((microtime(true) - $t) * 1000);
            mc_lib_meta_set($db, 'hm_test', json_encode(['at' => time(), 'ok' => $f['ok'], 'ms' => $ms, 'err' => $f['err']]));
            if ($f['ok'] || $f['err'] === 'gone') { mc_lib_meta_set($db, 'hm_net_fail', '0'); mc_lib_meta_set($db, 'hm_idle_until', '0'); } // 닿았음 → 쉬던 자동을 바로 다시
            $ek = ['ssl' => 'lib_hm_err_ssl', 'nocurl' => 'lib_hm_err_nocurl', 'bad' => 'lib_hm_err_bad'][$f['err']] ?? 'lib_hm_err_net';
            lib_api_out(['success' => true, 'ok' => $f['ok'] || $f['err'] === 'gone', 'ms' => $ms, 'gid' => $g, 'error' => ($f['ok'] || $f['err'] === 'gone') ? '' : __($ek), 'detail' => mb_substr((string)$f['msg'], 0, 200, 'UTF-8'), 'via' => function_exists('mc_ca_mode') ? mc_ca_mode() : '', 'ssl' => $f['err'] === 'ssl']); // ★ (2026-12-18 10:41) via = 대신 쓴 인증서(own·win), ssl = 인증서 오류(고치는 법 안내)
        }
        // ★ (2026-12-18 10:50, 펜닐 요청 — 작품 정보 가져오기 [연결 확인]에 연계) HTTPS 인증서(cacert.pem) 점검·받기 — mc_ca.php
        case 'ca_check':
        case 'ca_get': {
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            require_once __DIR__ . '/mc_ca.php';
            @set_time_limit(90);
            if ($action === 'ca_get') {
                $r = mc_ca_download();
                lib_api_out(['success' => true, 'ok' => $r['ok'], 'n' => (int)($r['n'] ?? 0), 'err' => (string)$r['err'], 'via' => (string)($r['via'] ?? '')]);
            }
            $tb = mc_ca_test_base(); // 시험 서버만(환경 변수)
            $url = ($_POST['to'] ?? '') === 'bk' ? MC_BK_KAKAO . '/' : MC_HM_HOSTS[0] . '/';
            if ($tb !== '') $url = $tb . '/';
            lib_api_out(['success' => true] + mc_ca_check($url));
        }
        case 'hm_retry':
        case 'hm_refetch': {
            if (!mc_hm_ready($db)) lib_api_out(['success' => false, 'error' => __('lib_save_failed')], 500);
            $states = $action === 'hm_retry' ? "('fail')" : "('ok','check','fail')"; // ★ (2026-12-19 11:24, 펜닐 요청 '진행 상황 아무나 봐도 헷갈리지 않게 · 못 찾은 건 목록 말고 작품 상세에 이유') 서재 전체 다시 가져오기에서도 히토미에 없음(404)은 빼기 — 작품 화면 [정보 가져오기]로만 // ★ (2026-12-19 10:11, 펜닐 요청 'HTTP 404 는 더 이상 안 되게 — 계속 실패로 남음') [실패 다시]는 진짜 실패만 — 히토미에 없는 작품(404)은 다시 받아도 같으므로 빼고, '서재 전체 다시 가져오기'만 다시 확인
            $n = $db->exec("UPDATE series_hm SET state='wait', tries=0, next_at=0 WHERE state IN $states");
            mc_lib_meta_set($db, 'hm_net_fail', '0');
            mc_lib_meta_set($db, 'hm_idle_until', '0');
            // ★ (2026-12-17 18:11) 전에는 최대 10분 하고 멈춤 → '끝까지 받기'로 넘김(아직 대기열에 안 든 새 작품도 같이 — 자동이 꺼져 있어도)
            mc_hm_bulk_on($db, true, true);
            mc_lib_detach_json(['success' => true, 'queued' => (int)$n]);
            mc_hm_bulk_run($db);
            exit;
        }
        // ★ (2026-12-17 18:11, 펜닐 요청 '몇만 개') 끝까지 받기 켜기·멈춤 — 켜면 응답 먼저 보내고 서버에서 시작
        case 'hm_bulk': {
            if (!mc_hm_ready($db)) lib_api_out(['success' => false, 'error' => __('lib_save_failed')], 500);
            $on = !empty($_POST['on']);
            mc_hm_bulk_on($db, $on, true);
            if (!$on) lib_api_out(['success' => true, 'bulk' => mc_hm_bulk_get($db)]);
            $b = mc_hm_bulk_get($db);
            mc_lib_detach_json(['success' => true, 'bulk' => $b]);
            if (!$b['live']) mc_hm_bulk_run($db);
            exit;
        }
        // ★ (2026-12-17 13:18, 펜닐 요청) 일반 책·소설 정보 — 찾기(후보 보관) / 적용 / 설정·진행 상황
        case 'bk_lookup': {
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); // 밖에 다녀옴(최대 25초)
            if (!mc_bk_ready($db)) lib_api_out(['success' => false, 'error' => __('lib_save_failed')], 500);
            $sid = (int)($_POST['sid'] ?? 0);
            $st = $db->prepare('SELECT id, manual, description FROM series WHERE id=?'); $st->execute([$sid]); $s = $st->fetch(); $st->closeCursor();
            if (!$s) lib_api_out(['success' => false, 'error' => 'not found'], 404);
            $c = mc_bk_cfg($db);
            if (!mc_bk_on($c)) lib_api_out(['success' => false, 'error' => __('lib_bk_off')]);
            $f = mc_bk_find($db, $sid, ['q' => (string)($_POST['q'] ?? ''), 'a' => (string)($_POST['a'] ?? '')]);
            if (!$f['ok']) {
                $ek = ['key' => 'lib_bk_err_key', 'quota' => 'lib_bk_err_quota', 'ssl' => 'lib_hm_err_ssl', 'nocurl' => 'lib_hm_err_nocurl', 'bad' => 'lib_bk_err_bad'][$f['err']] ?? 'lib_bk_err_net';
                lib_api_out(['success' => false, 'code' => $f['err'], 'error' => __($ek), 'detail' => mb_substr((string)$f['msg'], 0, 200, 'UTF-8')]);
            }
            // 후보는 서버에 보관(적용 때 화면이 보낸 값 대신 이것을 씀) — 처음 보는 작품이면 자동이 켜져 있을 때만 대기열('wait'), 꺼져 있으면 '고르기'로(자동이 손대지 않게)
            $db->prepare("INSERT INTO series_bk(series_id, state, cands, fetched_at) VALUES(?, ?, ?, ?) ON CONFLICT(series_id) DO UPDATE SET cands=excluded.cands")
                ->execute([$sid, $c['auto'] ? 'wait' : 'pick', json_encode(mc_bk_cands_store($f['cands']), JSON_UNESCAPED_UNICODE), time()]);
            $old = mc_bk_get($db, $sid);
            $cur = mc_lib_series_terms($db, $sid);
            $cs = mc_bk_cover_state($db, $sid, $old ? $old['applied'] : []);
            $cands = array_map(function ($x) { unset($x['thumb_big']); return $x; }, $f['cands']);
            lib_api_out(['success' => true, 'cands' => $cands, 'best' => $f['best'], 'q' => $f['q'], 'a' => $f['a'], 'isbn' => $f['isbn'], 'kakao' => mc_bk_use_kakao($c), 'epub' => (int)$f['epub'],
                'manual' => (int)$s['manual'], 'cover' => $cs['kind'], 'skip' => $old ? $old['skip'] : [],
                'cur' => ['author' => array_map(function ($r) { return (string)$r['name']; }, $cur['author'] ?? []), 'desc' => mb_substr((string)$s['description'], 0, 300, 'UTF-8'),
                          'old' => ($old && $old['state'] === 'ok') ? $old['data'] : null]]);
        }
        case 'bk_apply': {
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); // 표지를 받을 수 있음(최대 15초)
            if (!mc_bk_ready($db)) lib_api_out(['success' => false, 'error' => __('lib_save_failed')], 500);
            $sid = (int)($_POST['sid'] ?? 0);
            $old = mc_bk_get($db, $sid);
            $st = $db->prepare('SELECT cands FROM series_bk WHERE series_id=?'); $st->execute([$sid]); $cj = $st->fetchColumn(); $st->closeCursor();
            $cands = json_decode((string)$cj, true);
            $k = (int)($_POST['k'] ?? -1);
            if (!$old || !is_array($cands) || !isset($cands[$k]) || !is_array($cands[$k])) lib_api_out(['success' => false, 'error' => __('lib_bk_err_again')]);
            $cand = $cands[$k];
            // ★ (2026-12-17 14:05 재점검) 창을 연 사이 자동 확인이 같은 작품을 처리하면 보관한 후보가 바뀜 — 화면에서 고른 책(제목·ISBN)과 같을 때만 적용(다르면 다른 책이 들어갔음)
            if ((string)($cand['title'] ?? '') !== (string)($_POST['title'] ?? '') || (string)($cand['isbn'] ?? '') !== (string)($_POST['isbn'] ?? '')) lib_api_out(['success' => false, 'error' => __('lib_bk_err_again')]);
            $fields = array_values(array_filter((array)($_POST['fields'] ?? []), 'is_string'));
            $applied = $old['applied'];
            $applied['cover'] = mc_bk_cover_do($db, $sid, $cand, in_array('cover', $fields, true), $applied);
            if ($applied['cover'] === null) unset($applied['cover']);
            $applied['pick'] = ($cand['why'] ?? '') === 'file' ? 'epub' : (string)($cand['isbn'] ?? ''); // 다시 가져오기 때 이 책으로
            if ($applied['pick'] === '') unset($applied['pick']);
            mc_lib_begin_write($db);
            mc_bk_apply($db, $sid, $cand, $fields, $applied);
            $db->commit();
            mc_lib_meta_set($db, 'bk_last_ok', (string)time());
            lib_api_out(['success' => true, 'cover' => isset($applied['cover'])]);
        }
        case 'bk_status': {
            mc_bk_ready($db);
            $c = mc_bk_cfg($db);
            $c['key_mask'] = mc_bk_key_mask($c['key']); unset($c['key']); // 키는 화면에 보내지 않음(끝 4자리만)
            lib_api_out(['success' => true, 'cfg' => $c, 'stats' => mc_bk_stats($db)]);
        }
        case 'bk_cfg': {
            $c = mc_bk_cfg($db);
            $key = trim((string)($_POST['key'] ?? ''));
            if ($key !== '' && !preg_match('/^[A-Za-z0-9_\-]{10,100}$/', $key)) lib_api_out(['success' => false, 'error' => __('lib_bk_key_bad_fmt')]);
            $newKey = !empty($_POST['key_clear']) ? '' : ($key !== '' ? $key : $c['key']);
            $nc = ['epub' => !empty($_POST['epub']), 'kakao' => !empty($_POST['kakao']), 'auto' => !empty($_POST['auto']), 'key' => $newKey];
            mc_lib_meta_set($db, 'bk_cfg', json_encode($nc));
            mc_lib_meta_set($db, 'bk_idle_until', '0');
            // 카카오를 새로 쓸 수 있게 됐으면(키를 바꿈·켬) 못 찾은·고르기 필요·EPUB 만 넣은 작품을 다시 봄
            if (mc_bk_use_kakao($nc) && (!mc_bk_use_kakao($c) || $newKey !== $c['key']) && mc_bk_ready($db)) {
                mc_lib_meta_set($db, 'bk_key_bad', '0'); mc_lib_meta_set($db, 'bk_net_fail', '0');
                $db->exec("UPDATE series_bk SET state='wait', tries=0, next_at=0 WHERE state IN ('none','pick','fail') OR (state='ok' AND src='epub') OR (state='wait' AND next_at>0)");
            }
            $nc['key_mask'] = mc_bk_key_mask($nc['key']); unset($nc['key']);
            lib_api_out(['success' => true, 'cfg' => $nc]);
        }
        case 'bk_test': {
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            $c = mc_bk_cfg($db);
            $key = trim((string)($_POST['key'] ?? ''));
            if ($key === '') $key = $c['key'];
            if ($key === '') lib_api_out(['success' => true, 'ok' => false, 'error' => __('lib_bk_err_nokey')]);
            if (!preg_match('/^[A-Za-z0-9_\-]{10,100}$/', $key)) lib_api_out(['success' => true, 'ok' => false, 'error' => __('lib_bk_key_bad_fmt')]);
            $t = microtime(true);
            $r = mc_bk_kakao($key, ['query' => '어린 왕자', 'target' => 'title', 'size' => 1]);
            $ms = (int)round((microtime(true) - $t) * 1000);
            if ($r['ok'] && $key === $c['key']) { mc_lib_meta_set($db, 'bk_key_bad', '0'); mc_lib_meta_set($db, 'bk_net_fail', '0'); mc_lib_meta_set($db, 'bk_idle_until', '0'); }
            $ek = ['key' => 'lib_bk_err_key', 'quota' => 'lib_bk_err_quota', 'ssl' => 'lib_hm_err_ssl', 'nocurl' => 'lib_hm_err_nocurl', 'bad' => 'lib_bk_err_bad'][$r['err']] ?? 'lib_bk_err_net';
            lib_api_out(['success' => true, 'ok' => $r['ok'], 'ms' => $ms, 'error' => $r['ok'] ? '' : __($ek), 'detail' => mb_substr((string)$r['msg'], 0, 200, 'UTF-8'), 'via' => function_exists('mc_ca_mode') ? mc_ca_mode() : '', 'ssl' => ($r['err'] ?? '') === 'ssl']); // ★ (2026-12-18 10:41)
        }
        case 'bk_retry':
        case 'bk_refetch': {
            if (!mc_bk_ready($db)) lib_api_out(['success' => false, 'error' => __('lib_save_failed')], 500);
            $states = $action === 'bk_retry' ? "('fail','none')" : "('ok','pick','none','fail','hm')";
            $n = $db->exec("UPDATE series_bk SET state='wait', tries=0, next_at=0 WHERE state IN $states");
            foreach (['bk_net_fail', 'bk_idle_until', 'bk_key_bad'] as $_k) mc_lib_meta_set($db, $_k, '0');
            mc_lib_detach_json(['success' => true, 'queued' => (int)$n]);
            @set_time_limit(700);
            $t0 = time();
            if ($action === 'bk_refetch') { while (time() - $t0 < 120 && mc_bk_enqueue($db) > 0); }
            do { $r = mc_bk_auto_step($db, 8, 25); } while ($r['left'] > 0 && time() - $t0 < 600 && !mc_bk_resting($db) && !(int)mc_lib_meta_get($db, 'bk_key_bad', '0'));
            exit;
        }
        default:
            lib_api_out(['success' => false, 'error' => 'unknown action'], 400);
    }
} catch (\Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    error_log('[library_api] ' . $e->getMessage());
    lib_api_out(['success' => false, 'error' => __('lib_save_failed')], 500);
}
