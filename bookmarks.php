<?php
/**
 * myComix 북마크 화면
 * ★ (2026-10-31) 상단 🔖 버튼 — 예전엔 목록 위로 표가 펼쳐졌음 → 서재·즐겨찾기처럼 따로 화면으로 이동 (펜닐 요청)
 *
 * - 데이터: 사용자별 자동 저장(get_autosave_file()) · 북마크(get_bookmark_file()) — 읽기만 함(형식 변경 없음)
 * - 여는 주소: index.php 의 예전 펼침 표와 똑같은 주소(저장 위치 #imageN · 쪽 순서 · 항목 bidx)
 * - 지우기: 기존 bookmark.php?mode=delete_autosave / delete_bookmark (POST + CSRF 토큰)
 *   지운 뒤 이 화면의 ?mode=keys 로 서버 목록을 다시 받아 정말 지워졌는지 확인(이름의 '%' 등으로 경로가 어긋나면 화면만 지워지는 것 방지)
 * - 보기 방식(그리드/목록)은 브라우저(localStorage)에만 저장, 실패해도 기본값으로 동작
 */

require_once __DIR__ . "/bootstrap.php";
handle_timeout_popup();  // ✅ 자동 로그아웃 메시지 처리 (다른 페이지와 동일)

$bidx = init_bidx();
$_branding = load_branding();

function bm_load_json_file($f) {
    if (!is_file($f)) return [];
    if (function_exists('load_json_with_lock')) return load_json_with_lock($f); // ★ (2026-11-02 09:14) 저장(비우고 쓰기) 중에 읽어 목록이 빈 화면으로 보이던 것
    $a = json_decode((string)@file_get_contents($f), true);
    return is_array($a) ? $a : [];
}
$autosave_arr = bm_load_json_file(get_autosave_file());
$_bm_fav_arr = function_exists('get_favorites_file') ? bm_load_json_file(get_favorites_file()) : []; // ★ (2026-11-18 17:46, 펜닐 요청 — fix213) 즐겨찾기인 책에 ⭐ 표시(보기만 · 누르는 기능 없음)
$bookmark_arr = bm_load_json_file(get_bookmark_file());
/** ★ (2026-11-06 00:50) 지운 뒤 확인용 목록 — "콘텐츠 폴더 번호|경로"(같은 경로라도 콘텐츠 폴더가 다르면 다른 항목 · 아래 화면 스크립트가 같은 형식으로 비교) */
function bm_keys_list(array $arr) {
    $out = [];
    foreach ($arr as $k => $v) {
        [$b, $p] = mc_rec_split($k, $v);
        if (!is_array($v)) $b = -1; // 옛 문자열 형식(콘텐츠 폴더 없음) — 화면 쪽 bidx 와 상관없이 같은 경로면 남은 것으로
        $out[] = $b . '|' . (string)$p;
    }
    return $out;
}

// 지운 뒤 확인용 — 지금 서버에 남아 있는 경로 목록만(JSON)
if (($_GET['mode'] ?? '') === 'keys') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['success' => true,
        'autosave' => bm_keys_list($autosave_arr),
        'bookmark' => bm_keys_list($bookmark_arr)],
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$_autosave_max = (int)get_app_settings('max_autosave', 10);
$_bookmark_max = (int)get_app_settings('max_bookmark', 10);

// 실제 파일 존재 확인 (index.php mc_entry_exists 와 같은 규칙: base 를 모르면 존재로 간주 → 오탐 방지)
function bm_entry_exists($rel_path, $entry_bidx) {
    global $base_dirs;
    $rel = trim(str_replace('\\', '/', (string)$rel_path), '/');
    if ($rel === '') return true;
    $base = $base_dirs[(int)$entry_bidx] ?? null;
    if (!$base) return true;
    return @file_exists(rtrim($base, '/\\') . '/' . $rel);
}

/** 항목 하나 → 화면용 배열 (주소는 index.php 예전 표와 똑같이) */
function bm_item($type, $no, $path, $mark) {
    global $current_bidx, $bidx_param;
    if ($type === 'autosave' && !is_array($mark)) { // 옛 문자열 형식(index.php 와 같은 정규화)
        $mark = ['bookmark' => $mark, 'viewer' => 'toon', 'page_order' => '0', 'bidx' => 0];
    }
    if (is_array($mark)) {
        $ib = (int)($mark['bidx'] ?? 0);
        $anchor = (string)($mark['bookmark'] ?? '');
        $url = "viewer.php?mode=toon&page_order=" . ($mark['page_order'] ?? '0') . "&file=" . encode_url($path) . "&bidx=" . $ib . "#" . $anchor;
        $tb = ($type === 'bookmark') ? (int)($mark['bidx'] ?? $current_bidx) : $ib; // 썸네일 bidx 도 예전 표와 같게
    } else { // 옛 북마크 문자열 형식: 지금 폴더 bidx
        $ib = (int)$current_bidx;
        $anchor = (string)$mark;
        $url = "viewer.php?file=" . encode_url($path) . $bidx_param . "#" . $anchor;
        $tb = $ib;
    }
    $page = preg_match('/^image(\d+)$/', $anchor, $m) ? (int)$m[1] + 1 : 0; // ★ (2026-11-02 19:10) imageN 은 0부터(뷰어 그림 id·책갈피 알림과 같게 +1) — 10번째 쪽이 '9쪽'으로 보였음
    // ★ (2026-11-02 01:01) PDF 위치('pdf_쪽', 1부터)도 쪽 표시 / 자동 저장(이어 보기)은 쪽 안 위치(f)까지 붙여 보던 줄로 열리게
    if (!$page && preg_match('/^pdf_(\d{1,6})$/', $anchor, $m)) $page = (int)$m[1];
    if ($type === 'autosave' && is_array($mark) && is_int($mark['vp'] ?? null) && $page > 0 && $mark['vp'] + 1 >= $page) $page = $mark['vp'] + 1; // ★ (2026-11-10 17:23, 펜닐 요청 — fix103) 이어 보기 쪽 표시는 화면에 가장 넓게 보이던 쪽(뷰어 위 막대·서재와 같게) — 여는 위치는 그대로
    if ($type === 'autosave' && is_array($mark) && preg_match('/^(image|pdf_)\d+$/', $anchor)) {
        $_bf = $mark['f'] ?? null;
        if (is_int($_bf) && $_bf >= 0 && $_bf <= 999) $url .= 'f' . $_bf;
    }
    // ★ (2026-11-17 14:58, 펜닐 요청 확인 — fix190) '이어 읽기' 칸은 뷰어가 기록에서 이어 볼 수 있으면(이어 보기 켬 + 기록 있음) 위치(#…)를 붙이지 않음 — 작품 화면(mc_lib_view_url, 11-03)과 같은 규칙
    //   [왜] 뷰어에서 읽다 이 화면으로 돌아오면 다시 그린 목록이 뷰어 저장(나갈 때 보냄)보다 먼저 만들어져 예전 위치가 붙은 링크가 남음 → 누르면 예전 쪽에서 열리고 그 쪽이 다시 저장됨(시험으로 확인 — 저장을 늦추지 않아도 PC 에서)
    //   위치 없이 열면 뷰어가 최신 기록(책마다 위치 + 이 기기가 방금 보낸 위치 fix188)에서 엶. 이어 보기를 끈 경우·북마크(직접 찍은 쪽)는 예전 그대로 위치를 붙임
    if ($type === 'autosave' && is_array($mark) && function_exists('mc_mv_resume_mark') && preg_match('/^(image|pdf_)\d+$/', $anchor)
        && mc_mv_resume_mark($path, $ib, strpos($anchor, 'pdf_') === 0 ? 'pdf' : 'toon') !== '') {
        $url = preg_replace('/#.*$/', '', $url);
    }
    $parts = explode('/', trim(str_replace('\\', '/', $path), '/'));
    $name = end($parts);
    return [
        'no'      => $no,
        'path'    => $path,
        'enc'     => encode_url($path),
        'bidx'    => $ib,
        'url'     => $url,
        'thumb'   => "thumb.php?file=" . encode_url($path) . "&bidx=" . $tb . (function_exists('mc_file_cover_v_rel') ? mc_file_cover_v_rel($tb, $path) : ''), // ★ (2026-11-10 16:08 fix101) 직접 고른 표지면 주소가 바뀜
        'title'   => mark_display_title($name),   // 이미 HTML 이스케이프됨
        'parent'  => count($parts) > 1 ? implode('/', array_slice($parts, 0, -1)) : '',
        'page'    => $page,
        'time'    => is_array($mark) ? (int)($mark['t'] ?? 0) : 0, // ★ (2026-11-03 00:08) 저장한 때(옛 항목엔 없음)
        'missing' => !bm_entry_exists($path, $ib),
    ];
}

