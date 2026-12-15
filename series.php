<?php
/**
 * myComix 시리즈 상세 화면
 * ★ (2026-10-29) 신규 — 표지 · 작가 · 장르 · 태그 · 상태 · 설명 · 권 목록(그리드/목록, 진행률) · 이어보기
 *
 * 진입: series.php?sid=N  또는  series.php?file={encode_url(경로)}&bidx=N (목록 카드의 ⓘ 버튼)
 * - file 로 들어오면 그 파일이 있는 폴더를 즉시 인덱싱한 뒤 해당 권의 시리즈를 보여줌
 * - 권 목록은 현재 사용자 그룹이 볼 수 있는 폴더의 권만(기존 폴더 권한 규칙 그대로)
 * - 편집은 관리자만(library_api.php, CSRF 토큰 필수)
 */

$_lib_t0 = microtime(true);
require_once __DIR__ . "/bootstrap.php";
handle_timeout_popup();
require_once __DIR__ . "/library.php";

$bidx = init_bidx();
$_branding = load_branding();
$is_admin = mc_lib_is_admin();
$db = mc_lib_db();

$sid = (int)($_GET['sid'] ?? 0);
$prog_only = isset($_GET['prog']) && $sid > 0; // ★ (2026-11-02 16:18) 뒤로 왔을 때 읽은 정도만(새로고침 없이) — 폴더 다시 훑기는 건너뜀
$from_path = '';
if (!$sid && isset($_GET['file'])) {
    $from_path = mc_lib_norm_path(decode_file_param($_GET['file']));
    if ($db && $from_path !== '' && mc_lib_can_access($bidx, $from_path)) {
        mc_lib_index_folder($bidx, dirname($from_path) === '/' ? '' : dirname($from_path));
        $st = $db->prepare('SELECT series_id FROM volumes WHERE bidx=? AND path=?');
        $st->execute([$bidx, $from_path]);
        $sid = (int)$st->fetchColumn();
    }
}

$series = null; $vols = []; $terms = ['author' => [], 'group' => [], 'genre' => [], 'tag' => []]; // ★ (2026-11-02 01:53) 그룹
if ($db && $sid) {
    $st = $db->prepare('SELECT * FROM series WHERE id=?');
    $st->execute([$sid]);
    $series = $st->fetch() ?: null;
    $st->closeCursor(); // ★ (2026-10-30) 열어 두면 아래 폴더 다시 훑기의 쓰기가 스캔 중 실패(페이지 500)하던 것 — 바로 닫음
    if ($series && !$prog_only) {
        // 권 폴더들을 다시 훑어 최신 상태 반영(새로 추가/삭제된 권)
        $fs = $db->prepare('SELECT bidx, folder, MIN(path) AS path FROM volumes WHERE series_id=? GROUP BY bidx, folder');
        $fs->execute([$sid]);
        $probe_path = null;
        foreach ($fs->fetchAll() as $f) {
            // 볼 수 있는 폴더만 다시 훑음(권한 확인은 실제 권 경로로)
            if (mc_lib_can_access((int)$f['bidx'], $f['path'])) { mc_lib_index_folder((int)$f['bidx'], $f['folder']); if ($probe_path === null) $probe_path = [(int)$f['bidx'], $f['path']]; }
        }
        // ★ (2026-10-29) 다시 읽는 중 이 작품의 권이 다른 작품으로 합쳐졌으면(예전 링크) 옮겨간 작품으로
        if ($probe_path) {
            $st = $db->prepare('SELECT series_id FROM volumes WHERE bidx=? AND path=?');
            $st->execute($probe_path);
            $now_sid = (int)$st->fetchColumn();
            $st = $db->prepare('SELECT COUNT(*) FROM volumes WHERE series_id=? AND missing=0');
            $st->execute([$sid]);
            if ($now_sid && $now_sid !== $sid && (int)$st->fetchColumn() === 0) {
                header('Location: series.php?sid=' . $now_sid . '&bidx=' . (int)$bidx, true, 302);
                exit;
            }
        }
    }
    if ($series) {
        $vols = mc_lib_series_volumes($db, $sid);
        $terms = mc_lib_series_terms($db, $sid);
        if (!$vols) $series = null; // 볼 수 있는 권이 없으면 존재하지 않는 것처럼
    }
}

