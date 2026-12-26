<?php
/**
 * ★ (2026-11-12 21:19, 펜닐 요청 — fix131) 목록 보기 정보 줄용 읽기 전용 주소 — js/mc-list-info.js 가 부름
 *   POST 본문(JSON): {"items": [[bidx, "/폴더/파일"], ...]} (300개까지) → {"bidx|/폴더/파일": {"who": [...], "tags": [...], "pages": N}, ...}
 *   - 로그인한 사람만, 읽기만(서재 DB 를 새로 만들지 않음 — 파일이 없으면 빈 결과)
 *   - 항목마다 폴더 권한 확인(mc_lib_can_access) — 볼 수 없는 파일은 빠짐
 *   - 화면이 뒤에서 부르는 요청이라 자동 로그아웃용 활동 시각은 건드리지 않음(thumb.php 와 같음)
 */
define('MC_NO_ACTIVITY_TOUCH', true);
require_once __DIR__ . '/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_SESSION['user_id'])) { http_response_code(403); echo '{}'; exit; }
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
if (!is_file(__DIR__ . '/src/library.db')) { echo '{}'; exit; }
require_once __DIR__ . '/library.php';
if (is_file(__DIR__ . '/library_hitomi.php')) require_once __DIR__ . '/library_hitomi.php'; // ★ (2026-12-17 20:35) 언어 표시 이름(한국어·일본어…)
$raw = (string)file_get_contents('php://input', false, null, 0, 200000);
$d = json_decode($raw, true);
$items = (is_array($d) && isset($d['items']) && is_array($d['items'])) ? $d['items'] : [];
$db = function_exists('mc_lib_db') ? mc_lib_db() : null;
if (!$db || !$items) { echo '{}'; exit; }
$out = mc_lib_list_info_out($db, $items); // ★ (2026-12-26 15:02) 권한 확인·모양 맞추기를 library.php 로 옮김 — 즐겨찾기·북마크가 화면에 같이 담을 때도 같은 것을 씀
echo $out ? json_encode($out, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) : '{}';