/** ★ (2026-11-03 00:08) 저장한 때 → '오늘 14:05' / '어제 14:05' / '10-31 14:05' / '2025-12-31' (서버 시간대) */
function bm_when($t) {
    $t = (int)$t;
    if ($t <= 0) return '';
    $d = date('Y-m-d', $t);
    if ($d === date('Y-m-d')) return __('bm_today') . ' ' . date('H:i', $t);
    if ($d === date('Y-m-d', strtotime('-1 day'))) return __('bm_yesterday') . ' ' . date('H:i', $t);
    if (date('Y', $t) === date('Y')) return date('m-d H:i', $t);
    return $d;
}

$sections = [];
foreach ([['autosave', $autosave_arr, $_autosave_max, 'index_continue_reading'], ['bookmark', $bookmark_arr, $_bookmark_max, 'index_bookmarks']] as $sec) {
    list($type, $arr, $max, $label) = $sec;
    $list = [];
    $no = 0;
    foreach ($arr as $path => $mark) {
        if (!is_string($path) || $path === '') continue;
        [$__kb, $path] = mc_rec_split($path, $mark); // ★ (2026-11-06 00:50) "bidx|/경로" 키는 경로만(값의 bidx 가 없으면 키의 번호)
        if (is_array($mark) && !isset($mark['bidx'])) $mark['bidx'] = $__kb;
        $list[] = bm_item($type, ++$no, $path, $mark);
    }
    $sections[] = ['type' => $type, 'items' => $list, 'max' => $max, 'label' => $label];
}
// ★ (2026-11-03 00:08) 전자책(EPUB·TXT) 책갈피 — 계정 노트 파일(src/<아이디>_notes.json)의 책갈피(k=bm)를 최근 것부터. 관리자 설정 개수(0 = 안 보임)
$_ebook_max = max(0, min(500, (int)get_app_settings('max_ebook_bookmark', 30)));
$ebook_items = [];
if ($_ebook_max > 0) {
    require_once __DIR__ . '/book_notes_lib.php';
    $_nf = function_exists('mc_notes_file') ? mc_notes_file() : '';
    $_nd = ($_nf !== '' && is_file($_nf)) ? bm_load_json_file($_nf) : [];
    foreach ($_nd as $_key => $_book) {
        if (!is_string($_key) || !is_array($_book) || !is_array($_book['items'] ?? null)) continue;
        if (!preg_match('/^(\d+)\|(.+)$/s', $_key, $_m)) continue;
        $_kb = (int)$_m[1];
        $_rel = '/' . ltrim($_m[2], '/');
        $_ext = strtolower(pathinfo($_rel, PATHINFO_EXTENSION));
        if ($_ext !== 'epub' && $_ext !== 'txt') continue;
        $_parts = explode('/', trim($_rel, '/'));
        $_name = end($_parts);
        foreach ($_book['items'] as $_it) {
            if (!is_array($_it) || ($_it['k'] ?? '') !== 'bm') continue;
            $_id = is_string($_it['id'] ?? null) ? $_it['id'] : '';
            if (!preg_match('/^[a-z0-9]{8,32}$/', $_id)) continue;
            $_p = (is_numeric($_it['p'] ?? null) && (float)$_it['p'] >= 0) ? (float)$_it['p'] : -1;
            $ebook_items[] = [
                'id'      => $_id,
                'kind'    => $_ext,
                'path'    => $_rel,
                'enc'     => encode_url($_rel),
                'bidx'    => $_kb,
                'url'     => ($_ext === 'epub' ? 'epub_viewer.php' : 'txt_viewer.php') . '?file=' . encode_url($_rel) . '&bidx=' . $_kb . '&note=' . $_id,
                'thumb'   => 'thumb.php?file=' . encode_url($_rel) . '&bidx=' . $_kb . (function_exists('mc_file_cover_v_rel') ? mc_file_cover_v_rel($_kb, $_rel) : ''), // ★ (2026-11-10 16:08 fix101)
                'title'   => mark_display_title($_name),
                'parent'  => count($_parts) > 1 ? implode('/', array_slice($_parts, 0, -1)) : '',
                'ch'      => is_string($_it['ch'] ?? null) ? $_it['ch'] : '',
                'q'       => is_string($_it['q'] ?? null) ? $_it['q'] : '',
                'pct'     => $_p,
                'time'    => (int)($_it['t'] ?? 0),
                'missing' => !bm_entry_exists($_rel, $_kb),
            ];
        }
    }
    usort($ebook_items, function ($a, $b) { return $b['time'] <=> $a['time']; });
    $ebook_items = array_slice($ebook_items, 0, $_ebook_max);
}
// ★ (2026-11-03 01:30) 칸별 한 페이지 개수(관리자 설정, 0 = 나누지 않음) — 페이지 넘기기는 화면에서(칸마다 따로)
function bm_per_page($k) { return max(0, min(500, (int)get_app_settings($k, 12))); }
$_total = count($sections[0]['items']) + count($sections[1]['items']) + count($ebook_items);