// 읽기 정보
$reads = $series ? mc_lib_user_reads() : [];
// ★ (2026-10-29) 같은 책 사본(폴더별 중복 업로드)은 하나로 묶어 권 수·읽음·이어보기를 계산. 편집 창에는 전체 파일($all_vols)
$all_vols = $vols;
$vols = mc_lib_group_dups($all_vols, $reads);
$dup_extra = count($all_vols) - count($vols);
$implicit_one = mc_lib_implicit_first($all_vols); // ★ (2026-10-29) "7 Days" + "7 Days 2" → 본편을 1권으로 표시
$read_count = 0; $resume = null; $resume_time = -1; $resume_vol = -1;
foreach ($vols as $i => $v) {
    $pct = 0; $fin = false; $page = 0; $hasRead = false; $cand = null; $candT = -1;
    foreach ($v['_copies'] as $c) {
        $r = $reads[(int)$c['bidx'] . '|' . $c['path']] ?? null;
        if (!$r) continue;
        $hasRead = true;
        $total = (int)$r['total'];
        if ($total <= 0) $total = (int)$c['pages'] ?: mc_lib_total_pages((int)$c['bidx'], $c['path']);
        $cfin = !empty($r['finished']) || ($total > 0 && (int)$r['page'] + 1 >= $total);
        $cpct = $cfin ? 100 : ($total > 0 ? (int)floor(((int)$r['page'] + 1) / $total * 100) : 1);
        if ($cfin) $fin = true;
        if ($cpct > $pct) $pct = $cpct;
        if ($c['path'] === $v['path'] && (int)$c['bidx'] === (int)$v['bidx']) $page = (int)$r['page'];
        $t = (int)$r['updated_at'];
        if (!$cfin && $t > $candT) { $cand = [$c, (int)$r['page']]; $candT = $t; }
    }
    if ($fin) { $read_count++; $pct = 100; }
    // 이어보기: 다 읽지 않은 권 중 가장 최근에 읽은 사본(기록 시각) → 같으면 뒤쪽 권
    if (!$fin && $cand && ($candT > $resume_time || ($candT === $resume_time && $i > $resume_vol))) { $resume = $cand; $resume_time = $candT; $resume_vol = $i; }
    $vols[$i]['_pct'] = $hasRead ? $pct : 0;
    $vols[$i]['_fin'] = $fin;
    $vols[$i]['_page'] = $page;
}
// 진행 중인 권이 없으면: 다 읽은 권 다음 권
if (!$resume && $vols) {
    $last_fin = -1;
    foreach ($vols as $i => $v) if ($v['_fin']) $last_fin = $i;
    if ($last_fin >= 0 && isset($vols[$last_fin + 1])) $resume = [$vols[$last_fin + 1], 0];
}
// ★ (2026-11-02 16:18) 읽은 정도만 JSON 으로(뒤로 왔을 때 새로고침 대신)
if ($prog_only) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $_pv = [];
    foreach ($vols as $i => $v) $_pv[] = [(int)$i, (int)$v['_pct'], $v['_fin'] ? 1 : 0, mc_lib_view_url((int)$v['bidx'], $v['path'])]; // ★ (2026-11-13 00:03 fix133) 쪽을 붙이지 않음 — 이어 볼지는 뷰어 설정대로
    echo json_encode(['ok' => $series ? 1 : 0, 'vols' => $_pv,
        'meta' => __('lib_vol_count', count($vols)) . ' · ' . __('lib_read_count', $read_count, count($vols)),
        'resume' => null], // ★ (2026-11-13 00:03 fix133) 이어보기 단추 없앰
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
$first = $vols[0] ?? null;
$sr_pickable = $series && count($all_vols) > 1; // ★ (2026-11-12 23:14 fix132) 권(사본 포함)이 둘 이상이면 권을 눌렀을 때 위 표지·단추가 그 권으로(한 번 더 누르면 열림)
// ★ (2026-11-18 18:03, 펜닐 요청 — fix215) fix211(고른 권 끔) 되돌림 — 위 표지·폴더 열기가 첫 권만 보여 권을 고를 수 있어야 함. 대신 고를 때 화면이 위로 튀지 않고 고른 권 표지에 '▶ 열기' 표시(아래 스크립트)
$cover = $first ? mc_lib_thumb_url((int)$first['bidx'], $first['path']) : '';
// ★ (2026-12-15 02:07, 펜닐 요청 — v2.5.13) 관리자 '작품 상세 배경'(Mihon 방식) — off=끔(예전 그대로) / top=위쪽 전체 폭 / full=위아래 전체 폭. 예전(12-14) 지운 기능과 키 이름을 달리함(그때 골라 둔 값이 남아 있어도 저절로 켜지지 않게)
$sr_cbg = ($db && $series && function_exists('get_app_settings')) ? (string)get_app_settings('library.detail_cover_bg', 'off') : 'off';
if (!in_array($sr_cbg, ['off', 'top', 'full'], true)) $sr_cbg = 'off';
// ★ (2026-11-12 21:22, 펜닐 요청 — 시안 10 · fix131) '같은 작가의 다른 작품'(작가 → 없으면 그룹, 볼 수 있는 작품만 12개)
//   ★ (2026-11-12 23:12 fix132) 정보 표의 '파일' 줄(쪽수·용량)은 뺌 — 펜닐 요청
$same = [];
if ($db && $series) {
    $__src = $terms['author'] ?: $terms['group'];
    $__tids = array_values(array_unique(array_map(function ($t) { return (int)$t['id']; }, $__src)));
    if ($__tids) {
        // ★ (2026-12-15 21:36, 펜닐 요청) 들어올 때마다 무작위 — 종전엔 DB 순서 앞 40개라 늘 같은 12개(N/A 처럼 수천 개여도 같은 것만). 후보 40개를 전체에서 무작위로 고르고, 그중 볼 수 있는 것 12개는 그대로
        $__q = $db->prepare('SELECT series_id FROM (SELECT DISTINCT st.series_id FROM series_terms st WHERE st.term_id IN (' . implode(',', array_fill(0, count($__tids), '?')) . ') AND st.series_id <> ?) ORDER BY RANDOM() LIMIT 40');
        $__q->execute(array_merge($__tids, [(int)$sid]));
        $__fv = $db->prepare('SELECT bidx, path FROM volumes WHERE series_id=? AND missing=0 ORDER BY (vol_no IS NULL), vol_no, filename LIMIT 5');
        $__nm = $db->prepare('SELECT name FROM series WHERE id=?');
        foreach ($__q->fetchAll(PDO::FETCH_COLUMN) as $__s) {
            $__fv->execute([(int)$__s]);
            $__hit = null;
            foreach ($__fv->fetchAll() as $__v) { if (mc_lib_can_access((int)$__v['bidx'], $__v['path'])) { $__hit = $__v; break; } }
            if (!$__hit) continue;
            $__nm->execute([(int)$__s]);
            $same[] = ['id' => (int)$__s, 'name' => (string)$__nm->fetchColumn(), 'bidx' => (int)$__hit['bidx'], 'path' => $__hit['path']];
            if (count($same) >= 12) break;
        }
    }
}
// ★ (2026-11-18 23:31, 펜닐 요청 — fix222) 즐겨찾기 ⭐(보기만) — 권: 그 파일이 즐겨찾기면 · 같은 작가 다른 작품: 그 작품의 책이 하나라도 즐겨찾기면(browse.php fix213 과 같은 판정)
$sr_fav = []; $sr_fav_sids = [];
try {
    $__fv = (function_exists('get_favorites_file') && is_file(get_favorites_file())) ? (load_json_with_lock(get_favorites_file()) ?: []) : [];
    $__fb = [];
    foreach ((is_array($__fv) ? $__fv : []) as $__k => $__v) {
        [$__b, $__p] = mc_rec_split($__k, $__v);
        if (!is_string($__p) || $__p === '') continue;
        $__np = '/' . ltrim(mc_lib_nfc(str_replace('\\', '/', $__p)), '/');
        $sr_fav[(int)$__b . '|' . $__np] = true; $__fb[(int)$__b][] = $__np;
    }
    $__ids = array_map(function ($x) { return (int)$x['id']; }, $same);
    if ($db && $__ids && $__fb) {
        foreach ($__fb as $__b => $__ps) {
            foreach (array_chunk(array_values(array_unique($__ps)), 400) as $__ch) {
                $__st = $db->prepare('SELECT DISTINCT series_id FROM volumes WHERE bidx = ? AND missing = 0 AND series_id IN (' . implode(',', array_fill(0, count($__ids), '?')) . ') AND path IN (' . implode(',', array_fill(0, count($__ch), '?')) . ')');
                $__st->execute(array_merge([(int)$__b], $__ids, $__ch));
                foreach ($__st->fetchAll(PDO::FETCH_COLUMN) as $__x) $sr_fav_sids[(int)$__x] = true;
            }
        }
    }
} catch (Throwable $__e) { $sr_fav = []; $sr_fav_sids = []; }
$sr_favm = '<span class="vol-favm" title="' . __h('fav_shelf_title') . '" aria-label="' . __h('fav_shelf_title') . '">⭐</span>';
$sr_favr = str_replace('class="vol-favm"', 'class="vol-favm vol-favr"', $sr_favm); // fix226 권 표지용(오른쪽 위)
$status_label = ['completed' => __('lib_status_completed'), 'ongoing' => __('lib_status_ongoing'), 'hiatus' => __('lib_status_hiatus')];
$csrf_token = generate_csrf_token();
if (!headers_sent()) header('Server-Timing: app;desc="series";dur=' . round((microtime(true) - $_lib_t0) * 1000, 1)); // ★ (2026-10-29) 처리 시간(개발자 도구 → 네트워크 → 타이밍)
?>
<!DOCTYPE html>
<html lang="<?php echo get_html_lang(); ?>">
<head>
<?php if (function_exists('mc_theme_early_head')) echo mc_theme_early_head(); /* ★ (2026-11-08 fix80) 다크모드 흰 바탕 깜빡임 — 첫 그림부터 어둡게 */ ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
<title><?php echo $series ? h($series['name']) : __h('lib_series'); ?> - <?php echo h($_branding['page_title'] ?? 'myComix'); ?></title>
<?php echo function_exists('mc_favicon_tags') ? mc_favicon_tags() : '<link rel="shortcut icon" href="./favicon.ico">'; // ★ (2026-11-03 23:50) 탭 아이콘 = 로고 ?>
<link rel="stylesheet" href="./css/bootstrap.min.css">
<?php if (isset($darkmode_settings) && ($darkmode_settings['enabled'] ?? false)): ?>
<link rel="stylesheet" href="./css/darkmode.css?v=<?php echo @filemtime(__DIR__ . '/css/darkmode.css') ?: '1'; ?>">
<?php endif; ?>
<style>
  body { background:#f5f3ef; }
  html { touch-action:manipulation; } /* ★ (2026-11-19 11:11, 펜닐 제보 — fix242) 폰에서 권을 빠르게 두 번 누르면(고르기→열기) 브라우저가 '두 번 탭 확대'로 받아 화면이 확대되거나 늦게 열렸음 — 두 번 탭 확대만 끔(두 손가락 확대·스크롤은 그대로) */
  .lib-wrap { max-width:1200px; margin:0 auto; padding:10px 12px 60px; }
  .lib-top { display:flex; align-items:center; gap:8px; margin-bottom:12px; flex-wrap:wrap; }
  .lib-top .spacer { flex:1 1 auto; }
  .sr-head { display:flex; gap:20px; align-items:flex-start; background:#fff; border-radius:8px; padding:16px; box-shadow:0 1px 4px rgba(0,0,0,.08); }
  .sr-cover { flex:0 0 170px; width:170px; aspect-ratio:3/4; border-radius:4px; overflow:hidden; background:#ddd; box-shadow:0 6px 12px -4px rgba(0,0,0,.45); }
  .sr-cover img { width:100%; height:100%; object-fit:cover; display:block; }
  .sr-info { flex:1 1 auto; min-width:0; }
  .sr-info h1 { font-size:1.5rem; margin:0 0 6px; word-break:keep-all; overflow-wrap:anywhere; }
  .sr-meta { color:#777; font-size:.9rem; margin-bottom:8px; }
  .chips { display:flex; flex-wrap:wrap; gap:5px; margin:4px 0; }
  .chip { display:inline-block; padding:2px 9px; border-radius:4px; font-size:.82rem; text-decoration:none !important; border:1px solid transparent; } /* ★ 둥근 사각형 */
  .chip-author { background:#eef4ff; border-color:#bcd0f5; color:#1a56c4 !important; }
  .chip-group  { background:#eefaf1; border-color:#b5e0c2; color:#1e7a3c !important; } /* ★ (2026-11-02) 그룹 */
  .chip-genre  { background:#fdf0ee; border-color:#efc3bc; color:#b23121 !important; }
  .chip-tag    { background:#f1f2f4; border-color:#d3d6db; color:#444 !important; }
  .chip:hover { filter:brightness(.95); }
  .chip-label { font-size:.75rem; color:#999; margin-right:4px; align-self:center; }
  .sr-status { display:inline-block; font-size:.75rem; padding:1px 8px; border-radius:4px; margin-left:6px; vertical-align:middle; background:#28a745; color:#fff; }
  .sr-status.ongoing { background:#17a2b8; } .sr-status.hiatus { background:#6c757d; }
  .sr-desc { white-space:pre-wrap; color:#444; font-size:.92rem; margin:8px 0 10px; max-height:9.5em; overflow:auto; }
  .sr-actions { display:flex; flex-wrap:wrap; gap:6px; margin-top:8px; }
  .vol-bar { display:flex; align-items:center; gap:8px; margin:18px 0 10px; }
  .vol-bar h2 { font-size:1.1rem; margin:0; flex:1 1 auto; }
  .lib-view-btn { display:inline-flex; align-items:center; justify-content:center; width:32px; height:32px; padding:0; border:1px solid #dcdcdc; border-radius:7px; background:#fff; color:#555; cursor:pointer; box-shadow:none; outline:none; }
  .lib-view-btn:hover { background:#f3f3f3; } .lib-view-btn.active { background:#e9e9e9; border-color:#d0d0d0; color:#333; }
  .lib-view-btn:focus { outline:none; box-shadow:none; } .lib-view-btn:focus-visible { outline:2px solid #80bdff; outline-offset:1px; }
  /* 권 목록 — 그리드 */
  .vols-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(120px, 1fr)); gap:16px 12px; }
  @media (max-width:576px) { .vols-grid { grid-template-columns:repeat(3, 1fr); gap:12px 8px; } }
  .vol { position:relative; color:inherit; text-decoration:none !important; display:block; }
  .vols-grid .vol-cover { position:relative; width:100%; aspect-ratio:3/4; border-radius:3px; overflow:hidden; background:#ddd; box-shadow:0 4px 8px -3px rgba(0,0,0,.4); }
  /* ★ (2026-11-18 08:51, 펜닐 요청 — fix194) 권·같은 작가 다른 작품 칸 테두리: 주황 테두리(js/mc-seen.js — 권 바깥 3px·다른 작품 칸 안쪽, 모서리 5px)와 같은 자리에 평소엔 얇은 연회색 1px. 고르면 주황 2px 이 위에 덮음 */
  .vols-grid .vol::before, .sr-same-it::before { content:""; position:absolute; inset:-3px; border:1px solid rgba(128,128,128,.3); border-radius:5px; pointer-events:none; z-index:2; }
  /* ★ (2026-11-18 22:59, 펜닐 요청 — fix217) 같은 작가 다른 작품: 회색 선이 표지에 붙어 있던 것(inset:0) → 권 그리드처럼 3px 띄움. 마우스·본 항목 주황도 같은 자리(js/mc-seen.js 의 inset:0 덮음) */
  .sr-same .sr-same-row .sr-same-it.mc-viewed::after { inset:-3px; }
  @media (hover:hover) and (pointer:fine) { .sr-same .sr-same-row .sr-same-it:hover::after { inset:-3px; } }
  .vols-grid .vol, .sr-same-it { position:relative; } /* ★ (2026-11-18 12:41 fix197) 선 기준 — 예전엔 js/mc-seen.js 가 끝에서 넣어 줘 그 전·스크립트 실패 때 칸이 아닌 곳 기준(스크립트 막고 재현: 12칸) */
  .vol-cover img { width:100%; height:100%; object-fit:cover; display:block; }
  .vols-grid .vol-name { font-size:.85rem; margin-top:5px; line-height:1.3; word-break:keep-all; overflow-wrap:anywhere; } /* ★ 제목 전체 표시(자르지 않음), 낱말 중간에서 끊지 않음 */
  .vols-grid .vol-file { display:none; }
  .vol-prog { position:absolute; left:0; right:0; bottom:0; height:4px; background:rgba(0,0,0,.25); }
  .vol-prog > span { display:block; height:100%; background:#f39c12; }
  .vol-fin { position:absolute; top:4px; right:4px; background:#28a745; color:#fff; border-radius:50%; width:22px; height:22px; font-size:13px; line-height:22px; text-align:center; }
  /* ★ (2026-11-04 17:55) 표지 위 ✓·×2·사본 표시를 표지 폭에 맞춰 — 목록 보기의 작은 표지(60px)에서 그림을 덜 가리고, 넓은 표지에선 조금 크게(옛 브라우저는 위 크기 그대로) */
  .vol-cover { container-type:inline-size; }
  .vol-chips { display:none; }
  .vols-list .vol-chips:not(:empty) { display:flex; flex-wrap:wrap; gap:4px; margin-top:5px; }
  .vols-list .vol-cover > .vol-fin, .vols-list .vol-cover .vol-dupn { display:none; } /* fix225 ×N 은 .vol-tl 안 */
  .vol-cf, .vol-cd { font-size:.75rem; line-height:1.2; font-weight:600; border-radius:999px; padding:2px 8px; }
  .vol-cf { background:#28a745; color:#fff; }
  .vol-cd { background:#6c757d; color:#fff; }
  .vol-cover > .vol-fin { width:clamp(16px, 15cqw, 28px); height:clamp(16px, 15cqw, 28px); line-height:clamp(16px, 15cqw, 28px); font-size:clamp(10px, 9cqw, 17px); top:clamp(2px, 3cqw, 5px); right:clamp(2px, 3cqw, 5px); }
  /* ★ (2026-11-05 17:55) 다 읽음 ✓ — 서재(browse.php)와 같은 모양: 큰 녹색 원 → 반투명 검정 작은 상자 + 연두색 체크(옆 ×2·사본 표시와 같은 크기) */
  .vol-cover > .vol-fin { width:auto; height:1.6em; min-width:0; padding:0 .3em; border-radius:3px; background:rgba(0,0,0,.62); color:#8be3a5 !important; /* 높이 = 옆 표시와 같게(글자 크기 × 줄 높이) */
    font-size:.72rem; font-size:clamp(10px, 8cqw, 14px); line-height:1.6; font-weight:700; display:inline-flex; align-items:center; justify-content:center; }
  .vol-cover > .vol-fin svg { width:1.1em !important; height:1.1em !important; vertical-align:0 !important; color:#8be3a5 !important; stroke:currentColor !important; stroke-width:3 !important; }
  .vol-cover .vol-dupn, .vol-cover .vol-copytag { font-size:clamp(10px, 8cqw, 14px); line-height:1.6; top:clamp(2px, 3cqw, 5px); left:clamp(2px, 3cqw, 5px); } /* fix225 '>' 뺌 — .vol-tl 안 */
  .vol-tl { position:absolute; top:clamp(2px, 3cqw, 5px); left:clamp(2px, 3cqw, 5px); z-index:2; display:flex; align-items:center; gap:3px; pointer-events:none; }
  .vol-tl > .vol-dupn, .vol-tl > .vol-copytag, .vol-tl > .vol-favm { position:static; }
  /* 권 목록 — 목록 */
  .vols-list .vol { display:flex; align-items:flex-start; gap:10px; padding:8px 4px; border-bottom:1px solid #e2ddd5; }
  .vols-list .vol-cover { position:relative; flex:0 0 60px; width:60px; height:80px; border-radius:3px; overflow:hidden; background:#ddd; }
  .vols-list .vol-text { min-width:0; flex:1 1 auto; padding-top:2px; }
  .vols-list .vol-name { font-size:1rem; line-height:1.35; word-break:keep-all; overflow-wrap:anywhere; }
  .vols-list .vol-file { font-size:.75rem; color:#999; word-break:break-all; margin-top:2px; }
  .vol-pct { font-size:.75rem; color:#f39c12; margin-left:4px; }
  /* ★ (2026-10-29) 같은 책 사본 */
  .vol-copy { display:none !important; }
  #vols.show-dups .vol-copy { display:block !important; }
  #vols.vols-list.show-dups .vol-copy { display:flex !important; }
  .vol-copy .vol-cover { opacity:.75; }
  /* ★ (2026-11-18 23:31, 펜닐 요청 — fix222) 즐겨찾기 ⭐ — 표지 왼쪽 위 작게(서재 카드와 같은 모양) · ×N·사본 표시가 있으면 그 아래 */
  .vol-favm { position:absolute; top:4px; left:4px; z-index:2; pointer-events:none; background:rgba(0,0,0,.62); border-radius:3px; padding:0 2px; font-size:10px; line-height:15px; }
  .vols-list .vol-tl { top:2px; left:2px; }
  /* ★ (2026-11-19 00:09, 펜닐 요청 — fix226) 권 표지 ⭐ 오른쪽 위 · 다 읽음 ✓(오른쪽 위)가 있으면 그 왼쪽(✓ 너비 = 글자 크기 × 1.7) */
  .vol-cover > .vol-favr { left:auto; top:clamp(2px, 3cqw, 5px); right:clamp(2px, 3cqw, 5px); }
  .vols-grid .vol-cover:has(> .vol-fin) > .vol-favr { right:calc(clamp(2px, 3cqw, 5px) + clamp(17px, 15.3cqw, 28.9px) + 3px); }
  .vols-list .vol-cover > .vol-favr { top:2px; right:2px; }
  .vol-dupn { position:absolute; top:4px; left:4px; background:rgba(0,0,0,.6); color:#fff; border-radius:9px; padding:0 6px; font-size:11px; line-height:18px; }
  .vol-copytag { position:absolute; top:4px; left:4px; background:#6c757d; color:#fff; border-radius:3px; padding:0 5px; font-size:11px; line-height:17px; }
  .vol-duptoggle { font-size:.85rem; color:#666; white-space:nowrap; cursor:pointer; }
  .vol-bar h2 { white-space:nowrap; }
  @media (max-width:576px) { .vol-bar { flex-wrap:wrap; } .vol-duptoggle { order:9; flex-basis:100%; } }
  .dark-mode .vol-duptoggle, [data-theme="dark"] .vol-duptoggle { color:#bbb; }
  .lib-empty { text-align:center; color:#888; padding:60px 10px; }
  /* ★ (2026-11-12 21:22, 펜닐 요청 — 시안 10 · fix131) 정보 표(라벨:값) · 파일 줄 · 같은 작가의 다른 작품 / PC 는 큰 표지 + 표 2단, 휴대폰 세로는 위아래로 쌓음 */
  .sr-tbl { display:grid; grid-template-columns:auto minmax(0, 1fr); gap:6px 12px; margin:8px 0 6px; font-size:.9rem; }
  .sr-tbl dt { color:#777; font-weight:400; white-space:nowrap; padding-top:3px; }
  .sr-tbl dd { margin:0; display:flex; flex-wrap:wrap; gap:5px; align-items:center; min-width:0; }
  .sr-same { margin-top:26px; }
  .sr-same h2 { font-size:1.1rem; margin:0 0 10px; }
  .sr-same-row { display:grid; grid-template-columns:repeat(auto-fill, minmax(110px, 1fr)); gap:14px 12px; }
  .sr-same-row { grid-template-columns:repeat(auto-fill, minmax(120px, 1fr)); gap:16px 12px; } /* ★ (2026-11-20 20:55, 펜닐 요청 — fix257) 표지 크기 설정이 없을 때도 권 그리드(.vols-grid 기본 120px~·간격 16·12)와 같은 칸 */
  /* ★ (2026-11-20 15:48, 펜닐 요청 — fix254) 그리드 권·같은 작가 칸 회색 테두리(inset -3px)가 상세 칸 선보다 3px 튀어나오던 것 — 폰·태블릿(fix250)에 이어 PC 도. ★ (2026-11-20 16:49 fix256 주석) PC 들임은 fix255·fix256 에서 되돌림(아래) — PC 칸 수가 줄었음. 폰·태블릿의 같은 작가 가로 줄은 아래 규칙(안쪽 3px 여유)이 덮어씀 */
  #vols.vols-grid { padding:0 3px; }
  .sr-same-row { padding-left:3px; padding-right:3px; }
  .sr-same-row { scrollbar-width:none; } .sr-same-row::-webkit-scrollbar { display:none; } /* ★ (2026-12-14 21:14, 펜닐 요청 — v2.5.13) 새로 고침 때 가로 줄 스크롤 바가 잠깐 보임 — 숨김을 맨 끝 js/mc-hdots.js 가 돌 때(.mc-hd-on)만 해 줘 그 전엔 바가 보였음 → 처음부터 숨김(옆 이동은 아래 점·손가락·끌기 그대로) */
  .sr-same-it { color:inherit; text-decoration:none !important; display:block; min-width:0; }
  .sr-same-it .vol-cover { width:100%; aspect-ratio:3/4; border-radius:3px; overflow:hidden; background:#ddd; box-shadow:0 4px 8px -3px rgba(0,0,0,.4); }
  /* ★ (2026-11-13 15:17 fix145) 표지는 처음부터 잘리지 않게(contain) + 옅은 회색 바탕 — 전엔 그림이 받아진 뒤 js/mc-thumb-fit.js 가 바꿔서 잘린 표지가 먼저 보였다가 바뀌었음. 색은 mc-thumb-fit.js 와 같음 */
  .sr-cover > img, .vol-cover > img { object-fit:cover; } /* ★ (2026-11-20 14:56, 펜닐 요청 — fix251 시안 C) 표지가 칸을 꽉 채움(cover) + 둥글기 6px 통일 — contain 이면 비율이 3:4 가 아닌 표지는 회색 띠가 생기고 그림 모서리가 각져 둥글지 않아 보였음(가장자리가 조금 잘림) */
  .sr-cover, .vols-grid .vol-cover, .vols-list .vol-cover, .sr-same-it .vol-cover { border-radius:6px; }
  .sr-cover, .vols-grid .vol-cover, .vols-list .vol-cover, .sr-same-it .vol-cover { background:#eceef1; }
  html.dark-mode .sr-cover, html.dark-mode .vols-grid .vol-cover, html.dark-mode .vols-list .vol-cover, html.dark-mode .sr-same-it .vol-cover,
  [data-theme="dark"] .sr-cover, [data-theme="dark"] .vols-grid .vol-cover, [data-theme="dark"] .vols-list .vol-cover, [data-theme="dark"] .sr-same-it .vol-cover { background:#2b2e33; }
  .sr-same-it .sr-same-nm { font-size:.82rem; margin-top:5px; line-height:1.3; word-break:keep-all; overflow-wrap:anywhere; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; overflow:hidden; }
  @media (min-width:992px) {
    .sr-head { gap:28px; padding:24px; }
    .sr-cover { flex-basis:240px; width:240px; }
    .sr-info h1 { font-size:1.75rem; }
    .sr-tbl { grid-template-columns:auto minmax(0, 1fr) auto minmax(0, 1fr); gap:10px 14px; }
  }
  @media (max-width:576px) {
    .sr-head { gap:12px; padding:12px; flex-direction:column; align-items:center; }
    .sr-cover { flex-basis:auto; width:150px; }
    .sr-info { width:100%; }
    .sr-info h1 { font-size:1.2rem; text-align:center; }
    .sr-meta { text-align:center; }
    .sr-same-row { display:flex; overflow-x:auto; gap:10px; padding:3px 3px 9px; margin:-3px -3px 0; -webkit-overflow-scrolling:touch; } /* fix217: 가로 줄은 바깥이 잘려 3px 띄운 선이 보이게 안쪽 여유 3px(같은 만큼 바깥 여백을 빼 배치 그대로) */
    .sr-same-it { flex:0 0 96px; }
  }
  /* ★ (2026-11-12 23:13 fix132) 고른 권 — 위 표지·단추가 그 권으로, 목록에서는 테두리 */
  .sr-pick { font-size:.85rem; color:#555; margin:-2px 0 6px; overflow-wrap:anywhere; }
  .sr-pick-l { color:#888; } .sr-pick-hint { color:#999; font-size:.8rem; }
  /* ★ (2026-11-18 22:34, 펜닐 요청 — fix216) 고른 권: 초록 표지 테두리·초록 바탕·'▶ 열기' 없앰 → 카드 둘레 주황 선(예전 초록과 같은 3px). 본 항목 주황(::after, js/mc-seen.js)과 겹치지 않게 ::before */
  .vol.is-pick::before { content:""; position:absolute; inset:-3px; border:2px solid #f39c12; border-radius:5px; pointer-events:none; z-index:4; }
  .vols-list .vol.is-pick::before { inset:-1px; border-radius:8px; } /* ★ (2026-11-18 22:59, 펜닐 요청 — fix217) 3px → 2px(본 항목 주황과 같은 두께) · 목록은 칸의 회색 테두리 바로 위에 */
  @media (max-width:576px) { .sr-pick { text-align:center; } }
  .dark-mode .sr-pick, [data-theme="dark"] .sr-pick { color:#ccc; }
  /* 다크모드 */
  .dark-mode body, [data-theme="dark"] body, body.dark-mode { background:#121212 !important; }
  .dark-mode .sr-head, [data-theme="dark"] .sr-head { background:#1e1e1e; box-shadow:none; }
  /* ★ (2026-11-19 10:51, 펜닐 요청 — fix241 시안 2) 상세 칸 줄이기 — 상세가 화면의 약 40% 안에 들도록 화면 높이에 맞춰 표지 폭을 정함(예전 크기보다 커지지는 않음: 보통 170px·넓은 화면 240px·폰 세로 150px 이 상한)
     폰 세로: 표지를 왼쪽, 제목·정보를 오른쪽(예전엔 위아래로 쌓여 화면의 약 68%) / 폰 가로: 표지 80px + 정보 줄을 옆으로 이어 붙임(예전 약 95%)
     svh 를 모르는 옛 브라우저는 vh 줄을 씀 */
  .sr-cover { flex:0 0 auto; width:clamp(90px, calc((40vh - 70px) * .75), 170px); width:clamp(90px, calc((40svh - 70px) * .75), 170px); }
  @media (min-width:992px) { .sr-cover { width:clamp(90px, calc((40vh - 70px) * .75), 240px); width:clamp(90px, calc((40svh - 70px) * .75), 240px); } }
  @media (max-width:576px) {
    .sr-head { flex-direction:row; align-items:flex-start; gap:14px; padding:12px; }
    :root { --sr-hw:clamp(90px, min(calc((40vh - 70px) * .75), 30vw), 150px); } /* ★ (2026-11-20 06:51, 펜닐 요청 — fix245) 상세 표지 폭을 변수로 — 아래 도서 목록·같은 작가 크기가 이 값을 따름 */
    @supports (height:1svh) { :root { --sr-hw:clamp(90px, min(calc((40svh - 70px) * .75), 30vw), 150px); } }
    .sr-cover { width:var(--sr-hw); }
    .sr-info h1 { font-size:1.1rem; text-align:left; margin:0 0 4px; line-height:1.3; }
    .sr-meta, .sr-pick { text-align:left; font-size:.82rem; margin-bottom:4px; }
    .sr-actions { gap:4px; }
    .sr-actions .btn { padding:.22rem .5rem; font-size:.82rem; }
  }
  @media (orientation:landscape) and (max-height:500px) and (pointer:coarse) {
    .sr-head { gap:14px; padding:10px 12px; }
    :root { --sr-hw:112px; } /* ★ (2026-11-20 06:51, 펜닐 요청 — fix245) 80 → 112px — 80px 이면 도서 목록(표지 크기 설정 ~150px)·같은 작가(~115px)보다 작아 상세가 제일 작게 보였음 */
    .sr-cover { width:var(--sr-hw); }
    .sr-info { display:flex; flex-wrap:wrap; align-items:center; column-gap:10px; row-gap:5px; }
    .sr-info h1 { flex:1 0 100%; font-size:1.15rem; margin:0; }
    .sr-meta, .sr-pick { margin:0; font-size:.85rem; }
    .sr-tbl { margin:0; }
    .sr-tbl:has(dt:nth-of-type(2)) { flex:1 0 100%; } /* 작가·장르·태그 등 두 줄 이상이면 옆에 붙이지 않고 한 줄 통째로(옆에 붙으면 '1권 · 읽음' 이 표 가운데 떠 보였음) */
    .sr-desc { flex:1 0 100%; margin:0; max-height:3.2em; }
    .sr-actions { flex:1 0 100%; margin:2px 0 0; }
  }
  /* ★ (2026-11-20 06:51~06:57, 펜닐 요청 — fix245) 폰(세로·가로) 작품 상세: 상세 표지가 제일 크고, 도서 목록(그리드·목록)과 같은 작가 표지는 같은 크기
     예전엔 도서 목록이 관리자 '표지 크기' 설정(서재와 같은 값)을 그대로 써서 상세보다 크거나(그리드 150px), 목록은 60px 로 작고, 같은 작가는 따로(96~122px)라 셋 비율이 제각각이었음
     서재 목록·태블릿·PC 는 그대로(설정값). 설정 CSS(body .vols-grid … !important)보다 앞서도록 html body 로 */
  @media (max-width:576px), (orientation:landscape) and (max-height:500px) and (pointer:coarse) {
    /* 한 줄 칸 수(--sr-n)를 정하고 도서 목록 그리드·목록 표지·같은 작가가 모두 같은 폭 = (줄 폭 - 간격) ÷ 칸 수 → 줄을 꽉 채우면서 셋이 같은 크기, 상세 표지(약 1.2~1.4배)가 제일 큼
       세로 4칸(390폭 약 84px · 상세 117) / 가로 8칸(844폭 약 94px · 상세 112), 가로 880px 넘으면 9칸 */
    :root { --sr-n:4; }
    #vols, .sr-same-row { container-type:inline-size; }
    html body .vols-grid { grid-template-columns:repeat(var(--sr-n), minmax(0, 1fr)) !important; gap:12px 8px; }
    /* ★ (2026-11-20 14:43, 펜닐 제보 — fix250) 그리드 권 회색 테두리(::before inset -3px)가 칸 밖 3px 에 그려져 상세 칸·목록 보기 선보다 왼쪽·오른쪽으로 3px 튀어나왔음 → 줄 양옆 3px 들여 선 맞춤 — ★ (fix254) 이 규칙은 위 모든 화면 규칙으로 옮김 */
    html body .vols-list .vol-cover { flex:0 0 calc((100cqw - 6px - (var(--sr-n) - 1) * 8px) / var(--sr-n)) !important; width:calc((100cqw - 6px - (var(--sr-n) - 1) * 8px) / var(--sr-n)) !important; height:calc((100cqw - 6px - (var(--sr-n) - 1) * 8px) / var(--sr-n) * 4 / 3) !important; } /* fix250: 그리드·같은 작가와 같은 폭(줄 폭 - 6px) 기준 */
    .sr-same-row { display:flex; overflow-x:auto; gap:8px; padding:3px 3px 9px; margin:-3px 0 0; -webkit-overflow-scrolling:touch; } /* ★ (2026-11-20 14:45, fix250) 양옆 바깥 여백 -3px → 0: 테두리가 상세 칸·도서 목록 선보다 3px 튀어나왔음. 도서 목록 그리드와 같은 폭(줄 폭 - 6px)이 되어 권과 같은 작가 표지 크기도 계속 같음 */
    .sr-same-it { flex:0 0 calc((100cqw - (var(--sr-n) - 1) * 8px) / var(--sr-n)); }
  }
  @media (orientation:landscape) and (max-height:500px) and (pointer:coarse) { :root { --sr-n:8; } }
  @media (orientation:landscape) and (max-height:500px) and (pointer:coarse) and (min-width:880px) { :root { --sr-n:9; } }
  /* ★ (2026-11-20 13:37, 펜닐 요청 — fix248 시안2 '상세 더 크게') 폰 규칙(상세 표지가 제일 크고 도서 목록 그리드·목록 표지와 같은 작가 표지는 같은 크기)을 태블릿(터치 화면, 폭 577px 이상·높이 501px 이상)에도 — 예전엔 태블릿은 설정값이라 권 150px·같은 작가 115~123px 로 서로 달랐음. PC(마우스)는 그대로 */
  @media (min-width:577px) and (min-height:501px) and (pointer:coarse) {
    :root { --sr-n:6; }
    #vols, .sr-same-row { container-type:inline-size; }
    html body .vols-grid { grid-template-columns:repeat(var(--sr-n), minmax(0, 1fr)) !important; gap:14px 10px; }
    html body .vols-list .vol-cover { flex:0 0 calc((100cqw - 6px - (var(--sr-n) - 1) * 10px) / var(--sr-n)) !important; width:calc((100cqw - 6px - (var(--sr-n) - 1) * 10px) / var(--sr-n)) !important; height:calc((100cqw - 6px - (var(--sr-n) - 1) * 10px) / var(--sr-n) * 4 / 3) !important; } /* fix250: 그리드·같은 작가와 같은 폭(줄 폭 - 6px) 기준 */
    .sr-same-row { display:flex; overflow-x:auto; gap:10px; padding:3px 3px 9px; margin:-3px 0 0; -webkit-overflow-scrolling:touch; } /* fix250 같은 이유(태블릿) */
    .sr-same-it { flex:0 0 calc((100cqw - (var(--sr-n) - 1) * 10px) / var(--sr-n)); }
  }
  @media (min-width:577px) and (min-height:501px) and (pointer:coarse) and (orientation:landscape) { :root { --sr-n:8; } }
  /* ★ (2026-11-20 13:37 fix248 시안2) 폰 상세 표지 키움 — 세로 110px~170px(화면 높이 45%·폭 36vw 안), 가로 130px */
  @media (max-width:576px) { :root { --sr-hw:clamp(110px, min(calc((45vh - 70px) * .75), 36vw), 170px); } @supports (height:1svh) { :root { --sr-hw:clamp(110px, min(calc((45svh - 70px) * .75), 36vw), 170px); } } }
  @media (orientation:landscape) and (max-height:500px) and (pointer:coarse) { :root { --sr-hw:130px; } }
  /* ★ (2026-11-19 08:08, 펜닐 요청 — fix235) 위 단추 줄 + 상세 정보 고정, 아래(도서 목록·같은 작가)만 스크롤. 폰처럼 화면이 작으면(상세가 화면을 거의 다 차지) 예전대로 같이 스크롤 */
  /* ★ (2026-11-19 08:13, 펜닐 요청 — fix236) 폰 세로도 고정. 높이 500px 이하(폰 가로·아주 낮은 창)만 예전대로 같이 스크롤 — 예전 조건 (min-width:577px) and (min-height:600px) */
  /* ★ (2026-11-19 08:14, 펜닐 요청 — fix237) 화면 높이 조건(예전 @media (min-height:501px)) 대신, 고정할 부분이 화면에 다 들어가고 아래 목록 자리(150px → fix238: 도서 목록 1.5권)가 남을 때만 고정 — 아래 스크립트가 .is-on 을 붙였다 뗌(돌릴 때·창 크기·고른 권이 바뀔 때 다시 잼) */
  .sr-fix.is-on { position:sticky; top:0; z-index:20; background:#f5f3ef; margin:-10px -12px -12px; padding:10px 12px 12px; } /* 아래 12px 바탕 띠: 고정됐을 때 목록이 상세 바로 밑에 붙어 보이지 않게(바깥 여백 -12px 로 배치는 예전 그대로) */
  .dark-mode .sr-fix.is-on, [data-theme="dark"] .sr-fix.is-on { background:#121212; }
  /* ★ (2026-12-15 02:07, 펜닐 요청 — v2.5.13) 작품 상세 배경(관리자 설정, Mihon 방식) — 고른 권 표지를 흐림 4px·진하기 20%로 옅게 깖. 글자색·단추는 그대로, 상세 칸 흰(다크는 검은) 바탕만 없앰
     위쪽 전체 폭(top) = 위 고정 칸(단추 줄+상세) 뒤에 화면 가로 전체로, 아래로 갈수록 바탕색으로 사라짐 — 고정 칸 바탕색 위에 깔려 스크롤해도 목록이 비치지 않음
     위아래 전체 폭(full) = 화면 전체에 고정해 깖 + 고정 칸에도 같은 크기·같은 자리로 한 장 더(고정 칸 바탕색이 화면 전체 층을 가리므로) — 크기는 아래 스크립트가 --cbg-w/--cbg-h 로 맞춤 */
  body.sr-cbg-top .sr-head, body.sr-cbg-full .sr-head { background:transparent; box-shadow:none; padding-left:5px; padding-right:5px; } /* ★ (2026-12-15 22:53, 펜닐 요청) 세로선 = 칸 테두리가 아니라 테두리 안 이미지 — 목록·격자·같은 작가 표지가 모두 칸 왼쪽에서 5px 안(PC 162.5 · 폰 17, 시험)이라 0 → 5px */ /* ★ (2026-12-15 21:17, 펜닐 요청) 배경이 있으면 위 상세 칸 테두리(칸) 빼고 좌우 안쪽 여백 0 — 표지가 아래 '도서 목록'·목록 왼쪽 선에 맞음 (21:04 판의 반투명 칸·선은 뺌) */
  body.sr-cbg-top .sr-fix:not(.is-on), body.sr-cbg-full .sr-fix:not(.is-on) { position:relative; isolation:isolate; }
  .sr-cbg { position:absolute; top:0; bottom:0; left:50%; width:var(--cbg-w, 100vw); transform:translateX(-50%); overflow:hidden; z-index:-1; pointer-events:none; }
  body.sr-cbg-top .sr-fix:not(.is-on) { margin:-10px -12px 0; padding:10px 12px 12px; } /* ★ (2026-12-15 16:41) 고정 칸이 어두워지므로 고정 안 될 때(낮은 화면)도 위·양옆 여백까지 덮음(종전: 띠만 위로 10px) */
  .sr-cbg > i, .sr-cbgp > i { position:absolute; top:-8px; left:-8px; right:-8px; bottom:-8px; background:var(--cbg-img, none) center top / cover no-repeat; filter:blur(1.5px); opacity:.4; } /* ★ (2026-12-15 11:39, 펜닐 제보 — 너무 안 보임) 흐림 4px·진하기 .2 → 1.5px·.4 (펜닐 예시: 위쪽 약 39%) — 썸네일이 282×400 이라 흐림을 아예 없애면 크게 늘렸을 때 거칠어 1.5px 남김 */
  html[data-cbg-hi] .sr-cbg > i, html[data-cbg-hi] .sr-cbgp > i { filter:none; } /* ★ (2026-12-15 16:41, 펜닐 제보 — 표지보다 많이 흐림) 배경용 큰 그림(thumb.php bg=1, 긴 변 1200)을 받으면 흐림 없이 — 받기 전(썸네일)만 1.5px */
  body.sr-cbg-top .sr-cbg > i { -webkit-mask-image:linear-gradient(to bottom, #000 15%, transparent); mask-image:linear-gradient(to bottom, #000 15%, transparent); } /* ★ (2026-12-15 11:39) 30% 부터 사라지던 것 → 위에서부터 아래로 서서히(예시처럼) */
  body.sr-cbg-full .sr-cbg > i { bottom:auto; height:calc(var(--cbg-h, 100vh) + 16px); }
  body.sr-cbg-full .sr-cbg > i, .sr-cbgp > i { opacity:.3; } /* ★ (2026-12-15 11:39, 펜닐 제보) 위아래 전체 폭 = 화면 전체에 고르게 .3 (펜닐 예시: 약 26~28%) */
  body.sr-cbg-full .sr-fix:not(.is-on) > .sr-cbg { display:none; } /* 고정 안 될 때(낮은 창)는 화면 전체 층이 그대로 보임 */
  /* ★ (2026-12-15 16:41, 펜닐 요청 — 예시처럼 어둡게) 배경이 켜지면 밝은 화면이어도 배경 자리는 어둡게(글자 흰색) — 위쪽 = 고정 칸(.sr-fix)만, 위아래 = 본문 칸(.lib-wrap) 전체.
     PHP 가 그 칸에 dark-mode 표시를 붙여 다크 규칙(css/darkmode.css·이 파일의 '.dark-mode 요소')을 그 안에만 씀 — darkmode.js 는 html·body 표시만 바꾸므로 서로 건드리지 않음 */
  body.sr-cbg-top .sr-cbg { background:linear-gradient(to bottom, #121212 calc(100% - 14px), #f5f3ef); } /* 밝은 화면: 고정 칸 아래 끝 14px 만 바탕색으로 */
  .dark-mode body.sr-cbg-top .sr-cbg, [data-theme="dark"] body.sr-cbg-top .sr-cbg, body.sr-cbg-top.dark-mode .sr-cbg { background:#121212; }
  body.sr-cbg-top .sr-fix.is-on, body.sr-cbg-full .sr-fix.is-on { background:#121212; }
  body.sr-cbg-full { background:#121212 !important; } /* PC 양옆(본문 칸 밖)도 어둡게 — ★ (2026-12-15 20:44, 펜닐 제보) 종전 color:#e0e0e0 도 줬다가 본문 칸 밖의 흰 '정보 편집' 창이 그 글자색을 물려받아 '도서 목록'·'1권'·파일 이름이 거의 흰색(224,224,224)으로 안 보였음 → 뺌(본문 칸은 dark-mode 표시가 글자색을 정함) */
  body.sr-cbg-full .sr-cbg { background:#121212; } /* ★ (2026-12-15 16:41) 종전 #f5f3ef(밝은 화면) — 이제 위아래는 늘 어두움 */ /* 고정 칸 바깥(PC 양옆)에서 화면 전체 층과 두 번 겹쳐 진해지던 것 → 띠 전체에 바탕색을 깔아 화면 전체 층과 똑같이 */
  .dark-mode body.sr-cbg-full .sr-cbg, [data-theme="dark"] body.sr-cbg-full .sr-cbg, body.sr-cbg-full.dark-mode .sr-cbg { background:#121212; }
  .sr-cbgp { position:fixed; top:0; left:0; width:var(--cbg-w, 100%); height:var(--cbg-h, 100%); overflow:hidden; z-index:-1; pointer-events:none; } /* ★ (2026-12-15 16:41) 본문 칸 안 맨 뒤(z-index -1) — 본문 칸이 dark-mode 로 불투명 바탕(#121212 !important)이 되어 종전 자리(본문 칸 뒤)면 가려짐 */
  body.sr-cbg-full .lib-wrap { position:relative; z-index:1; }
  /* ★ (2026-12-15 20:29, 펜닐 제보 — 배경을 켜면 글자·단추가 잘 안 보임) 배경이 켜졌을 때만: 글자 그림자 + 회색 글자 밝게 + 단추 반투명 바탕.
     '1권 · 읽음' 은 다크에서도 #777, 라벨 #aaa, 단추 바탕 투명·테두리 #404040, 이미 본 작품 제목 #888(mc-seen.js) 이라 그림 위에서 묻혔음. 끄면 예전 그대로 */
  body.sr-cbg-top .sr-fix, body.sr-cbg-full .lib-wrap { text-shadow:0 1px 3px rgba(0,0,0,.85), 0 0 1px rgba(0,0,0,.6); }
  body.sr-cbg-top .sr-meta, body.sr-cbg-full .sr-meta, body.sr-cbg-top .sr-tbl dt, body.sr-cbg-full .sr-tbl dt { color:#d2d2d2; }
  body.sr-cbg-top .sr-fix .btn-outline-secondary, body.sr-cbg-full .sr-fix .btn-outline-secondary { background:rgba(0,0,0,.45); border-color:rgba(255,255,255,.38); color:#f0f0f0; }
  body.sr-cbg-top .sr-fix .btn-outline-secondary:hover, body.sr-cbg-full .sr-fix .btn-outline-secondary:hover { background:rgba(0,0,0,.62); border-color:rgba(255,255,255,.55); color:#fff; }
  body.sr-cbg-full .sr-same-it .sr-same-nm { color:#ececec; }
  body.sr-cbg-full a.sr-same-it:not(#mcVisX).mc-vis .sr-same-nm { color:#b8b8b8 !important; } /* 이미 본 작품은 덜 밝게(구분은 남김) */
  body.sr-cbg-full a.vol:not(#mcVisX).mc-vis .vol-name { color:#b8b8b8 !important; } /* ★ (2026-12-15 21:24, 펜닐 제보) 위아래 전체 폭: 읽은(본) 권 이름 '1권' — 다크 #666(js/mc-seen.js)이 그림 위에서 안 보였음 → 같은 작가 작품처럼 덜 밝게(구분은 남김) */
  @media (hover:hover) and (pointer:fine) { body.sr-cbg-full a.vol:not(#mcVisX).mc-vis:hover .vol-name, body.sr-cbg-full a.sr-same-it:not(#mcVisX).mc-vis:hover .sr-same-nm { color:#39c5bb !important; } } /* ★ (2026-12-15 21:24) 위 두 줄이 mc-seen.js 의 마우스 올림 청록(#39c5bb)보다 강해 본 항목에 올려도 안 바뀌던 것(20:29 판에서 생김) — 다시 청록 */
  /* ★ (2026-12-15 20:29, 펜닐 제보 — PC 는 브라우저가 넓어 가로 기준으로 크게 확대됨) 가로가 더 넓은 화면만: 표지를 화면 높이에 맞춰 가운데, 양옆은 같은 그림을 많이 흐리게 —
     가장자리 48px 은 서로 섞임. 그림 폭 = 화면 높이 × 그림 비율(--cbg-ar, 아래 스크립트가 넣음). 세로 화면(폰)은 예전 그대로 */
  @media (min-aspect-ratio: 1/1) {
    .sr-cbg, .sr-cbgp { --cbg-iw:calc(var(--cbg-h, 100vh) * var(--cbg-ar, .7)); }
    .sr-cbg > i, .sr-cbgp > i { background-size:auto var(--cbg-h, 100vh); background-position:center top;
      -webkit-mask-image:linear-gradient(to right, transparent calc(50% - var(--cbg-iw) / 2), #000 calc(50% - var(--cbg-iw) / 2 + 48px), #000 calc(50% + var(--cbg-iw) / 2 - 48px), transparent calc(50% + var(--cbg-iw) / 2));
      mask-image:linear-gradient(to right, transparent calc(50% - var(--cbg-iw) / 2), #000 calc(50% - var(--cbg-iw) / 2 + 48px), #000 calc(50% + var(--cbg-iw) / 2 - 48px), transparent calc(50% + var(--cbg-iw) / 2)); }
    .sr-cbg::before, .sr-cbgp::before { content:""; position:absolute; top:-40px; left:-40px; right:-40px; height:calc(var(--cbg-h, 100vh) + 80px); background:var(--cbg-img, none) center top / cover no-repeat; filter:blur(28px); opacity:.4;
      -webkit-mask-image:linear-gradient(to right, #000 calc(50% - var(--cbg-iw) / 2 + 40px), transparent calc(50% - var(--cbg-iw) / 2 + 88px), transparent calc(50% + var(--cbg-iw) / 2 - 88px), #000 calc(50% + var(--cbg-iw) / 2 - 40px));
      mask-image:linear-gradient(to right, #000 calc(50% - var(--cbg-iw) / 2 + 40px), transparent calc(50% - var(--cbg-iw) / 2 + 88px), transparent calc(50% + var(--cbg-iw) / 2 - 88px), #000 calc(50% + var(--cbg-iw) / 2 - 40px)); }
    body.sr-cbg-full .sr-cbg::before, .sr-cbgp::before { opacity:.3; }
    body.sr-cbg-full .sr-fix:not(.is-on) > .sr-cbg::before { display:none; }
    /* 위쪽 전체 폭: 아래로 서서히 사라짐(종전과 같음) + 가로 섞임 — 두 그라데이션을 겹쳐(intersect) 씀 */
    body.sr-cbg-top .sr-cbg > i {
      -webkit-mask-image:linear-gradient(to bottom, #000 15%, transparent), linear-gradient(to right, transparent calc(50% - var(--cbg-iw) / 2), #000 calc(50% - var(--cbg-iw) / 2 + 48px), #000 calc(50% + var(--cbg-iw) / 2 - 48px), transparent calc(50% + var(--cbg-iw) / 2));
      -webkit-mask-composite:source-in;
      mask-image:linear-gradient(to bottom, #000 15%, transparent), linear-gradient(to right, transparent calc(50% - var(--cbg-iw) / 2), #000 calc(50% - var(--cbg-iw) / 2 + 48px), #000 calc(50% + var(--cbg-iw) / 2 - 48px), transparent calc(50% + var(--cbg-iw) / 2));
      mask-composite:intersect; }
    body.sr-cbg-top .sr-cbg::before { height:auto; bottom:0;
      -webkit-mask-image:linear-gradient(to bottom, #000 15%, transparent), linear-gradient(to right, #000 calc(50% - var(--cbg-iw) / 2 + 40px), transparent calc(50% - var(--cbg-iw) / 2 + 88px), transparent calc(50% + var(--cbg-iw) / 2 - 88px), #000 calc(50% + var(--cbg-iw) / 2 - 40px));
      -webkit-mask-composite:source-in;
      mask-image:linear-gradient(to bottom, #000 15%, transparent), linear-gradient(to right, #000 calc(50% - var(--cbg-iw) / 2 + 40px), transparent calc(50% - var(--cbg-iw) / 2 + 88px), transparent calc(50% + var(--cbg-iw) / 2 - 88px), #000 calc(50% + var(--cbg-iw) / 2 - 40px));
      mask-composite:intersect; }
  }
  /* ★ (2026-12-15 20:44, 펜닐 제보 — 위아래 전체 폭에서 위 고정 칸과 그 아래 그림이 잘리는 선이 보이며 어긋남) 고정 칸 그림을 '고정 칸 기준'으로 따로 계산해 그리던 것 →
     화면 전체 그림과 똑같이 '화면 기준(position:fixed)'으로 그리고 고정 칸 높이만큼만 잘라(clip-path) 보임 — 같은 규칙·같은 자리라 어긋날 수 없음
     (시험 브라우저에선 같은 자리로 계산됐지만 Windows 배율 1.25 흉내에서 경계에 1px 줄이 생겼음). 고정 칸 바깥 양옆은 그림자 띠로 바탕색을 덮어 두 번 겹치지 않게 */
  body.sr-cbg-full .sr-cbg { left:0; right:0; width:auto; transform:none; overflow:visible; clip-path:inset(0 -9999px var(--cbg-cut, 0px) -9999px); background:transparent; }
  body.sr-cbg-full .sr-cbg::after { content:""; position:fixed; top:0; left:0; width:var(--cbg-w, 100vw); height:calc(var(--cbg-hb, var(--cbg-h, 100vh)) + 2px); background:#121212; z-index:-1; } /* ★ (2026-12-15 20:48) 검은 바탕도 그림과 같은 화면 기준 요소로 — 일반 바탕·그림자 띠였을 때 그림과 잘리는 반올림이 달라 경계 한 줄에 그림만 남아 밝은 1px 줄(배율 1.25 시험) */
  body.sr-cbg-full .sr-fix.is-on { background:transparent; } /* ★ (2026-12-15 20:47) 고정 칸의 검은 바탕은 위 그림 층(.sr-cbg)이 대신 — 고정 칸 아래 끝이 픽셀 사이(예: 275.6px)에 걸리면 그 줄 하나가 두 층이 반씩 섞여 어두운 1px 줄이 생겼음(시험: 폰·배율 1.25). 그림 층 아래 끝은 --cbg-cut 으로 화면 픽셀 경계에 맞춤 */
  body.sr-cbg-full .sr-cbg > i { position:fixed; top:-8px; left:-8px; right:auto; bottom:auto; width:calc(var(--cbg-w, 100vw) + 16px); height:calc(var(--cbg-hb, var(--cbg-h, 100vh)) + 10px); }
  @media (min-aspect-ratio: 1/1) { body.sr-cbg-full .sr-cbg::before { position:fixed; top:-40px; left:-40px; right:auto; width:calc(var(--cbg-w, 100vw) + 80px); height:calc(var(--cbg-hb, var(--cbg-h, 100vh)) + 100px); } /* ★ (2026-12-15 21:49) 흐림(28px) 번짐 폭만큼 아래로 더(고정 칸 끝 + 60px) — 끝에 딱 맞추면 흐림이 아래 끝에서 투명하게 번져 PC 경계가 옅어졌음(시험). 평소엔 clip-path 로 고정 칸 끝에서 잘림 */ }
  /* ★ (2026-12-15 21:45, '다시 확인' 검토) 고정 칸 안의 화면 기준 요소(그림·검은 바탕·흐린 양옆) 높이를 고정 칸 아래 끝(--cbg-hb)까지만 — 아이폰·아이패드 WebKit 에
     돌리거나 두 손가락 확대 뒤 clip-path 가 화면 기준 자식을 안 자르는 버그(bugs.webkit.org 221261, 미해결)가 있어, 그때 화면 전체 크기의 검은 바탕이 아래 내용을 다 덮을 수 있었음.
     그림 크기는 '화면 전체를 덮는 크기'를 식으로 적어(요소 높이와 무관) 화면 전체 그림과 똑같이 — 화면 전체 그림도 같은 식(종전 cover 와 같은 값) */
  body.sr-cbg-full .sr-cbg > i, body.sr-cbg-full .sr-cbgp > i { background-size:max(calc(var(--cbg-w, 100vw) + 16px), calc((var(--cbg-h, 100vh) + 16px) * var(--cbg-ar, .7))) auto; }
  @media (min-aspect-ratio: 1/1) {
    body.sr-cbg-full .sr-cbg > i, body.sr-cbg-full .sr-cbgp > i { background-size:auto var(--cbg-h, 100vh); }
    body.sr-cbg-full .sr-cbg::before, body.sr-cbg-full .sr-cbgp::before { background-size:max(calc(var(--cbg-w, 100vw) + 80px), calc((var(--cbg-h, 100vh) + 80px) * var(--cbg-ar, .7))) auto; }
  }
  /* ★ (2026-12-15 20:44, 펜닐 제보 — 도서 목록(목록 보기)에 검은색) 위아래 전체 폭에서 목록 보기 줄 바탕 #1e1e1e → 반투명, 파일 이름 #999 → 밝게 */
  body.sr-cbg-full .vols-list .vol { background:transparent; border-color:transparent; } /* ★ (2026-12-15 21:17, 펜닐 요청) 위아래 전체 폭: 도서 목록(목록 보기) 줄의 바탕·테두리 빼기(선 두께는 남겨 크기·위치 그대로, 고른·본·마우스 표시는 그대로) — 20:44 판의 반투명 바탕 대신 */
  body.sr-cbg-full .vols-list a .vol-file:not(#_) { color:#cfcfcf !important; } /* ★ (2026-12-15 20:47) css/darkmode.css 의 '.dark-mode a .vol-file:not(#_)' (#9aa0a6 !important) 가 이겨 안 바뀌었음 */
  .dark-mode .sr-desc, [data-theme="dark"] .sr-desc { color:#ccc; }
  .dark-mode .sr-tbl dt, [data-theme="dark"] .sr-tbl dt { color:#aaa; }
  .dark-mode .chip-author, [data-theme="dark"] .chip-author { background:#1a2a45; border-color:#34507f; color:#9ec1ff !important; }
  .dark-mode .chip-group, [data-theme="dark"] .chip-group { background:#17331f; border-color:#2f6b40; color:#9be3b0 !important; }
  .dark-mode .chip-genre, [data-theme="dark"] .chip-genre { background:#3c1f1c; border-color:#6e3a33; color:#ffb4a8 !important; }
  .dark-mode .chip-tag, [data-theme="dark"] .chip-tag { background:#26292d; border-color:#454a50; color:#ddd !important; }
  .dark-mode .vols-list .vol, [data-theme="dark"] .vols-list .vol { border-color:#333; }
  /* ★ (2026-11-18 12:16, 펜닐 요청 — fix196) 권 목록 보기 칸 테두리 — 북마크 목록 보기(.bm-list .bm-item)와 같은 카드(흰 바탕·1px #e6e8eb·모서리 8px·칸 사이 8px). 줄 구분선 대신
     고른 권(.is-pick 주황 2px 테두리, fix216·217) · 주황 테두리(js/mc-seen.js)는 북마크 목록처럼 카드 바깥 2px 띄운 2px 선으로 맞춤 */
  .vols-list { display:flex; flex-direction:column; gap:8px; }
  .vols-list .vol { background:#fff; border:1px solid #e6e8eb; border-radius:8px; padding:8px; }
  .dark-mode .vols-list .vol, [data-theme="dark"] .vols-list .vol { background:#1e1e1e; }
  /* ★ (2026-11-18 22:59, 펜닐 요청 — fix217) 목록 보기 주황(본 항목·마우스)은 칸 바깥 2px 띄우지 않고 회색 테두리 바로 위에(예전 inset:-4px) */
  .vols-list .vol.mc-viewed::after { inset:-1px; border-radius:8px; }
  @media (hover:hover) and (pointer:fine) { .vols-list .vol:hover::after { inset:-1px; border-radius:8px; } }
  .dark-mode .lib-view-btn, [data-theme="dark"] .lib-view-btn { background:#1e1e1e; border-color:#444; color:#bbb; }
  .dark-mode .lib-view-btn.active, [data-theme="dark"] .lib-view-btn.active { background:#3a3a3a; color:#eee; }
  #scrollTopBtn { position:fixed; bottom:90px; right:20px; z-index:9999; font-size:18px; background-color:rgba(0,0,0,.3); color:#fff; border:none; border-radius:50%; width:40px; height:40px; padding:0; cursor:pointer; outline:none; display:flex; align-items:center; justify-content:center; }
  #scrollTopBtn:hover { background-color:rgba(0,0,0,.5); }
  /* ★ (2026-11-20 16:25, 펜닐 요청 — fix255) 썸네일과 테두리 사이 여백을 폴더 목록 파일 카드(그리드: 테두리 1px 안쪽 4px)와 같게 — 그리드·목록 모두 4px
     작품 상세: 그리드 권·같은 작가는 회색 선이 표지 밖 3px(여백 2px) → 5px(여백 4px, 서재와 같음 · 모서리 7px). 본 항목·고른 권 주황 선도 같은 자리
     선이 5px 나가므로 칸 사이 가로 간격 8·10px → 12px(서재 fix194 와 같음 — 이웃 선끼리 겹치지 않게), 줄 양옆 들임 3 → 5px(선 맞춤 — fix255·256 은 폰·태블릿만, ★ fix257 부터 PC 도)
     폰·태블릿: 권(그리드·목록 표지)·같은 작가 표지가 계속 같은 크기가 되도록 폭 계산도 같은 값으로 / 목록 보기 칸 안 여백 8 → 4px */
  .vols-grid .vol::before, .sr-same-it::before { inset:-5px; border-radius:7px; }
  .vols-grid .vol.is-pick::before { inset:-5px; border-radius:7px; }
  .vols-grid .vol.mc-viewed::after, .sr-same .sr-same-row .sr-same-it.mc-viewed::after { inset:-5px; border-radius:7px; }
  @media (hover:hover) and (pointer:fine) { .vols-grid .vol:hover::after, .sr-same .sr-same-row .sr-same-it:hover::after { inset:-5px; border-radius:7px; } }
  #vols.vols-grid { padding:0 5px; } /* ★ (2026-11-20 20:55, 펜닐 요청 — fix257) PC 도 다시 양옆 5px 들여 상세 칸 선과 맞춤(관리자 표지 크기 135px 고정 칸이면 1176px 줄에 8칸 그대로). 아래 fix255 설명은 기록 — 표지 크기 설정이 없으면(최소 120px 늘어나는 칸) 1200px 이상에서 9 → 8칸 / fix255: PC 는 양옆 들임 없음 — fix254 의 PC 3px 들임 때문에 기본 표지 설정(최소 120px)에서 한 줄 9칸이 8칸이 됐음(줄 폭 1176px = 9칸이 딱 맞는 폭). 칸 수를 지키려 PC 는 예전처럼(선이 칸 밖에 나옴), 칸 수가 정해진 폰·태블릿만 아래에서 5px 들임 */
  /* [기록 — ★ fix257 에서 PC 도 다시 들임(아래 5px)] .sr-same-row 양옆 들임은 폰·태블릿(아래, 한 줄 칸 수 고정)만 — ★ (2026-11-20 16:49, fix256) PC 같은 작가 격자도 들이면 창 폭이 경계 근처일 때 한 칸 줄었음(예: 622px 5 → 4칸). PC 는 예전처럼 들임 없음 */
  .sr-same-row { padding-left:5px; padding-right:5px; } /* ★ (2026-11-20 20:55 fix257) PC 도 양옆 5px(권 그리드와 같은 줄 폭 → 같은 칸 수·같은 크기) */
  .sr-same-row { grid-auto-flow:column; grid-template-rows:auto; grid-auto-columns:minmax(120px, 1fr); overflow-x:auto; padding-top:5px; padding-bottom:5px; margin-top:-5px; } /* ★ (2026-12-14 21:21, 펜닐 요청 — v2.5.13) PC 같은 작가도 한 줄(넘치면 옆으로 — 아래 점·마우스 끌기는 js/mc-hdots.js). 칸 폭은 위 격자 칸과 같게(관리자 표지 크기면 function.php 가 같은 값), 위아래 5px 는 회색 선이 줄 틀에 잘리지 않게. 폰·태블릿은 아래 규칙이 덮음(flex) */
  .vols-list .vol { padding:4px; }
  @media (max-width:576px), (orientation:landscape) and (max-height:500px) and (pointer:coarse) {
    #vols.vols-grid { padding:0 5px; }
    html body .vols-grid { gap:12px 12px; }
    html body .vols-list .vol-cover { flex:0 0 calc((100cqw - 10px - (var(--sr-n) - 1) * 12px) / var(--sr-n)) !important; width:calc((100cqw - 10px - (var(--sr-n) - 1) * 12px) / var(--sr-n)) !important; height:calc((100cqw - 10px - (var(--sr-n) - 1) * 12px) / var(--sr-n) * 4 / 3) !important; }
    .sr-same-row { gap:12px; padding:5px 5px 9px; margin:-5px 0 0; }
    .sr-same-it { flex:0 0 calc((100cqw - (var(--sr-n) - 1) * 12px) / var(--sr-n)); }
  }
  @media (min-width:577px) and (min-height:501px) and (pointer:coarse) {
    #vols.vols-grid { padding:0 5px; }
    html body .vols-grid { gap:14px 12px; }
    html body .vols-list .vol-cover { flex:0 0 calc((100cqw - 10px - (var(--sr-n) - 1) * 12px) / var(--sr-n)) !important; width:calc((100cqw - 10px - (var(--sr-n) - 1) * 12px) / var(--sr-n)) !important; height:calc((100cqw - 10px - (var(--sr-n) - 1) * 12px) / var(--sr-n) * 4 / 3) !important; }
    .sr-same-row { gap:12px; padding:5px 5px 9px; margin:-5px 0 0; }
    .sr-same-it { flex:0 0 calc((100cqw - (var(--sr-n) - 1) * 12px) / var(--sr-n)); }
  }
</style>
<?php // ★ (2026-10-31) 관리자 '라이브러리' 썸네일 크기(없으면 예전처럼 '즐겨찾기 책장' 값) — 정수 px만 들어감
$_mc_thumb_css = function_exists('mc_thumb_layout_css') ? mc_thumb_layout_css('series') : ''; if ($_mc_thumb_css !== ''): ?>
<style id="mcThumbLayout"><?php echo $_mc_thumb_css; ?></style>
<?php endif; ?>
<?php if (function_exists('mc_icons_script')) echo mc_icons_script(); /* ★ (2026-11-05 23:15) 아이콘 변환을 본문보다 먼저 시작 — 예전 이모지가 잠깐 보였다가 바뀌던 것(페이지 끝의 같은 스크립트는 다시 실행되지 않음) */ ?>
</head>
<body<?php if ($sr_cbg !== 'off') echo ' class="sr-cbg-' . $sr_cbg . '"'; /* ★ (2026-12-15 02:07, 펜닐 요청 — v2.5.13) 작품 상세 배경 */ ?>>
<div class="lib-wrap<?php if ($sr_cbg === 'full') echo ' dark-mode'; /* ★ (2026-12-15 16:41) 위아래 전체 폭 = 본문 칸 전체를 다크 규칙으로 */ ?>">
<?php if ($sr_cbg === 'full'): ?><div class="sr-cbgp" aria-hidden="true"><i></i></div><?php endif; // ★ (2026-12-15 16:41) 본문 칸 밖 → 안 맨 앞으로 옮김 ?>
<?php if ($db && $series): ?><div class="sr-fix<?php if ($sr_cbg === 'top') echo ' dark-mode'; /* ★ (2026-12-15 16:41) 위쪽 전체 폭 = 고정 칸만 다크 규칙으로 */ ?>"><?php endif; // ★ (2026-11-19 08:08, 펜닐 요청 — fix235) 위 단추 줄 + 상세 정보를 위에 고정(아래 목록만 스크롤) ?>
<?php if ($sr_cbg !== 'off'): ?><div class="sr-cbg" aria-hidden="true"><i></i></div><?php endif; // ★ (2026-12-15 02:07, 펜닐 요청 — v2.5.13) 작품 상세 배경 ?>
  <div class="lib-top">
    <a id="libBack" class="btn btn-sm btn-outline-secondary" href="browse.php<?php echo $bidx_query; /* ★ (2026-11-12 23:11 fix132) 기본 = 서재(들어온 목록을 알면 mc_up_back_js 가 그 목록으로 바꿈) */ ?>">← <?php echo __h('fav_shelf_back'); ?></a>
    <a class="btn btn-sm btn-outline-secondary" href="browse.php<?php echo $bidx_query; ?>"><?php echo mc_lib_glyph_svg(16, ' style="vertical-align:-3px"'); /* ★ (2026-11-20 11:04 fix246) 서재 아이콘 = 우드톤 책장 / ★ (11:22 fix247) 바탕 없이 책 그림만 */ ?> <?php echo __h('lib_browse'); ?></a><?php // ★ (2026-11-04 00:29) 서재 아이콘(다른 화면과 같게, 예전 🔎) / ★ (2026-11-04 09:40) 📚 이모지는 다른 그림(세로줄 넷)으로 바뀌어 browse 서재 제목과 같은 '꽂힌 책' 선 그림으로 ?>
    <span class="spacer"></span>
  </div>

<?php if (!$db): ?>
  <div class="lib-empty"><?php echo __h('lib_no_sqlite'); ?></div>
<?php elseif (!$series): ?>
  <div class="lib-empty"><?php echo __h('lib_series_not_found'); ?>
    <?php if ($from_path !== '' && mc_lib_can_access($bidx, $from_path)): ?>
      <div class="mt-3"><a class="btn btn-primary btn-sm" href="<?php echo h(mc_lib_view_url($bidx, $from_path)); ?>"><?php echo __h('lib_open_viewer'); ?></a></div>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="sr-head">
    <div class="sr-cover"><img id="srCover" src="<?php echo h($cover); ?>" alt="" onerror="this.style.visibility='hidden'"></div>
    <div class="sr-info">
      <h1 id="srName"><?php echo h($series['name']); ?><?php if ($series['status'] !== '' && isset($status_label[$series['status']])): ?><span class="sr-status <?php echo h($series['status']); ?>"><?php echo h($status_label[$series['status']]); ?></span><?php endif; ?></h1>
      <div class="sr-meta"><?php echo __h('lib_vol_count', count($vols)); ?> · <?php echo __h('lib_read_count', $read_count, count($vols)); ?></div>
      <?php if ($sr_pickable): ?><div class="sr-pick" id="srPick" hidden><span class="sr-pick-l"><?php echo __h('lib_pick_sel'); ?></span> <b class="sr-pick-nm"></b> <span class="sr-pick-hint">· <?php echo __h('lib_pick_hint'); ?></span></div><?php endif; ?>
      <?php
        // ★ (2026-11-02 21:48) 서재에서 다른 폴더 하나를 골라 둔 채면 '전체'로 — 그 폴더 범위로 찾아 0건·칩 없음이 됐음.
        //   전체·이 폴더를 보던 중이면 범위를 건드리지 않음(scope 는 세션에 기억되므로 늘 붙이면 보던 범위가 바뀜)
        $__ss = $_SESSION['mc_lib_scope'] ?? 'all';
        $__chip_scope = (is_string($__ss) && $__ss !== 'all' && $__ss !== (string)(int)$bidx) ? '&amp;scope=all' : '';
      ?>
      <dl class="sr-tbl"><?php // ★ (2026-11-12 21:22 시안 10 · fix131) 라벨:값 표 — 값은 종전 칩 그대로(누르면 서재에서 같은 작가·태그 찾기), 빈 칸은 줄을 만들지 않음 / ★ (2026-11-12 23:12 fix132) 파일 줄 뺌 ?>
      <?php foreach (['author' => 'lib_author', 'group' => 'lib_group', 'genre' => 'lib_genre', 'tag' => 'lib_tag'] as $kind => $lk): if (empty($terms[$kind])) continue; ?>
        <dt><?php echo __h($lk); ?></dt>
        <dd><?php foreach ($terms[$kind] as $t): ?><a class="chip chip-<?php echo $kind; ?>" href="browse.php?<?php echo $kind; ?>=<?php echo (int)$t['id']; ?>&amp;bidx=<?php echo (int)$bidx; ?><?php echo $__chip_scope; ?>"><?php echo h($t['name']); ?></a><?php endforeach; ?></dd>
      <?php endforeach; ?>
      </dl>
      <?php if (trim($series['description']) !== ''): ?><div class="sr-desc"><?php echo h($series['description']); ?></div><?php endif; ?>
      <div class="sr-actions">
        <?php if ($sr_pickable): ?><a id="srPickOpen" class="btn btn-success btn-sm" href="#" hidden></a><?php endif; ?>
        <?php /* ★ (2026-11-13 00:03, 펜닐 요청 — fix133) '이어보기'·'처음부터' 단추 뺌 — 뷰어 설정 '이어보기'를 꺼도 여기서 열면 이어 봤음(서재 기록의 쪽을 주소에 붙였음). 이제 어느 쪽부터 열지는 뷰어 설정대로 */ ?>
        <?php if ($first): ?>
          <a id="srFolder" class="btn btn-outline-secondary btn-sm" href="index.php?dir=<?php echo encode_url($first['folder']); ?>&amp;bidx=<?php echo (int)$first['bidx']; ?>">📁 <?php echo __h('lib_open_folder'); ?></a>
        <?php endif; ?>
        <?php if ($is_admin): ?>
          <button type="button" class="btn btn-outline-dark btn-sm" id="srEditBtn">✏️ <?php echo __h('lib_edit'); ?></button>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div><?php /* fix235 .sr-fix 끝 */ ?>
<?php if ($sr_cbg !== 'off'): ?>
<script>
// ★ (2026-12-15 02:07, 펜닐 요청 — v2.5.13) 작품 상세 배경 = 위 표지(#srCover)와 같은 그림 — 권을 고르면 표지가 바뀌므로 지켜보다 같이 바꿈(표지를 못 읽으면 배경도 비움)
//   --cbg-w/--cbg-h = 스크롤 바를 뺀 화면 크기 — 위쪽 띠가 가로 스크롤 바를 만들지 않게 + 위아래 전체 폭에서 고정 칸 그림과 화면 전체 그림이 똑같이 겹치게
(function () {
  var cov = document.getElementById('srCover'), de = document.documentElement; if (!cov) return;
  // ★ (2026-12-15 16:41, 펜닐 제보 — 표지보다 많이 흐림) 먼저 지금 썸네일로 바로 깔고, 같은 주소 + &bg=1(배경용 큰 그림, 긴 변 1200)을 받으면 바꿔 끼움(흐림 없이 — html[data-cbg-hi]).
  //   그사이 권을 바꿨거나 큰 그림을 못 만들어 썸네일이 왔으면(긴 변 500 미만) 그대로 둠
  var seq = 0;
  function img() {
    var u = cov.getAttribute('src') || '', ok = !!u && cov.style.visibility !== 'hidden', my = ++seq;
    de.style.setProperty('--cbg-img', ok ? 'url(' + JSON.stringify(cov.src) + ')' : 'none');
    de.removeAttribute('data-cbg-hi');
    if (!ok || !/thumb\.php\?/.test(cov.src)) return;
    var big = cov.src + '&bg=1', im = new Image();
    im.onload = function () {
      if (my !== seq) return;
      if (im.naturalWidth > 0 && im.naturalHeight > 0) de.style.setProperty('--cbg-ar', String(im.naturalWidth / im.naturalHeight)); // ★ (2026-12-15 20:29) 넓은 화면에서 그림 폭 = 화면 높이 × 이 비율(썸네일을 못 받아도 비율은 같음)
      if (Math.max(im.naturalWidth, im.naturalHeight) < 500) return;
      de.style.setProperty('--cbg-img', 'url(' + JSON.stringify(big) + ')'); de.setAttribute('data-cbg-hi', '1');
    };
    im.src = big;
  }
  function size() { de.style.setProperty('--cbg-w', de.clientWidth + 'px'); de.style.setProperty('--cbg-h', de.clientHeight + 'px'); cut(); }
  // ★ (2026-12-15 20:47) 위아래 전체 폭: 고정 칸 그림 층 아래 끝을 화면 픽셀 경계로 내림(배율 1.25 등에서 반 픽셀 섞임 줄 방지) — 고정 칸 크기가 바뀌면 다시
  var fx = document.body.classList.contains('sr-cbg-full') ? document.querySelector('.sr-fix') : null;
  function cut() { if (!fx) return; var b = fx.getBoundingClientRect().bottom, r = window.devicePixelRatio || 1, sn = Math.floor(b * r + 0.001) / r; de.style.setProperty('--cbg-cut', Math.max(0, b - sn).toFixed(3) + 'px'); de.style.setProperty('--cbg-hb', b.toFixed(3) + 'px'); /* ★ (2026-12-15 21:45 · 21:50) 고정 칸 아래 끝(실제 값) — 위 화면 기준 요소는 여기서 2px 더 길게, 정확한 끝은 clip-path(--cbg-cut)가 자름(요소 끝과 자르는 선이 겹치면 배율 1.25 경계에 줄이 생겼음) */ }
  if (fx && window.ResizeObserver) new ResizeObserver(cut).observe(fx, { box: 'border-box' }); // ★ (2026-12-15 21:48) 바깥 크기로 — 기본(안쪽 내용 크기)은 '고정됨(is-on)'으로 아래 여백 12px 만 늘 때 못 알아채 고정 칸 끝을 12px 짧게(421 ↔ 433) 잡았음(시험)
  if (fx && window.MutationObserver) new MutationObserver(cut).observe(fx, { attributes: true, attributeFilter: ['class'] }); // ★ (2026-12-15 21:48) 고정됨 표시가 바뀔 때도(바깥 크기 감시를 모르는 옛 브라우저 대비)
  img(); size();
  if (window.MutationObserver) new MutationObserver(img).observe(cov, { attributes: true, attributeFilter: ['src', 'style'] });
  cov.addEventListener('error', function () { de.style.setProperty('--cbg-img', 'none'); });
  window.addEventListener('resize', size);
})();
</script>
<?php endif; ?>
<script>
// ★ (2026-11-19 08:14, 펜닐 요청 — fix237) 고정할 부분(위 단추 줄+상세)이 화면에 다 들어가고 목록 자리 150px 이 남으면 고정, 아니면 예전대로 같이 스크롤
(function () {
  var fx = document.querySelector('.sr-fix'); if (!fx) return;
  var top = fx.querySelector('.lib-top'), hd = fx.querySelector('.sr-head'); if (!top || !hd) return;
  // ★ (2026-11-19 08:17, 펜닐 요청 — fix238) 남는 자리 150px 고정값 → 도서 목록이 1.5권(그리드는 1.5줄) 보일 만큼 남을 때만 고정. 권 한 칸 높이는 지금 보기(그리드·목록)에서 첫 권을 재서 씀
  // ★ (2026-11-19 08:30, 펜닐 요청 — fix239) 기기·화면 방향·보기에 맞춰 알아서:
  //   목록 보기(한 줄에 1권) → 1.5권 자리 / 그리드(한 줄에 2권 이상) → 한 줄(표지 다 보이는 2권 이상) 자리. 예전(fix238)은 그리드도 1.5줄이라 한 줄에 3권이 다 보이는 폰 세로 그리드가 고정 안 됐음
  function room() {
    var box = document.getElementById('vols'), vs = box ? box.querySelectorAll('a.vol') : [];
    if (!vs.length) return 150;
    var r0 = vs[0].getBoundingClientRect(), cols = 1;
    for (var i = 1; i < vs.length && i < 50; i++) { var r = vs[i].getBoundingClientRect(); if (!r.height) continue; if (Math.abs(r.top - r0.top) > 2) break; cols++; } // 첫 줄에 놓인 권 수
    var g = parseFloat(getComputedStyle(box).rowGap) || 0;
    return cols >= 2 ? r0.height + g : (r0.height + g) * 1.5;
  }
  //   화면 높이는 주소창이 보일 때 기준(100svh)으로 잼 — 폰에서 스크롤하며 주소창이 숨었다 나타날 때마다 고정이 켜졌다 꺼지며 상세가 튀지 않게(지원 안 하는 브라우저는 innerHeight)
  var probe = document.createElement('div');
  probe.style.cssText = 'position:fixed;left:0;top:0;width:0;height:100svh;visibility:hidden;pointer-events:none';
  document.body.appendChild(probe);
  function vh() { var p = probe.getBoundingClientRect().height; return p > 0 ? Math.min(p, window.innerHeight) : window.innerHeight; }
  function chk() {
    var h = hd.getBoundingClientRect().bottom - top.getBoundingClientRect().top + 22; // 위 10 + 아래 12 바탕 띠
    var on = h + room() <= vh();
    fx.classList.toggle('is-on', on);
    // ★ (2026-11-19 08:38, 점검 3 — fix240) 고정 중엔 화면 맨 위 '가려진 띠'(고정 부분 높이)를 브라우저에 알려 줌 — 키보드 Shift+Tab 으로 위 권으로 갈 때 그 권이 상세 밑에 숨지 않게(fix235 부터 생긴 문제, 원본은 숨지 않음)
    document.documentElement.style.scrollPaddingTop = on ? Math.ceil(h) + 'px' : '';
  }
  function start() {
    chk();
    window.addEventListener('resize', chk);
    window.addEventListener('orientationchange', function () { setTimeout(chk, 200); });
    if (window.ResizeObserver) { var ro = new ResizeObserver(chk); ro.observe(hd); var box = document.getElementById('vols'); if (box) ro.observe(box); } // 상세 높이·보기 바꾸기(그리드↔목록)·중복 보기 때 다시 잼
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start(); // 도서 목록(#vols)이 이 스크립트 뒤에 있어서
})();
</script>

  <div class="vol-bar">
    <h2><?php echo __h('lib_volumes'); ?></h2>
    <?php if ($dup_extra > 0): ?>
    <label class="vol-duptoggle mb-0" title="<?php echo __h('lib_dup_help'); ?>"><input type="checkbox" id="volShowDups"> <?php echo __h('lib_dup_show', $dup_extra); ?></label>
    <?php endif; ?>
    <select id="volSort" class="form-control form-control-sm" style="width:auto;" aria-label="<?php echo __h('fav_shelf_sort'); ?>">
      <option value="asc"><?php echo __h('lib_sort_asc'); ?></option>
      <option value="desc"><?php echo __h('lib_sort_desc'); ?></option>
    </select>
    <button type="button" class="lib-view-btn" data-view="grid" title="<?php echo __h('fav_shelf_view_grid'); ?>" aria-label="<?php echo __h('fav_shelf_view_grid'); ?>"><svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M1 2.5A1.5 1.5 0 0 1 2.5 1h3A1.5 1.5 0 0 1 7 2.5v3A1.5 1.5 0 0 1 5.5 7h-3A1.5 1.5 0 0 1 1 5.5v-3zM2.5 2a.5.5 0 0 0-.5.5v3a.5.5 0 0 0 .5.5h3a.5.5 0 0 0 .5-.5v-3a.5.5 0 0 0-.5-.5h-3zm6.5.5A1.5 1.5 0 0 1 10.5 1h3A1.5 1.5 0 0 1 15 2.5v3A1.5 1.5 0 0 1 13.5 7h-3A1.5 1.5 0 0 1 9 5.5v-3zm1.5-.5a.5.5 0 0 0-.5.5v3a.5.5 0 0 0 .5.5h3a.5.5 0 0 0 .5-.5v-3a.5.5 0 0 0-.5-.5h-3zM1 10.5A1.5 1.5 0 0 1 2.5 9h3A1.5 1.5 0 0 1 7 10.5v3A1.5 1.5 0 0 1 5.5 15h-3A1.5 1.5 0 0 1 1 13.5v-3zm1.5-.5a.5.5 0 0 0-.5.5v3a.5.5 0 0 0 .5.5h3a.5.5 0 0 0 .5-.5v-3a.5.5 0 0 0-.5-.5h-3zm6.5.5A1.5 1.5 0 0 1 10.5 9h3a1.5 1.5 0 0 1 1.5 1.5v3a1.5 1.5 0 0 1-1.5 1.5h-3A1.5 1.5 0 0 1 9 13.5v-3zm1.5-.5a.5.5 0 0 0-.5.5v3a.5.5 0 0 0 .5.5h3a.5.5 0 0 0 .5-.5v-3a.5.5 0 0 0-.5-.5h-3z"/></svg></button>
    <button type="button" class="lib-view-btn" data-view="list" title="<?php echo __h('fav_shelf_view_list'); ?>" aria-label="<?php echo __h('fav_shelf_view_list'); ?>"><svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5 11.5a.5.5 0 0 1 .5-.5h9a.5.5 0 0 1 0 1h-9a.5.5 0 0 1-.5-.5zm0-4a.5.5 0 0 1 .5-.5h9a.5.5 0 0 1 0 1h-9a.5.5 0 0 1-.5-.5zm0-4a.5.5 0 0 1 .5-.5h9a.5.5 0 0 1 0 1h-9a.5.5 0 0 1-.5-.5zm-3 1a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm0 4a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm0 4a1 1 0 1 0 0-2 1 1 0 0 0 0 2z"/></svg></button>
  </div>

  <div id="vols" class="vols-grid">
  <?php
  // 표시 이름 ★ (2026-10-29): 권 표기 통일(v1·1巻·01 → 1권, ch12·12話 → 12화) — 부제는 붙이지 않음(번외·외전만), 번호 없는 본편은 1권, 그 밖은 부제·제목(원본 파일명·폴더는 목록 보기 아래 줄)
  $vol_name = function ($v) use ($implicit_one) { return mc_lib_vol_title($v, $implicit_one); };
  // ★ (2026-11-04 01:28) HTML 로 돌려줌 — 파일명·폴더 이름만 mc-noico 로 감싸고 일부러 넣은 📁 는 아이콘으로(통째로 감쌌더니 📁 도 컬러 이모지로 남았음)
  $vol_file = function ($v, $is_copy) {
      $t = '<span class="mc-noico">' . h($v['filename']) . '</span>';
      if ((int)($v['pages'] ?? 0) > 0) $t .= ' · ' . h(__('lib_pages', (int)$v['pages']));
      $t .= ' · 📁 <span class="mc-noico">' . h($v['folder'] === '' ? '/' : $v['folder']) . '</span>'; // ★ (2026-10-29) 목록 보기 아래 줄: 실제 파일명 · 쪽수 · 폴더 경로(사본이 아니어도)
      return $t;
  };
  foreach ($vols as $i => $v):
      $name = $vol_name($v);
      $url = mc_lib_view_url((int)$v['bidx'], $v['path']); // ★ (2026-11-13 00:03 fix133) 서재 기록의 쪽(#imageN)을 붙이지 않음 — 뷰어 설정 '이어보기'를 꺼도 이어 봤던 것. 켜져 있으면 뷰어가 자기 기록으로 이어 봄
      $ncopy = count($v['_copies']);
  ?>
    <a class="vol" data-i="<?php echo (int)$i; ?>" data-j="0" href="<?php echo h($url); ?>" title="<?php echo h($v['filename']); ?>" data-dir="index.php?dir=<?php echo encode_url($v['folder']); ?>&amp;bidx=<?php echo (int)$v['bidx']; ?>">
      <div class="vol-cover">
        <img src="<?php echo h(mc_lib_thumb_url((int)$v['bidx'], $v['path'])); ?>" alt="" loading="lazy" decoding="async" onerror="this.style.visibility='hidden'">
        <?php if ($v['_fin']): ?><span class="vol-fin" title="<?php echo __h('lib_finished'); ?>">✓</span><?php endif; ?>
        <?php if ($ncopy > 1): /* ★ (2026-11-19 00:01 fix225) 왼쪽 위 묶음 */ ?><span class="vol-tl"><span class="vol-dupn" title="<?php echo __h('lib_dup_badge', $ncopy); ?>">×<?php echo (int)$ncopy; ?></span></span><?php endif; ?>
        <?php if (!empty($sr_fav[(int)$v['bidx'] . '|' . $v['path']])) echo $sr_favr; /* ★ (2026-11-19 00:09, 펜닐 요청 — fix226) ⭐ 는 오른쪽 위(×N·사본은 왼쪽 위 — 서재 카드·북마크처럼 양쪽으로) */ ?>
        <?php if ($v['_pct'] > 0 && !$v['_fin']): ?><div class="vol-prog"><span style="width:<?php echo (int)$v['_pct']; ?>%"></span></div><?php endif; ?>
      </div>
      <div class="vol-text">
        <div class="vol-name"><?php echo h($name); ?><?php if ($v['_pct'] > 0 && !$v['_fin']): ?><span class="vol-pct"><?php echo (int)$v['_pct']; ?>%</span><?php endif; ?></div>
        <div class="vol-file"><?php echo $vol_file($v, $ncopy > 1); ?></div><?php // ★ (2026-11-04 00:29) 파일 이름 속 이모지는 그대로(위 $vol_file 이 h() 처리) ?>
        <div class="vol-chips"><?php // ★ (2026-11-04 17:56) 목록 보기: 표지 위 ✓·×2 대신 제목 아래 한 줄(그리드 보기는 표지 위 그대로) ?><?php if ($v['_fin']): ?><span class="vol-cf badge">✓ <?php echo __h('lib_finished'); ?></span><?php endif; ?><?php if ($ncopy > 1): ?><span class="vol-cd badge" title="<?php echo __h('lib_dup_badge', $ncopy); ?>">×<?php echo (int)$ncopy; ?></span><?php endif; ?></div>
      </div>
    </a>
    <?php foreach (array_slice($v['_copies'], 1) as $j => $c): // 같은 책의 다른 사본 — '사본도 보기'를 켰을 때만 보임 ?>
    <a class="vol vol-copy" data-i="<?php echo (int)$i; ?>" data-j="<?php echo (int)$j + 1; ?>" href="<?php echo h(mc_lib_view_url((int)$c['bidx'], $c['path'])); ?>" title="<?php echo h($c['filename']); ?>" data-dir="index.php?dir=<?php echo encode_url($c['folder']); ?>&amp;bidx=<?php echo (int)$c['bidx']; ?>">
      <div class="vol-cover">
        <img src="<?php echo h(mc_lib_thumb_url((int)$c['bidx'], $c['path'])); ?>" alt="" loading="lazy" decoding="async" onerror="this.style.visibility='hidden'">
        <span class="vol-tl"><span class="vol-copytag"><?php echo __h('lib_dup_copy'); ?></span></span>
        <?php if (!empty($sr_fav[(int)$c['bidx'] . '|' . $c['path']])) echo $sr_favr; /* fix226 오른쪽 위 */ ?>
      </div>
      <div class="vol-text">
        <div class="vol-name"><?php echo h($vol_name($c)); ?></div>
        <div class="vol-file"><?php echo $vol_file($c, true); ?></div>
      </div>
    </a>
    <?php endforeach; ?>
  <?php endforeach; ?>
  </div>
  <?php if ($same): ?>
  <div class="sr-same"><?php // ★ (2026-11-12 21:22 시안 10 · fix131) 같은 작가(없으면 같은 그룹)의 다른 작품 — 볼 수 있는 것만 12개 ?>
    <h2><?php echo __h('lib_same_author'); ?></h2>
    <div class="sr-same-row">
    <?php foreach ($same as $s): ?>
      <a class="sr-same-it" href="series.php?sid=<?php echo (int)$s['id']; ?>&amp;bidx=<?php echo (int)$s['bidx']; ?>" title="<?php echo h($s['name']); ?>">
        <div class="vol-cover"><img src="<?php echo h(mc_lib_thumb_url((int)$s['bidx'], $s['path'])); ?>" alt="" loading="lazy" decoding="async" onerror="this.style.visibility='hidden'"><?php if (!empty($sr_fav_sids[(int)$s['id']])) echo $sr_favm; /* fix222 */ ?></div>
        <div class="sr-same-nm"><?php echo h($s['name']); ?></div>
      </a>
    <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>
<?php endif; ?>
</div>

<button id="scrollTopBtn" title="<?php echo __h('ui_scroll_top'); ?>" style="display:none;">▲</button>

<?php if ($series && $is_admin) { $vols = $all_vols; require __DIR__ . '/library_edit_form.php'; } // 편집 창은 사본 포함 전체 파일 ?>

<script>
(function () {
  function getPref(k, d) { try { var v = localStorage.getItem(k); return v === null ? d : v; } catch (e) { return d; } }
  function setPref(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
  var box = document.getElementById('vols');
  var btns = document.querySelectorAll('.lib-view-btn');
  function applyView(v) {
    if (v !== 'list') v = 'grid';
    if (box) { box.classList.remove('vols-list', 'vols-grid'); box.classList.add(v === 'list' ? 'vols-list' : 'vols-grid'); } // show-dups 유지
    for (var i = 0; i < btns.length; i++) { var on = btns[i].getAttribute('data-view') === v; btns[i].classList.toggle('active', on); btns[i].setAttribute('aria-pressed', on ? 'true' : 'false'); }
  }
  for (var i = 0; i < btns.length; i++) btns[i].addEventListener('click', function () { var v = this.getAttribute('data-view'); applyView(v); setPref('mcLibVolView', v); try { this.blur(); } catch (e) {} });
  applyView(getPref('mcLibVolView', 'grid'));
  var sortSel = document.getElementById('volSort');
  function applySort(m) {
    if (!box) return;
    var items = Array.prototype.slice.call(box.querySelectorAll('.vol'));
    items.sort(function (a, b) {
      var x = +a.getAttribute('data-i'), y = +b.getAttribute('data-i');
      if (x !== y) return m === 'desc' ? y - x : x - y;
      return (+a.getAttribute('data-j') || 0) - (+b.getAttribute('data-j') || 0); // 사본은 항상 대표 바로 뒤
    });
    for (var k = 0; k < items.length; k++) box.appendChild(items[k]);
  }
  if (sortSel) { var s = getPref('mcLibVolSort', 'asc'); if (s !== 'desc') s = 'asc'; sortSel.value = s; applySort(s); sortSel.addEventListener('change', function () { applySort(this.value); setPref('mcLibVolSort', this.value); }); }
  var dupChk = document.getElementById('volShowDups');
  if (dupChk && box) {
    dupChk.checked = getPref('mcLibShowDups', '0') === '1';
    box.classList.toggle('show-dups', dupChk.checked);
    dupChk.addEventListener('change', function () { box.classList.toggle('show-dups', this.checked); setPref('mcLibShowDups', this.checked ? '1' : '0'); });
  }
  var top = document.getElementById('scrollTopBtn');
  if (top) {
    window.addEventListener('scroll', function () { top.style.display = (document.documentElement.scrollTop > 200 || document.body.scrollTop > 200) ? 'block' : 'none'; }, { passive: true });
    top.onclick = function () { window.scrollTo({ top: 0, behavior: 'smooth' }); };
  }
  // ★ (2026-11-12 23:11 fix132) '← 돌아가기'는 아래 mc_up_back_js — 예전 '바로 앞 화면으로 뒤로'는 같은 작가 작품으로 옮긴 뒤 앞 작품으로 갔음
})();
</script>
<?php render_darkmode_script(); ?>
<?php if (function_exists('mc_lib_auto_tick_script')) mc_lib_auto_tick_script((int)$bidx); // ★ (2026-10-30) 자동 스캔 확인(필요할 때만) ?>
<?php render_auto_logout_script(); ?>
<?php require_once __DIR__ . '/privacy_shield.php'; ?>
<script>
// ★ (2026-11-02 01:43) 뷰어에서 읽고 뒤로 오면 읽은 기록(%·다 읽음·읽는 중)을 바로 반영 — 예전엔 새로고침해야 바뀌었음
//   뷰어가 위치를 저장할 때 표시(mc_lib_dirty)를 남김 → 뒤로가기(bfcache·캐시)로 이 화면이 다시 보일 때만 잠깐 뒤 새로 읽음(저장이 끝날 시간)
(function () {
  function navType() { try { var e = performance.getEntriesByType('navigation'); return (e && e[0] && e[0].type) || ''; } catch (x) { return ''; } }
  window.addEventListener('pageshow', function (e) {
    var d = null; try { d = sessionStorage.getItem('mc_lib_dirty'); } catch (x) {}
    if (!d) return;
    try { sessionStorage.removeItem('mc_lib_dirty'); } catch (x) {}
    // ★ (2026-12-10 13:04, 펜닐 제보 — v2.5.13) 탭을 오래 비운 뒤엔 뷰어 ← 가 뒤로가기 대신 이 화면을 주소로 다시 엶(이전 화면 = viewer.php)
    //   → 그때 화면이 뷰어의 저장보다 먼저 그려져 예전 % 가 남았음. 뒤로가기와 똑같이 0.6초 뒤 한 번만 다시 읽음(그 밖의 경우는 그대로)
    var fromViewer = false; try { var rf = document.referrer ? new URL(document.referrer) : null; fromViewer = !!(rf && rf.origin === location.origin && /\/viewer\.php$/.test(rf.pathname)); } catch (x) {}
    if (e.persisted || navType() === 'back_forward' || fromViewer) setTimeout(refreshProgress, 600);
  });
  // ★ (2026-11-02 16:18) 새로고침하지 않고 권마다 %·✓·이어 볼 쪽 주소, '읽음 N/M', 이어보기 단추만 바꿈(스크롤·보기 방식 그대로)
  var PROG_URL = <?php echo json_encode('series.php?sid=' . (int)$sid . '&bidx=' . (int)$bidx . '&prog=1', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
  function refreshProgress() {
    fetch(PROG_URL, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (j) {
      if (!j || !j.ok || !Array.isArray(j.vols)) return;
      j.vols.forEach(function (d) {
        var a = document.querySelector('#vols .vol[data-i="' + d[0] + '"][data-j="0"]'); if (!a) return;
        var pct = +d[1], fin = !!d[2], cv = a.querySelector('.vol-cover'), nm = a.querySelector('.vol-name');
        if (d[3]) a.setAttribute('href', d[3]);
        if (cv) {
          var ck = cv.querySelector('.vol-fin');
          if (fin) { if (!ck) { ck = document.createElement('span'); ck.className = 'vol-fin'; ck.textContent = '✓'; cv.insertBefore(ck, cv.children[1] || null); } } else if (ck) ck.remove();
          var pg = cv.querySelector('.vol-prog');
          if (pct > 0 && !fin) { if (!pg) { pg = document.createElement('div'); pg.className = 'vol-prog'; pg.appendChild(document.createElement('span')); cv.appendChild(pg); } pg.firstChild.style.width = pct + '%'; } else if (pg) pg.remove();
        }
        var cs = a.querySelector('.vol-chips'); // ★ (2026-11-04 17:56) 목록 보기 제목 아래 '✓ 다 읽음'도 같이
        if (cs) { var cf = cs.querySelector('.vol-cf'); if (fin) { if (!cf) { cf = document.createElement('span'); cf.className = 'vol-cf badge'; cf.textContent = '✓ ' + <?php echo json_encode(__('lib_finished'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>; cs.insertBefore(cf, cs.firstChild); } } else if (cf) cf.remove(); }
        if (nm) {
          var sp = nm.querySelector('.vol-pct');
          if (pct > 0 && !fin) { if (!sp) { sp = document.createElement('span'); sp.className = 'vol-pct'; nm.appendChild(sp); } sp.textContent = pct + '%'; } else if (sp) sp.remove();
        }
      });
      var meta = document.querySelector('.sr-meta'); if (meta && j.meta) meta.textContent = String(j.meta);
      var rs = document.getElementById('srResume');
      if (j.resume) {
        if (!rs) { var acts = document.querySelector('.sr-actions'); if (acts) { rs = document.createElement('a'); rs.id = 'srResume'; rs.className = 'btn btn-warning btn-sm'; acts.insertBefore(rs, acts.firstChild); } }
        if (rs) { rs.setAttribute('href', j.resume[0]); rs.textContent = String(j.resume[1]); }
      } else if (rs) rs.remove();
      if (window.mcSrPickSync) window.mcSrPickSync(); // ★ (2026-11-12 23:13 fix132) 고른 권 단추도 새 주소·이어보기 여부로
    }).catch(function () {});
  }
})();
</script>
<?php if ($sr_pickable): ?>
<script>
// ★ (2026-11-12 23:13, 펜닐 요청 — fix132) 권을 누르면 바로 뷰어 대신 위 상세가 그 권으로(표지·'N권 보기' 단추·폴더 열기) — 같은 권을 한 번 더 누르면 열림
//   권이 하나뿐인 작품은 예전처럼 바로 열림. Ctrl·가운데 클릭(새 탭)은 그대로 열림. 고른 권은 이 탭에 기억(뷰어에서 돌아와도 그대로)
(function () {
  var box = document.getElementById('vols'), pick = document.getElementById('srPick'), btn = document.getElementById('srPickOpen');
  if (!box || !pick || !btn) return;
  var T = <?php echo json_encode(['open' => __('lib_pick_open')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
  var KEY = 'mc_sr_pick|<?php echo (int)$sid; ?>';
  var cov = document.getElementById('srCover'), fold = document.getElementById('srFolder'), cur = null;
  function name(a) { var n = a.querySelector('.vol-name'); if (!n) return ''; n = n.cloneNode(true); var p = n.querySelector('.vol-pct'); if (p) p.remove(); return n.textContent.trim(); }
  function sync() {
    if (!cur) return;
    var nm = name(cur);
    btn.setAttribute('href', cur.getAttribute('href'));
    btn.textContent = '▶ ' + String(T.open).replace('%s', nm); // ★ (2026-11-13 00:03 fix133) 이어 볼지는 뷰어 설정대로라 늘 'N권 보기'
    pick.querySelector('.sr-pick-nm').textContent = nm;
    btn.hidden = false;
  }
  function sel(a, scroll) {
    if (cur) cur.classList.remove('is-pick');
    cur = a; a.classList.add('is-pick');
    // ★ (2026-11-18 22:34, 펜닐 요청 — fix216) fix215의 고른 권 표지 위 '▶ 열기' 없앰(주황 테두리만). 고른 권을 한 번 더 누르면 열리는 것은 그대로
    var im = a.querySelector('.vol-cover > img');
    if (cov && im) { cov.style.visibility = ''; cov.setAttribute('src', im.getAttribute('src')); }
    if (fold && a.getAttribute('data-dir')) fold.setAttribute('href', a.getAttribute('data-dir'));
    pick.hidden = false; sync();
    try { sessionStorage.setItem(KEY, a.getAttribute('data-i') + ':' + a.getAttribute('data-j')); } catch (e) {}
    if (scroll) { var h = document.querySelector('.sr-head'); if (h && h.getBoundingClientRect().bottom < 80) h.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
  }
  box.addEventListener('click', function (ev) {
    var a = ev.target && ev.target.closest ? ev.target.closest('a.vol') : null;
    if (!a || !box.contains(a)) return;
    if (ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.altKey || ev.button !== 0) return;
    if (a === cur) return; // 고른 권을 한 번 더 → 링크대로 열림
    ev.preventDefault(); sel(a, false); // ★ (2026-11-18 18:03 fix215) 고를 때 위로 튀지 않음(예전: sel(a, true) — 위 상세가 화면 밖이면 그쪽으로 굴렀음)
  });
  window.mcSrPickSync = sync;
  try { var k = (sessionStorage.getItem(KEY) || '').split(':'); if (k.length === 2) { var a = box.querySelector('.vol[data-i="' + (parseInt(k[0], 10) || 0) + '"][data-j="' + (parseInt(k[1], 10) || 0) + '"]'); if (a) sel(a, false); } } catch (e) {}
})();
</script>
<?php endif; ?>
<?php if (function_exists('mc_lib_scroll_script')) echo mc_lib_scroll_script(); /* ★ (2026-11-02 16:21) 돌아왔을 때 보던 위치 */ ?>
<?php if (function_exists('mc_icons_script')) echo mc_icons_script(); /* ★ (2026-10-30) 이모지 → 선 아이콘 */ ?>
<?php if (function_exists('mc_perf_script')) echo mc_perf_script('series'); // ★ (2026-11-03 14:10) 속도 기록(src/perf) ?>
<?php if (function_exists('mc_up_back_js')) echo mc_up_back_js('libBack', 'L'); /* ★ (2026-11-12 23:11 fix132) ← = 처음 들어온 목록(서재·즐겨찾기·북마크·폴더) */ ?>
<?php if (function_exists('mc_back_origin_list_js')) echo mc_back_origin_list_js(); /* ★ (2026-11-05) 뷰어 뒤로가기가 이 화면(주소·스크롤 위치)으로 돌아오게 — function.php */ ?>
<?php /* ★ (2026-11-12 11:16, 펜닐 요청) 표지를 목록 화면과 같게 — 잘리지 않게 + 흐린 배경(js/mc-thumb-fit.js) */ ?>
<script src="js/mc-thumb-fit.js?v=<?php echo (int)@filemtime(__DIR__ . '/js/mc-thumb-fit.js'); ?>"></script>
<script src="js/mc-hdots.js?v=<?php echo (int)@filemtime(__DIR__ . '/js/mc-hdots.js'); /* ★ (2026-11-18 08:16 fix192) 같은 작가의 다른 작품 가로 줄(휴대폰) — 스크롤 바 대신 아래 점 */ ?>" data-sel=".sr-same-row"></script>
<script src="js/mc-seen.js?v=<?php echo (int)@filemtime(__DIR__ . '/js/mc-seen.js'); /* ★ (2026-11-14 18:48 fix161) 서재·즐겨찾기·북마크처럼 권·다른 작품에도 hover·본 항목 회색·돌아온 항목 주황 테두리 */ ?>" data-hold="<?php echo function_exists('get_app_settings') ? (float)max(0, (float)get_app_settings('viewed_mark_seconds', 2)) : 2; ?>"></script>
</body>
</html>