$csrf_token = generate_csrf_token();
$_jsf = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>
<!DOCTYPE html>
<html lang="<?php echo get_html_lang(); ?>">
<head>
<?php if (function_exists('mc_theme_early_head')) echo mc_theme_early_head(); /* ★ (2026-11-08 fix80) 다크모드 흰 바탕 깜빡임 — 첫 그림부터 어둡게 */ ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
<title><?php echo __h('index_bookmarks'); ?> - <?php echo h($_branding['page_title'] ?? 'myComix'); ?></title>
<?php echo function_exists('mc_favicon_tags') ? mc_favicon_tags() : '<link rel="shortcut icon" href="./favicon.ico">'; // ★ (2026-11-03 23:50) 탭 아이콘 = 로고 ?>
<link rel="stylesheet" href="./css/bootstrap.min.css">
<?php if (isset($darkmode_settings) && ($darkmode_settings['enabled'] ?? false)): ?>
<link rel="stylesheet" href="./css/darkmode.css?v=<?php echo @filemtime(__DIR__ . '/css/darkmode.css') ?: '1'; ?>">
<?php endif; ?>
<style>
  body { background:#f5f6f8; }
  .bm-wrap { max-width:1200px; margin:0 auto; padding:10px 12px 40px; }
  .bm-head { display:flex; flex-wrap:wrap; align-items:center; gap:8px; margin-bottom:10px; }
  .bm-head h1 { font-size:1.3rem; margin:0; flex:1 1 auto; white-space:nowrap; }
  .bm-h1-ico { color:#3c4043; vertical-align:-3px; margin-right:2px; }
  .bm-tools { display:flex; align-items:center; gap:6px; }
  @media (max-width:576px) { .bm-head h1 { font-size:1.15rem; flex:1 1 0; min-width:0; } }
  @media (max-width:360px) { .bm-head .bm-back-lbl { display:none; } }
  /* ★ (2026-11-19 00:59, 펜닐 요청 — fix230) 폰(세로·가로) 머리를 서재(fix228)와 같게: 1줄 [←][서재][즐겨찾기][북마크] · 2줄 보기 단추 · 제목 숨김(탭에 있음)
     탭 줄(mc_shelf_nav)을 머리 안으로 옮김 — PC 는 맨 아래 한 줄(order:99)이라 예전과 같은 자리·간격(줄 사이 8+4 = 12px) */
  .bm-head > .mc-shelf-nav { order:99; flex:1 0 100%; margin:2px 0 0; } /* 북마크 머리는 아래 여백 10px — 예전 자리(머리 아래 10px)와 같게. 아래 간격은 다음 칸의 위 여백과 겹쳐(예전과 같이) 그대로 */
  @media (max-width:576px), (orientation:landscape) and (max-height:500px) and (pointer:coarse) {
    .bm-head { gap:6px; }
    .bm-head > #bmBack { order:1; flex:0 0 auto; width:34px; height:32px; padding:0; font-size:0; display:inline-flex; align-items:center; justify-content:center; border-radius:16px; }
    .bm-head > #bmBack::before { content:""; width:18px; height:18px; background:currentColor; -webkit-mask:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M15 18l-6-6 6-6'/%3E%3C/svg%3E") center/contain no-repeat; mask:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M15 18l-6-6 6-6'/%3E%3C/svg%3E") center/contain no-repeat; }
    .bm-head > #bmBack > svg { display:none; } /* ★ (2026-11-20 14:38, 펜닐 제보 — fix249) 폰 동그라미 뒤로가기: 안의 ← 그림(mc-icons.js 가 바꾼 svg)은 글자 크기 0 이라 크기만 0 이고 overflow:visible — 아이폰에서는 크기 0 svg 의 그림이 원래 크기로 그려져 동그라미 오른쪽 아래에 ← 가 보였음(크롬 계열은 안 그림). 숨김 */
    /* ★ (2026-11-19 01:10, 펜닐 요청 — fix231) 자리가 남으면 한 줄: [←][탭] … [보기] — 좁으면 보기 단추만 둘째 줄 오른쪽 */
    .bm-head > .mc-shelf-nav { order:2; flex:0 1 auto; min-width:0; margin:0; flex-wrap:nowrap; overflow-x:auto; scrollbar-width:none; }
    .bm-head > .mc-shelf-nav::-webkit-scrollbar { display:none; }
    .bm-head .mc-shelf-nav { gap:4px; } .bm-head .mc-shelf-nav a { padding:0 10px; font-size:.8rem; gap:4px; } /* ★ (01:11 fix231) 폰: 탭을 조금 좁게(세 화면 같게) — 좁은 폰에서도 북마크 머리가 한 줄에 들어가게 */
    .bm-head { gap:6px 4px; }
    .bm-head > h1 { display:none; }
    .bm-head > .bm-tools { order:4; margin-left:auto; }
  }
  /* ★ (2026-11-19 01:17, 펜닐 요청 — fix232) 폰 세로(576px 이하): 머리 단추를 30px 로 작게(←·탭·보기·검색·필터·정렬) — 여백 확보 · 정렬 칸은 글자 길이만큼(늘어나지 않게, 보기 단추 옆) */
  @media (max-width:576px) {
    .bm-head > #bmBack { width:30px; height:30px; }
    .bm-head .mc-shelf-nav a { height:30px; padding:0 8px; font-size:.78rem; }
    .bm-head .mc-shelf-nav a svg { width:14px; height:14px; }
    .bm-head .bm-view-btn { width:30px; height:30px; }
  }
  /* 보기 전환 버튼 — 즐겨찾기 화면과 같은 모양 */
  .bm-view-btn { display:inline-flex; align-items:center; justify-content:center; width:32px; height:32px; padding:0;
                 border:1px solid #dcdcdc; border-radius:7px; background:#fff; color:#555; cursor:pointer; line-height:1; box-shadow:none; outline:none; }
  .bm-view-btn:hover { background:#f3f3f3; }
  .bm-view-btn.active { background:#e9e9e9; border-color:#d0d0d0; color:#333; }
  .bm-view-btn:focus { outline:none; box-shadow:none; }
  .bm-view-btn:focus-visible { outline:2px solid #80bdff; outline-offset:1px; }

  .bm-sec { margin:14px 0 22px; }
  .bm-sec-head { display:flex; align-items:baseline; gap:8px; margin:0 2px 10px; padding-bottom:6px; border-bottom:1px solid #e3e5e8; }
  .bm-sec-head h2 { font-size:1.02rem; font-weight:700; margin:0; color:#202124; }
  .bm-sec-count { font-size:.8rem; color:#888; }
  .bm-sec-empty { color:#999; font-size:.88rem; padding:6px 2px 4px; }
  /* ★ 칸 설명 · 저장한 때 · 전자책 책갈피(장·고른 글·종류) */
  .bm-sec-hint { font-size:.78rem; color:#80868b; margin:-4px 2px 10px; }
  .bm-when { font-size:.72rem; color:#80868b; margin-top:2px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
  .bm-ch { font-size:.75rem; color:#5f6368; margin-top:2px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
  .bm-q { display:none; font-size:.78rem; color:#5f6368; margin-top:3px; border-left:3px solid #8ab4f8; padding-left:6px; overflow:hidden; display:-webkit-box; -webkit-line-clamp:2; -webkit-box-orient:vertical; }
  .bm-grid .bm-q { display:none; }
  .bm-kind { position:absolute; right:5px; bottom:5px; font-size:.65rem; line-height:1.5; padding:0 5px; border-radius:3px; background:#1a73e8; color:#fff; font-weight:600; }
  .bm-list .bm-cover .bm-kind { right:3px; bottom:3px; }

  /* 그리드 */
  .bm-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(120px, 1fr)); gap:16px 12px; }
  @media (max-width:576px) { .bm-grid { grid-template-columns:repeat(3, minmax(0, 1fr)); gap:14px 8px; } }
  .bm-item { position:relative; min-width:0; }
  /* ★ (2026-11-18 08:51, 펜닐 요청 — fix194) 칸 테두리: 주황 테두리(js/mc-seen.js — 바깥 2px 띄운 2px 선)와 같은 자리에 평소엔 얇은 연회색 1px. 고르면 주황이 위에 덮음. 목록 보기는 칸 테두리가 원래 있어 그대로 */
  .bm-grid .bm-item::before { content:""; position:absolute; inset:-3px; border:1px solid rgba(128,128,128,.3); border-radius:6px; pointer-events:none; z-index:2; }
  .bm-link { display:block; color:inherit !important; text-decoration:none !important; }
  .bm-cover { position:relative; width:100%; aspect-ratio:3/4; background:#e4e6ea; border-radius:6px; overflow:hidden; box-shadow:0 1px 3px rgba(0,0,0,.18); }
  .bm-cover img { width:100%; height:100%; object-fit:cover; display:block; }
  .bm-page { position:absolute; left:5px; bottom:5px; font-size:.72rem; line-height:1.5; padding:0 6px; border-radius:10px; background:rgba(0,0,0,.62); color:#fff; }
  .bm-text { min-width:0; }
  .bm-title { font-size:.82rem; line-height:1.3; margin-top:6px; color:#202124; word-break:keep-all; overflow-wrap:anywhere; }
  .bm-sub { display:none; font-size:.75rem; color:#80868b; margin-top:2px; overflow-wrap:anywhere; }
  .bm-del { position:absolute; top:4px; right:4px; z-index:2; border:none; background:rgba(0,0,0,.55); color:#fff; width:24px; height:24px;
            border-radius:50%; font-size:13px; line-height:24px; padding:0; text-align:center; cursor:pointer; }
  .bm-del:disabled { opacity:.4; }

  /* 목록 */
  .bm-list { display:flex; flex-direction:column; gap:8px; }
  .bm-list .bm-item { display:flex; align-items:flex-start; gap:10px; background:#fff; border:1px solid #e6e8eb; border-radius:8px; padding:8px; }
  /* ★ (2026-11-18 22:59, 펜닐 요청 — fix217) 목록 보기 주황(본 항목·마우스)은 칸 바깥 2px 띄우지 않고 회색 테두리 바로 위에(js/mc-seen.js 의 outline-offset:2px 덮음) */
  .bm-list .bm-item.mc-viewed { outline-offset:-1px !important; border-radius:8px !important; }
  @media (hover:hover) and (pointer:fine) { .bm-list .bm-item:hover { outline-offset:-1px; border-radius:8px; } }
  .bm-list .bm-link { display:flex; align-items:flex-start; gap:12px; flex:1 1 auto; min-width:0; }
  .bm-list .bm-cover { flex:0 0 60px; width:60px; height:80px; aspect-ratio:auto; border-radius:6px; } /* ★ (2026-11-20 14:56 fix251 시안 C) 4 → 6px — 그리드(6px)와 통일 */
  .bm-list .bm-page { position:static; display:inline-block; margin-top:4px; background:#eef1f4; color:#5f6368; }
  .bm-list .bm-cover .bm-page { display:none; }
  .bm-list .bm-text .bm-page { display:inline-block; }
  .bm-grid .bm-text .bm-page { display:none; }
  .bm-list .bm-text { flex:1 1 auto; padding-top:2px; }
  .bm-list .bm-title { font-size:1rem; margin-top:0; }
  .bm-list .bm-sub { display:block; }
  .bm-list .bm-del { position:static; flex:0 0 auto; background:transparent; color:#c62828; font-size:15px; }
  .bm-list .bm-del:hover { background:#fdecea; }
  /* ★ (2026-11-18 17:46, 펜닐 요청 — fix213) 즐겨찾기 ⭐ — 그리드: 표지 왼쪽 위(오른쪽 위는 ✕) · 목록: 파일 목록처럼 오른쪽 ✕ 앞 */
  .bm-favm { position:absolute; top:4px; left:4px; z-index:2; width:24px; height:24px; line-height:24px; text-align:center; font-size:13px; border-radius:50%; background:rgba(0,0,0,.45); pointer-events:none; }
  .bm-list .bm-favm { position:static; flex:0 0 auto; background:transparent; font-size:12px; margin-right:-6px; } /* ★ (2026-11-18 23:54, 펜닐 요청 — fix224) 15px → 12px(서재 목록 별과 같게) · ✕ 와 같은 24px 칸 가운데 · 사이 10px → 4px */

  .bm-item.is-missing .bm-cover img { filter:grayscale(1); opacity:.45; }
  .bm-item.is-missing .bm-link { cursor:default; }
  .bm-miss-badge { display:inline-block; font-size:.7rem; background:#e74c3c; color:#fff; border-radius:3px; padding:0 4px; margin-left:4px; vertical-align:middle; }
  .bm-empty { text-align:center; color:#999; padding:60px 10px; }
  /* ★ 칸별 페이지 넘기기 */
  .bm-pager { display:flex; flex-wrap:wrap; justify-content:center; align-items:center; gap:4px; margin:12px 0 0; }
  .bm-pager[hidden] { display:none; }
  .bm-pg { min-width:32px; height:32px; padding:0 8px; border:1px solid #dcdcdc; border-radius:7px; background:#fff; color:#444; font-size:.85rem; cursor:pointer; line-height:30px; }
  .bm-pg:hover { background:#f3f3f3; }
  .bm-pg.on { background:#1a73e8; border-color:#1a73e8; color:#fff; font-weight:600; cursor:default; }
  .bm-pg:disabled { opacity:.4; cursor:default; }
  .bm-pg-gap { color:#999; padding:0 2px; }
  .bm-item.bm-pg-off { display:none !important; }

  /* 다크모드 (darkmode.js 가 html/body 에 .dark-mode / data-theme="dark" 설정) */
  .dark-mode body, [data-theme="dark"] body, body.dark-mode { background:#121212 !important; }
  .dark-mode .bm-h1-ico, [data-theme="dark"] .bm-h1-ico { color:#e8eaed; }
  .dark-mode .bm-view-btn, [data-theme="dark"] .bm-view-btn { background:#1e1e1e; border-color:#444; color:#bbb; }
  .dark-mode .bm-view-btn.active, [data-theme="dark"] .bm-view-btn.active { background:#3a3a3a; border-color:#555; color:#eee; }
  .dark-mode .bm-sec-head, [data-theme="dark"] .bm-sec-head { border-color:#333; }
  .dark-mode .bm-sec-head h2, [data-theme="dark"] .bm-sec-head h2,
  .dark-mode .bm-title, [data-theme="dark"] .bm-title { color:#e8eaed; }
  .dark-mode .bm-cover, [data-theme="dark"] .bm-cover { background:#2a2a2a; }
  .dark-mode .bm-list .bm-item, [data-theme="dark"] .bm-list .bm-item { background:#1e1e1e; border-color:#333; }
  .dark-mode .bm-list .bm-page, [data-theme="dark"] .bm-list .bm-page { background:#2c2c2c; color:#bbb; }
  .dark-mode .bm-list .bm-del, [data-theme="dark"] .bm-list .bm-del { color:#ff8a80; }
  .dark-mode .bm-list .bm-del:hover, [data-theme="dark"] .bm-list .bm-del:hover { background:#3a2323; }
  .dark-mode .bm-sec-hint, [data-theme="dark"] .bm-sec-hint, .dark-mode .bm-when, [data-theme="dark"] .bm-when { color:#9aa0a6; }
  .dark-mode .bm-pg, [data-theme="dark"] .bm-pg { background:#1e1e1e; border-color:#444; color:#ccc; }
  .dark-mode .bm-pg.on, [data-theme="dark"] .bm-pg.on { background:#1a73e8; border-color:#1a73e8; color:#fff; }
  .dark-mode .bm-ch, [data-theme="dark"] .bm-ch, .dark-mode .bm-q, [data-theme="dark"] .bm-q { color:#bdc1c6; }
  /* ★ (2026-11-20 16:25, 펜닐 요청 — fix255) 썸네일과 테두리 사이 여백을 폴더 목록 파일 카드(그리드: 테두리 1px 안쪽 4px)와 같게 — 그리드·목록 모두 4px
     북마크 그리드: 회색 선 표지 밖 3px(여백 2px) → 5px(여백 4px · 모서리 7px, 서재와 같음), 폰 칸 사이 가로 8 → 12px(이웃 선 안 겹치게). 본 항목 주황 선(js/mc-seen.js outline)도 같은 자리(바깥 3px 띄운 2px = 회색 선 바깥 끝과 같음)
     목록 보기 칸 안 여백 8 → 4px */
  .bm-grid .bm-item::before { inset:-5px; border-radius:7px; }
  .bm-grid .bm-item.mc-viewed { outline-offset:3px !important; border-radius:4px !important; }
  @media (hover:hover) and (pointer:fine) { .bm-grid .bm-item:hover { outline-offset:3px; } }
  @media (max-width:576px) { .bm-grid { column-gap:12px; } }
  @media (max-width:576px) { .bm-grid { padding:0 5px; } } /* fix255: 폰(한 줄 3칸 고정)만 회색 선(바깥 5px)이 위 머리 선보다 튀어나오지 않게. 태블릿·PC 는 칸 수가 폭에 따라 정해져 들이면 한 칸 줄 수 있어(PC 1176px 에서 9 → 8칸 재현) 그대로 */
  .bm-list .bm-item { padding:4px; }
</style>
<?php // ★ (2026-10-31) 관리자 설정 '썸네일 크기' → 북마크 줄 — 값이 있을 때만 출력(없으면 기본 화면 그대로). 정수 px만 들어감
$_mc_thumb_css = function_exists('mc_thumb_layout_css') ? mc_thumb_layout_css('bm') : '';
if ($_mc_thumb_css !== ''): ?>
<style id="mcThumbLayout">
<?php echo $_mc_thumb_css; ?>
</style>
<?php endif; ?>
<?php if (function_exists('mc_icons_script')) echo mc_icons_script(); /* ★ (2026-11-05 23:15) 아이콘 변환을 본문보다 먼저 시작 — 예전 이모지가 잠깐 보였다가 바뀌던 것(페이지 끝의 같은 스크립트는 다시 실행되지 않음) */ ?>
</head>
<body>
<div class="bm-wrap">
  <div class="bm-head">
    <a id="bmBack" class="btn btn-sm btn-outline-secondary" href="index.php<?php echo $bidx_query; ?>" title="<?php echo __h('fav_shelf_back'); ?>" aria-label="<?php echo __h('fav_shelf_back'); ?>">← <span class="bm-back-lbl"><?php echo __h('fav_shelf_back'); ?></span></a>
    <h1><svg class="bm-h1-ico" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m19 21-7-4-7 4V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16z"/></svg> <?php echo __h('index_bookmarks'); ?></h1>
    <div class="bm-tools">
      <button type="button" class="bm-view-btn" data-view="grid" title="<?php echo __h('fav_shelf_view_grid'); ?>" aria-label="<?php echo __h('fav_shelf_view_grid'); ?>"><svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M1 2.5A1.5 1.5 0 0 1 2.5 1h3A1.5 1.5 0 0 1 7 2.5v3A1.5 1.5 0 0 1 5.5 7h-3A1.5 1.5 0 0 1 1 5.5v-3zM2.5 2a.5.5 0 0 0-.5.5v3a.5.5 0 0 0 .5.5h3a.5.5 0 0 0 .5-.5v-3a.5.5 0 0 0-.5-.5h-3zm6.5.5A1.5 1.5 0 0 1 10.5 1h3A1.5 1.5 0 0 1 15 2.5v3A1.5 1.5 0 0 1 13.5 7h-3A1.5 1.5 0 0 1 9 5.5v-3zm1.5-.5a.5.5 0 0 0-.5.5v3a.5.5 0 0 0 .5.5h3a.5.5 0 0 0 .5-.5v-3a.5.5 0 0 0-.5-.5h-3zM1 10.5A1.5 1.5 0 0 1 2.5 9h3A1.5 1.5 0 0 1 7 10.5v3A1.5 1.5 0 0 1 5.5 15h-3A1.5 1.5 0 0 1 1 13.5v-3zm1.5-.5a.5.5 0 0 0-.5.5v3a.5.5 0 0 0 .5.5h3a.5.5 0 0 0 .5-.5v-3a.5.5 0 0 0-.5-.5h-3zm6.5.5A1.5 1.5 0 0 1 10.5 9h3a1.5 1.5 0 0 1 1.5 1.5v3a1.5 1.5 0 0 1-1.5 1.5h-3A1.5 1.5 0 0 1 9 13.5v-3zm1.5-.5a.5.5 0 0 0-.5.5v3a.5.5 0 0 0 .5.5h3a.5.5 0 0 0 .5-.5v-3a.5.5 0 0 0-.5-.5h-3z"/></svg></button>
      <button type="button" class="bm-view-btn" data-view="list" title="<?php echo __h('fav_shelf_view_list'); ?>" aria-label="<?php echo __h('fav_shelf_view_list'); ?>"><svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5 11.5a.5.5 0 0 1 .5-.5h9a.5.5 0 0 1 0 1h-9a.5.5 0 0 1-.5-.5zm0-4a.5.5 0 0 1 .5-.5h9a.5.5 0 0 1 0 1h-9a.5.5 0 0 1-.5-.5zm0-4a.5.5 0 0 1 .5-.5h9a.5.5 0 0 1 0 1h-9a.5.5 0 0 1-.5-.5zm-3 1a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm0 4a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm0 4a1 1 0 1 0 0-2 1 1 0 0 0 0 2z"/></svg></button>
    </div>
<?php echo mc_shelf_nav('bm', $bidx_query); // ★ (2026-11-03 01:31) 서재·즐겨찾기·북마크 이동 — ★ (2026-11-19 fix230) 머리(.bm-head) 안으로(폰: ← 와 한 줄) ?>
  </div>

<?php if ($_total === 0): ?>
  <div class="bm-empty"><?php echo __h('bm_empty'); ?></div>
<?php else: ?>
<?php foreach ($sections as $sec): ?>
  <section class="bm-sec" data-type="<?php echo $sec['type']; ?>" data-per="<?php echo bm_per_page('bm_page_' . $sec['type']); ?>">
    <div class="bm-sec-head">
      <h2><?php echo __h($sec['label']); ?></h2>
      <span class="bm-sec-count"><span class="bm-cnt"><?php echo count($sec['items']); ?></span>/<?php echo (int)$sec['max']; ?></span>
    </div>
    <div class="bm-sec-hint"><?php echo __h($sec['type'] === 'autosave' ? 'bm_hint_autosave' : 'bm_hint_bookmark'); ?></div>
    <div class="bm-sec-empty"<?php echo $sec['items'] ? ' style="display:none;"' : ''; ?>><?php echo __h('bm_sec_empty'); ?></div>
    <div class="bm-items bm-grid">
<?php foreach ($sec['items'] as $it): ?>
      <div class="bm-item<?php echo $it['missing'] ? ' is-missing' : ''; ?>" data-name="<?php echo $it['title']; ?>"<?php if (!$it['missing']) echo ' data-mcli="' . (int)$it['bidx'] . '|' . h($it['path']) . '"'; /* ★ (2026-11-12 21:20 fix131) 목록 보기 정보 줄(js/mc-list-info.js) */ ?>>
        <a class="bm-link" <?php echo $it['missing'] ? 'href="javascript:void(0)" aria-disabled="true"' : 'href="' . h($it['url']) . '"'; ?> title="<?php echo $it['title']; ?>">
          <div class="bm-cover">
            <img src="<?php echo h($it['thumb']); ?>" alt="" loading="lazy" decoding="async" onerror="this.onerror=null;this.style.visibility='hidden';">
            <?php if ($it['page'] > 0): ?><span class="bm-page"><?php echo h(__('bm_page', $it['page'])); ?></span><?php endif; ?>
          </div>
          <div class="bm-text">
            <div class="bm-title"><?php echo $it['title']; ?><?php if ($it['missing']): ?><span class="bm-miss-badge"><?php echo __h('fav_shelf_missing'); ?></span><?php endif; ?></div>
            <div class="bm-sub"><?php echo h($it['parent'] !== '' ? '/' . $it['parent'] : '/'); ?></div>
            <?php if ($it['page'] > 0): ?><span class="bm-page"><?php echo h(__('bm_page', $it['page'])); ?></span><?php endif; ?>
            <?php if ($it['time'] > 0): ?><div class="bm-when"><?php echo h(bm_when($it['time'])); ?></div><?php endif; ?>
          </div>
        </a>
        <?php if (!$it['missing'] && mc_rec_find($_bm_fav_arr, (int)$it['bidx'], $it['path']) !== null): /* ★ (2026-11-18 17:46 fix213) 즐겨찾기 표시 — 그리드: 표지 왼쪽 위 · 목록: ✕ 앞 */ ?><span class="bm-favm" title="<?php echo __h('fav_shelf_title'); ?>" aria-label="<?php echo __h('fav_shelf_title'); ?>">⭐</span><?php endif; ?>
        <button type="button" class="bm-del" title="<?php echo __h('bm_remove'); ?>" aria-label="<?php echo __h('bm_remove'); ?>"
                data-type="<?php echo $sec['type']; ?>" data-file="<?php echo h($it['enc']); ?>" data-path="<?php echo h($it['path']); ?>" data-bidx="<?php echo (int)$it['bidx']; ?>">✕</button>
      </div>
<?php endforeach; ?>
    </div>
    <nav class="bm-pager" hidden></nav>
  </section>
<?php endforeach; ?>
<?php if ($_ebook_max > 0): // ★ 전자책(EPUB·TXT) 책갈피 ?>
  <section class="bm-sec" data-type="ebook" data-per="<?php echo bm_per_page('bm_page_ebook'); ?>">
    <div class="bm-sec-head">
      <h2><?php echo __h('bm_sec_ebook'); ?></h2>
      <span class="bm-sec-count"><span class="bm-cnt"><?php echo count($ebook_items); ?></span>/<?php echo (int)$_ebook_max; ?></span>
    </div>
    <div class="bm-sec-hint"><?php echo __h('bm_hint_ebook'); ?></div>
    <div class="bm-sec-empty"<?php echo $ebook_items ? ' style="display:none;"' : ''; ?>><?php echo __h('bm_sec_empty'); ?></div>
    <div class="bm-items bm-grid">
<?php foreach ($ebook_items as $it): ?>
      <div class="bm-item<?php echo $it['missing'] ? ' is-missing' : ''; ?>" data-name="<?php echo $it['title']; ?>"<?php if (!$it['missing']) echo ' data-mcli="' . (int)$it['bidx'] . '|' . h($it['path']) . '"'; /* ★ (2026-11-12 21:20 fix131) 목록 보기 정보 줄(js/mc-list-info.js) */ ?>>
        <a class="bm-link" <?php echo $it['missing'] ? 'href="javascript:void(0)" aria-disabled="true"' : 'href="' . h($it['url']) . '"'; ?> title="<?php echo $it['title']; ?>">
          <div class="bm-cover">
            <img src="<?php echo h($it['thumb']); ?>" alt="" loading="lazy" decoding="async" onerror="this.onerror=null;this.style.visibility='hidden';">
            <span class="bm-kind"><?php echo $it['kind'] === 'epub' ? 'EPUB' : 'TXT'; ?></span>
            <?php if ($it['pct'] >= 0): ?><span class="bm-page"><?php echo h(rtrim(rtrim(number_format($it['pct'], 1, '.', ''), '0'), '.')); ?>%</span><?php endif; ?>
          </div>
          <div class="bm-text">
            <div class="bm-title"><?php echo $it['title']; ?><?php if ($it['missing']): ?><span class="bm-miss-badge"><?php echo __h('fav_shelf_missing'); ?></span><?php endif; ?></div>
            <?php if ($it['ch'] !== ''): ?><div class="bm-ch"><?php echo h($it['ch']); ?></div><?php endif; ?>
            <?php if ($it['q'] !== ''): ?><div class="bm-q"><?php echo h($it['q']); ?></div><?php endif; ?>
            <div class="bm-sub"><?php echo h($it['parent'] !== '' ? '/' . $it['parent'] : '/'); ?></div>
            <?php if ($it['pct'] >= 0): ?><span class="bm-page"><?php echo h(rtrim(rtrim(number_format($it['pct'], 1, '.', ''), '0'), '.')); ?>%</span><?php endif; ?>
            <?php if ($it['time'] > 0): ?><div class="bm-when"><?php echo h(bm_when($it['time'])); ?></div><?php endif; ?>
          </div>
        </a>
        <?php if (!$it['missing'] && mc_rec_find($_bm_fav_arr, (int)$it['bidx'], $it['path']) !== null): /* ★ (2026-11-18 17:46 fix213) 즐겨찾기 표시 — 그리드: 표지 왼쪽 위 · 목록: ✕ 앞 */ ?><span class="bm-favm" title="<?php echo __h('fav_shelf_title'); ?>" aria-label="<?php echo __h('fav_shelf_title'); ?>">⭐</span><?php endif; ?>
        <button type="button" class="bm-del" title="<?php echo __h('bm_remove'); ?>" aria-label="<?php echo __h('bm_remove'); ?>"
                data-type="ebook" data-kind="<?php echo $it['kind']; ?>" data-note="<?php echo h($it['id']); ?>" data-file="<?php echo h($it['enc']); ?>" data-path="<?php echo h($it['path']); ?>" data-bidx="<?php echo (int)$it['bidx']; ?>">✕</button>
      </div>
<?php endforeach; ?>
    </div>
    <nav class="bm-pager" hidden></nav>
  </section>
<?php endif; ?>
<?php endif; ?>
</div>

<?php echo function_exists('mc_pager_group_js') ? mc_pager_group_js() : ''; /* ★ (2026-11-10 18:39 fix104) 쪽 번호 묶음 — 관리자 설정 페이지 네비게이션 PC/모바일 */ ?>
<script>
(function () {
  var CSRF = <?php echo json_encode($csrf_token); ?>;
  var MSG_CONFIRM = <?php echo json_encode(__('bm_confirm_remove'), $_jsf); ?>;
  var MSG_FAIL = <?php echo json_encode(__('bm_remove_fail'), $_jsf); ?>;
  var MSG_STILL = <?php echo json_encode(__('fav_shelf_remove_still'), $_jsf); ?>;
  var lists = document.querySelectorAll('.bm-items');
  var viewBtns = document.querySelectorAll('.bm-view-btn');

  function getPref(k, def) { try { var v = localStorage.getItem(k); return v === null ? def : v; } catch (e) { return def; } }
  function setPref(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }

  // 보기 방식 (그리드/목록)
  function applyView(v) {
    if (v !== 'list') v = 'grid';
    for (var i = 0; i < lists.length; i++) lists[i].className = 'bm-items ' + (v === 'list' ? 'bm-list' : 'bm-grid');
    for (var j = 0; j < viewBtns.length; j++) {
      var on = viewBtns[j].getAttribute('data-view') === v;
      viewBtns[j].classList.toggle('active', on);
      viewBtns[j].setAttribute('aria-pressed', on ? 'true' : 'false');
    }
  }
  for (var i = 0; i < viewBtns.length; i++) {
    viewBtns[i].addEventListener('click', function () {
      var v = this.getAttribute('data-view');
      applyView(v); setPref('mcBmView', v);
      try { this.blur(); } catch (e) {}
    });
  }
  applyView(getPref('mcBmView', 'grid'));

  // ★ (2026-11-03 01:30) 칸별 페이지 넘기기 — 칸마다 따로. 보던 페이지는 이 탭 동안 기억(뷰어 갔다 돌아와도 그대로)
  var T_PREV = <?php echo json_encode(__('bm_pg_prev'), $_jsf); ?>, T_NEXT = <?php echo json_encode(__('bm_pg_next'), $_jsf); ?>;
  function pgKey(sec) { return 'mcBmPg_' + (sec.getAttribute('data-type') || ''); }
  function pgGet(sec) { try { return parseInt(sessionStorage.getItem(pgKey(sec)) || '1', 10) || 1; } catch (e) { return 1; } }
  function pgSet(sec, p) { try { sessionStorage.setItem(pgKey(sec), String(p)); } catch (e) {} }
  function paginate(sec, page) {
    var per = parseInt(sec.getAttribute('data-per') || '0', 10) || 0;
    var items = sec.querySelectorAll('.bm-item');
    var nav = sec.querySelector('.bm-pager');
    var n = items.length;
    var pages = per > 0 ? Math.max(1, Math.ceil(n / per)) : 1;
    if (page == null) page = pgGet(sec);
    page = Math.min(Math.max(1, page | 0), pages);
    sec.setAttribute('data-page', String(page));
    for (var i = 0; i < n; i++) {
      var off = per > 0 && (i < (page - 1) * per || i >= page * per);
      items[i].classList.toggle('bm-pg-off', off);
    }
    if (!nav) return;
    if (pages <= 1) { nav.hidden = true; nav.innerHTML = ''; return; }
    nav.hidden = false;
    // ★ (2026-11-10 18:39, 펜닐 요청 — fix104) 폴더 목록과 같은 묶음 방식(관리자 설정 페이지 네비게이션 PC/모바일) — 전엔 처음·끝·지금 앞뒤 2쪽(…)
    var G = window.mcPgGroup;
    if (G) {
      var R = G.range(page, pages), b = function (p, label, tip, on) { return '<button type="button" class="bm-pg' + (on ? ' on' : '') + '" data-pg="' + p + '"' + (on ? ' aria-current="page"' : '') + (tip ? ' aria-label="' + tip + '" title="' + tip + '"' : '') + '>' + label + '</button>'; };
      var gh = (R.first ? b(1, '«', G.t.first) : '') + (R.prev ? b(R.prev, '‹', G.t.prev) : '');
      for (var gp = R.st; gp <= R.en; gp++) gh += b(gp, String(gp), '', gp === page);
      if (R.next) gh += b(R.next, '›', G.t.next);
      nav.innerHTML = gh;
      return;
    }
    var html = '<button type="button" class="bm-pg" data-pg="' + (page - 1) + '"' + (page <= 1 ? ' disabled' : '') + ' aria-label="' + T_PREV + '" title="' + T_PREV + '">‹</button>';
    var last = 0;
    for (var p = 1; p <= pages; p++) {
      if (p !== 1 && p !== pages && Math.abs(p - page) > 2) continue; // 처음·끝·지금 앞뒤 2쪽만
      if (last && p - last > 1) html += '<span class="bm-pg-gap">…</span>';
      html += '<button type="button" class="bm-pg' + (p === page ? ' on' : '') + '" data-pg="' + p + '"' + (p === page ? ' aria-current="page"' : '') + '>' + p + '</button>';
      last = p;
    }
    html += '<button type="button" class="bm-pg" data-pg="' + (page + 1) + '"' + (page >= pages ? ' disabled' : '') + ' aria-label="' + T_NEXT + '" title="' + T_NEXT + '">›</button>';
    nav.innerHTML = html;
  }
  var secs = document.querySelectorAll('.bm-sec');
  for (var s = 0; s < secs.length; s++) paginate(secs[s]);
  if (window.mcPgGroup) window.mcPgGroup.onChange(function () { for (var s2 = 0; s2 < secs.length; s2++) paginate(secs[s2], parseInt(secs[s2].getAttribute('data-page') || '1', 10)); }); // ★ (2026-11-10 18:39 fix104) 폭이 768px 를 넘나들면 묶음 개수를 다시
  document.addEventListener('click', function (ev) {
    var b = ev.target && ev.target.closest ? ev.target.closest('.bm-pg') : null;
    if (!b || b.disabled || b.classList.contains('on')) return;
    var sec = b.closest('.bm-sec'); if (!sec) return;
    var p = parseInt(b.getAttribute('data-pg') || '1', 10) || 1;
    paginate(sec, p); pgSet(sec, parseInt(sec.getAttribute('data-page') || '1', 10));
    var head = sec.querySelector('.bm-sec-head');
    if (head && head.getBoundingClientRect().top < 0) { try { head.scrollIntoView({ block: 'start' }); } catch (e) {} } // 칸 머리가 화면 위로 나가 있으면 칸 처음으로
  });

  // 지우기 — 기존 bookmark.php 삭제 모드(POST + CSRF). 성공하면 서버가 이 화면으로 되돌려 보내므로(리다이렉트) 따라가지 않고 받기만 함
  document.addEventListener('click', function (ev) {
    var btn = ev.target && ev.target.closest ? ev.target.closest('.bm-del') : null;
    if (!btn) return;
    ev.preventDefault(); ev.stopPropagation();
    if (btn.disabled) return;
    var item = btn.closest('.bm-item');
    var sec = btn.closest('.bm-sec');
    var dt = btn.getAttribute('data-type');
    var type = dt === 'autosave' ? 'autosave' : (dt === 'ebook' ? 'ebook' : 'bookmark');
    var path = btn.getAttribute('data-path') || '';
    if (!window.confirm(MSG_CONFIRM.replace('%s', function () { return item ? (item.getAttribute('data-name') || '') : ''; }) /* ★ (2026-11-02 11:36) 이름의 $& 등을 특수 기호로 읽지 않게 */)) return;
    btn.disabled = true;

    function removeItem() {
      if (item && item.parentNode) item.parentNode.removeChild(item);
      if (sec) {
        var n = sec.querySelectorAll('.bm-item').length;
        var c = sec.querySelector('.bm-cnt'); if (c) c.textContent = String(n);
        var em = sec.querySelector('.bm-sec-empty'); if (em) em.style.display = n ? 'none' : '';
        paginate(sec, parseInt(sec.getAttribute('data-page') || '1', 10)); // ★ 지운 뒤 다음 항목이 당겨져 보이게(마지막 페이지가 비면 앞 페이지로)
      }
      try { sessionStorage.setItem('mycomix_marks_dirty', '1'); } catch (e) {} // 목록 화면으로 돌아가면 이어 읽기 등 다시 읽게
    }
    function fail(msg) { btn.disabled = false; alert(msg); }
    function verifyRemoved() {
      var vx = new XMLHttpRequest();
      vx.open('GET', 'bookmarks.php?mode=keys&_=' + Date.now(), true);
      vx.onreadystatechange = function () {
        if (vx.readyState !== 4) return;
        var list = null;
        if (vx.status === 200) { try { var r = JSON.parse(vx.responseText); if (r && r.success && Array.isArray(r[type])) list = r[type]; } catch (e) {} }
        if (list === null) { fail(MSG_FAIL); return; } // ★ (2026-11-02 19:10) 확인 실패면 지우지 않음 — 로그인이 풀린 뒤엔 삭제도 확인도 로그인 화면으로 가서, 안 지워졌는데 화면에서만 사라졌음
        var nf = function (x) { try { return String(x).normalize('NFC'); } catch (e) { return String(x); } };
        var np = nf(path), nb = String(parseInt(btn.getAttribute('data-bidx') || '0', 10) || 0); // ★ (2026-11-06 00:50) 서버 목록은 '콘텐츠 폴더 번호|경로'(옛 문자열 기록은 -1)
        for (var q = 0; q < list.length; q++) { var it = nf(list[q]), bar = it.indexOf('|'), ib = bar > 0 ? it.slice(0, bar) : '', ip = bar > 0 ? it.slice(bar + 1) : it; if (ip === np && (ib === nb || ib === '-1')) { fail(MSG_STILL); return; } }
        removeItem();
      };
      vx.send();
    }
    var body = 'file=' + btn.getAttribute('data-file') + '&bidx=' + encodeURIComponent(btn.getAttribute('data-bidx') || '0') + '&csrf_token=' + encodeURIComponent(CSRF);
    // ★ 전자책 책갈피 — 그 뷰어의 노트 지우기(notes_save op=del, CSRF). 결과가 JSON 이라 바로 확인
    if (type === 'ebook') {
      var api = (btn.getAttribute('data-kind') === 'epub' ? 'epub_viewer.php' : 'txt_viewer.php') + '?action=notes_save&bidx=' + encodeURIComponent(btn.getAttribute('data-bidx') || '0');
      var eb = body + '&op=del&id=' + encodeURIComponent(btn.getAttribute('data-note') || '');
      fetch(api, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: eb })
        .then(function (r) { return r.json().catch(function () { return null; }); })
        .then(function (d) { if (d && d.success) removeItem(); else fail(MSG_FAIL); }, function () { fail(MSG_FAIL); });
      return;
    }
    var req;
    try {
      req = fetch('bookmark.php?mode=delete_' + type, { method: 'POST', credentials: 'same-origin', redirect: 'manual',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: body });
    } catch (e) { fail(MSG_FAIL); return; }
    req.then(function (r) {
      // 성공 = 리다이렉트(되돌려 보냄). 권한·토큰 실패는 403 JSON
      if (r.type === 'opaqueredirect' || (r.status >= 200 && r.status < 400)) verifyRemoved(); else fail(MSG_FAIL);
    }, function () { fail(MSG_FAIL); });
  });

  // 돌아가기: 목록(index.php)에서 들어왔으면 뒤로가기(보던 폴더·스크롤 그대로), 아니면 목록 첫 화면으로
  // ★ (2026-11-12 23:11 fix132) 누를 때 처리는 mc_up_back_js(아래) — 들어오기 전 폴더로(서재·즐겨찾기 탭·뷰어를 오간 뒤에도)
  // 뷰어에서 읽다가 뒤로 돌아왔을 때(브라우저가 보관한 화면): 이어 읽기 위치가 바뀌었을 수 있으니 새로 읽음
  //  (표시는 지우지 않음 — 목록 화면도 같은 표시로 다시 읽어야 함)
  window.addEventListener('pageshow', function (e) {
    try { if (e.persisted && sessionStorage.getItem('mycomix_marks_dirty')) location.reload(); } catch (x) {}
    // ★ (2026-12-09 09:00, 펜닐 요청 — fix284) 새로 그려진 경우(탭을 오래 비운 뒤 뷰어 ← 는 주소로 다시 열기)에도 — 뷰어의 저장이 늦게 닿으면 예전 쪽·% 가 남았음
    //   → 0.7초·2.5초 뒤 이 화면을 다시 받아 칸마다 항목 목록만 바꿈(보기 방식·보던 쪽 번호 그대로)
    try { if (!e.persisted && sessionStorage.getItem('mycomix_marks_dirty')) { setTimeout(bmRefresh, 700); setTimeout(bmRefresh, 2500); } } catch (x) {}
  });
  function bmRefresh() {
    fetch(location.href, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.ok ? r.text() : ''; }).then(function (t) {
      if (!t) return;
      var doc = new DOMParser().parseFromString(t, 'text/html');
      var fs = doc.querySelectorAll('.bm-sec'), cs = document.querySelectorAll('.bm-sec');
      if (fs.length !== cs.length) return; // 칸 구성이 바뀌었으면 손대지 않음
      for (var i = 0; i < cs.length; i++) {
        if (fs[i].getAttribute('data-type') !== cs[i].getAttribute('data-type')) return;
        var fi = fs[i].querySelector('.bm-items'), ci = cs[i].querySelector('.bm-items');
        if (!fi || !ci || fi.innerHTML === ci.innerHTML) continue;
        // ★ (2026-12-09 09:53 fix285) 바꾸기 전 '본 표시'(mc-vis)·주황 테두리(mc-viewed, js/mc-seen.js)를 기억했다가 같은 항목에 다시 — 전에는 다시 읽으면 사라졌음
        var vk = {}, vw = {}, key = function (it) { var l = it.querySelector('.bm-link'); return it.getAttribute('data-mcli') || (l ? l.getAttribute('href') : '') || ''; };
        ci.querySelectorAll('.bm-item').forEach(function (it) { var k = key(it); if (!k) return; var l = it.querySelector('.bm-link'); if (l && l.classList.contains('mc-vis')) vk[k] = 1; if (it.classList.contains('mc-viewed')) vw[k] = 1; });
        ci.innerHTML = fi.innerHTML;
        ci.querySelectorAll('.bm-item').forEach(function (it) {
          var k = key(it); if (!k) return; var l = it.querySelector('.bm-link');
          if (vk[k] && l) l.classList.add('mc-vis');
          if (vw[k]) { // 테두리는 처음 보인 뒤 유지 시간까지만(남은 시간만큼) — 0 이면 계속(mc-seen 과 같음)
            var hs = document.querySelector('script[data-hold]'), hd = hs ? (parseFloat(hs.getAttribute('data-hold')) || 0) * 1000 : 2000, left = hd - (window.performance ? performance.now() : 0);
            if (hd <= 0) it.classList.add('mc-viewed'); else if (left > 0) { it.classList.add('mc-viewed'); setTimeout(function () { it.classList.remove('mc-viewed'); }, left); }
          }
        });
        var fc = fs[i].querySelector('.bm-cnt'), cc = cs[i].querySelector('.bm-cnt'); if (fc && cc) cc.textContent = fc.textContent;
        var fe = fs[i].querySelector('.bm-sec-empty'), ce = cs[i].querySelector('.bm-sec-empty'); if (fe && ce) ce.style.display = fe.style.display;
        paginate(cs[i], parseInt(cs[i].getAttribute('data-page') || '1', 10));
      }
    }).catch(function () {});
  }
})();
</script>
<?php render_darkmode_script(); ?>
<?php render_auto_logout_script(); // 관리자 설정 '자동 로그아웃 대상'에 bookmarks.php 를 체크한 경우에만 동작 ?>
<?php require_once __DIR__ . '/privacy_shield.php'; // 관리자 설정 '모바일 화면 가림 대상'에 체크한 경우에만 동작 ?>
<?php if (function_exists('mc_icons_script')) echo mc_icons_script(); ?>
<?php if (function_exists('mc_perf_script')) echo mc_perf_script('bookmarks'); // ★ (2026-11-03 14:10) 속도 기록(src/perf) ?>
<?php if (function_exists('mc_up_back_js')) echo mc_up_back_js('bmBack', 'I'); /* ★ (2026-11-12 23:11 fix132) ← = 들어오기 전 폴더(서재·즐겨찾기 탭을 오가도·뷰어에서 돌아와도) */ ?>
<?php if (function_exists('mc_back_origin_list_js')) echo mc_back_origin_list_js(); /* ★ (2026-11-05) 뷰어 뒤로가기가 이 화면(주소·스크롤 위치)으로 돌아오게 — function.php */ ?>
<?php /* ★ (2026-11-12 11:16, 펜닐 요청) 표지를 목록 화면과 같게 — 잘리지 않게 + 흐린 배경(js/mc-thumb-fit.js) */ ?>
<script src="js/mc-thumb-fit.js?v=<?php echo (int)@filemtime(__DIR__ . '/js/mc-thumb-fit.js'); ?>"></script>
<script src="js/mc-seen.js?v=<?php echo (int)@filemtime(__DIR__ . '/js/mc-seen.js'); /* ★ (2026-11-14 16:45 fix158) 폴더 목록처럼 hover 청록·본 항목 회색 */ ?>" data-hold="<?php echo function_exists('get_app_settings') ? (float)max(0, (float)get_app_settings('viewed_mark_seconds', 2)) : 2; /* ★ (2026-11-14 17:32 fix159) 돌아온 항목 주황 테두리 유지 시간(관리자 '복귀 표시 유지 시간') */ ?>"></script>
<?php if (function_exists('mc_list_info_script')) echo mc_list_info_script(); /* ★ (2026-11-12 21:20 fix131) 목록 보기에서 제목 아래 작가·태그·쪽수(js/mc-list-info.js) */ ?>
</body>
</html>
