<?php
/**
 * thumb.php - 썸네일 전용 로더
 * 사용법: <img src="thumb.php?file=파일경로&bidx=0">
 * 
 * type=cover: 폴더의 [cover].jpg 직접 출력
 * type=zip (기본): ZIP 파일의 .json에서 thumbnail 읽기
 * type=imgfolder: 폴더.image_files.json에서 thumbnail 읽기
 * type=book: TXT/EPUB 파일의 같은 이름 이미지 파일 출력
 * 
 * @version 2.0 - 이미지+동영상 혼합 ZIP 지원 (thumbnail 우선)
 * @date 2026-01-12
 */

// ✅ bootstrap.php 사용으로 통일
// 로드 순서: config.php → security_helpers.php → function.php → init.php → cache_util.php
// ★ (2026-11-09 14:10) 목록·뷰어가 뒤에서 부르는 그림 요청 — 자동 로그아웃용 활동 표시를 건드리지 않음(blank.php 와 같음). 전에는 썸네일 한 장에 '비대상 화면에서 옴'으로 잡혀 다음 화면의 비활동 자동 로그아웃 검사·만료 세션 연장 거절이 꺼졌음
define('MC_NO_ACTIVITY_TOUCH', true);
require_once __DIR__ . "/bootstrap.php";

// ============================================================
// ✅ Placeholder 이미지 출력 함수
// ============================================================

/**
 * 썸네일이 없을 때 1x1 투명 GIF 출력 (깨진 아이콘 방지)
 */
function output_placeholder_image() {
    // 1x1 투명 GIF
    $placeholder = base64_decode("R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7");
    header('Content-Type: image/gif');
    header('Content-Length: ' . strlen($placeholder));
    // ★ (2026-11-02 21:17) '아직 표지 없음'은 캐시하지 않음 — 하루 동안 캐시돼, 서재 '최근 추가' 등에서 먼저 불린 책은 표지가 생긴 뒤에도 목록·서재·즐겨찾기에서 빈칸이었음
    header('Cache-Control: no-cache, must-revalidate');
    echo $placeholder;
    exit;
}

/**
 * 동영상 ZIP 파일용 아이콘 이미지 출력
 * SVG 이미지 반환
 */
function output_video_icon_image() {
    // ✅ 동영상 아이콘 SVG (index.php와 동일)
    $svg = '<svg viewBox="0 0 56 56" xmlns="http://www.w3.org/2000/svg" width="200" height="200">
<path style="fill:#E9E9E0;" d="M36.985,0H7.963C7.155,0,6.5,0.655,6.5,1.926V55c0,0.345,0.655,1,1.463,1h40.074c0.808,0,1.463-0.655,1.463-1V12.978c0-0.696-0.093-0.92-0.257-1.085L37.607,0.257C37.442,0.093,37.218,0,36.985,0z"/>
<polygon style="fill:#D9D7CA;" points="37.5,0.151 37.5,12 49.349,12"/>
<path style="fill:#556080;" d="M48.037,56H7.963C7.155,56,6.5,55.345,6.5,54.537V39h43v15.537C49.5,55.345,48.845,56,48.037,56z"/>
<g><path style="fill:#FFFFFF;" d="M20.379,54l-2.062-7.5h-0.068L16.156,54h-2.198l-2.569-10h2.088l1.626,7.821h0.068L17.15,44h1.937 l1.979,7.771h0.057L22.789,44h2.021l-2.569,10H20.379z"/></g>
<circle style="fill:#8697CB;" cx="27.5" cy="18" r="8"/>
<polygon style="fill:#FFFFFF;" points="25.5,14 25.5,22 31.5,18"/>
</svg>';
    
    header('Content-Type: image/svg+xml');
    header('Content-Length: ' . strlen($svg));
    header('Cache-Control: private, max-age=86400');
    header('Expires: ' . gmdate('D, d M Y H:i:s', time() + 86400) . ' GMT');
    echo $svg;
    exit;
}

/**
 * 동영상 ZIP 파일인지 감지
 * 
 * @param string $filepath 압축 파일 경로
 * @param string $json_file 이미지 캐시 JSON 파일 경로
 * @return array ['is_video' => bool, 'has_thumbnail' => bool]
 * 
 * 검사 순서:
 * 1. .json에 thumbnail 있으면 → 이미지 ZIP (동영상 혼합이어도)
 * 2. .json에 viewer=video 또는 is_video_archive → 동영상 ZIP
 * 3. .video_files.json 존재 → 동영상 ZIP
 * 4. .json 없을 때만 → ZIP 내용 직접 확인
 * 
 * @version 2.0 - thumbnail 우선 (이미지+동영상 혼합 지원)
 */
function detect_video_archive($filepath, $json_file) {
    $result = ['is_video' => false, 'has_thumbnail' => false];
    
    // ✅ 1. 이미지 캐시 JSON 먼저 확인 (thumbnail 있으면 이미지 ZIP 확정)
    // 이미지+동영상 혼합 ZIP도 thumbnail 있으면 이미지로 표시
    if (is_file($json_file)) {
        $check_data = @json_decode(file_get_contents($json_file), true);
        if ($check_data) {
            // 썸네일 존재하면 이미지 ZIP (동영상 혼합이어도)
            if (!empty($check_data['thumbnail'])) {
                $result['has_thumbnail'] = true;
                // ✅ thumbnail 있으면 여기서 바로 return (동영상 아님)
                return $result;
            }
            // viewer=video 또는 is_video_archive=true인 경우만 동영상 ZIP
            if (($check_data['viewer'] ?? '') === 'video' || !empty($check_data['is_video_archive'])) {
                $result['is_video'] = true;
                return $result;
            }
        }
    }
    
    // 2. .video_files.json 존재 확인 (동영상 전용 ZIP)
    // ✅ .json에 thumbnail 없을 때만 체크
    $video_json_file = $filepath . '.video_files.json';
    if (is_file($video_json_file)) {
        $result['is_video'] = true;
        return $result;
    }
    
    // 3. 압축 내용 직접 확인 (.json이 없을 때만 실행)
    // ★ (2026-11-02 11:36) 주석대로 .json 이 있으면 건너뜀(그림 없는 압축·아주 큰 첫 그림은 썸네일 없이 .json 이 생겨, 전에는 요청마다 압축을 다시 열었음 — 7z 는 외부 프로그램)
    if (is_file($json_file)) return $result;
    if (preg_match('/\.(zip|cbz)$/i', $filepath) && class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($filepath) === true) {
            $has_video = false;
            $has_image = false;
            $video_pattern = get_video_extensions_pattern();
            $image_pattern = get_image_extensions_pattern();
            
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (substr($name, -1) === '/') continue;
                
                if (preg_match($video_pattern, $name)) $has_video = true;
                if (preg_match($image_pattern, $name)) $has_image = true;
                if ($has_image) break;
            }
            $zip->close();
            
            // 동영상만 있고 이미지 없으면 동영상 ZIP
            if ($has_video && !$has_image) {
                $result['is_video'] = true;
            }
        }
    } elseif (preg_match('/\.(rar|cbr|7z|cb7)$/i', $filepath) && class_exists('ArchiveHandler')) {
        // ✅ [RAR/7Z 지원] ZIP 분기와 동일 동작 (ArchiveHandler로 내용 확인)
        try {
            $_h = new ArchiveHandler($filepath);
            $_imgs = $_h->getImageFiles();
            $_vids = $_h->getVideoFiles();
            // 동영상만 있고 이미지 없으면 동영상 압축
            if (empty($_imgs) && !empty($_vids)) {
                $result['is_video'] = true;
            }
        } catch (Exception $e) {
            // 판별 실패 시 기본값(이미지) 유지
        }
    }
    
    return $result;
}

// ✅ init_bidx() 사용으로 다중 폴더 지원
// 이 함수가 $base_dir을 현재 bidx에 맞게 설정함
$bidx = init_bidx();

// ✅ 디버그 모드 (?debug=1) - 관리자 전용 (보안 강화)
$debug = isset($_GET['debug']) && $_GET['debug'] == '1' 
         && isset($_SESSION['user_group']) && $_SESSION['user_group'] === 'admin';

// 파일 경로 파라미터 확인
if (!isset($_GET['file']) || empty($_GET['file'])) {
    // ✅ 에러 응답 통일: simple_error_exit() 사용
    simple_error_exit(400, $debug ? 'Error: file parameter missing' : 'Bad Request');
}

// ✅ 이중 인코딩 대응을 위해 decode_file_param() 사용
// JavaScript에서 encodeURIComponent() 2회 호출 시 발생하는 이중 인코딩 처리
$file = decode_file_param($_GET['file']);
$type = $_GET['type'] ?? 'auto';

// ✅ 경로 검증 강화 (validate_file_path 사용)
$filepath = validate_file_path($file, $base_dir);
if ($filepath === false) {
    // ✅ 에러 응답 통일: simple_error_exit() 사용
    simple_error_exit(403, $debug ? 'Error: invalid path' : 'Forbidden');
}
// ★ (2026-10-30) 보안: 폴더 권한(그룹별 숨김 폴더)의 표지·썸네일을 주소로 받지 못하게
if (!mc_path_allowed($file)) {
    simple_error_exit(403, $debug ? 'Error: no permission' : 'Forbidden');
}
// ★ (2026-11-04 00:26) 세션 일찍 닫기(warmup.php 와 같은 이유 — 썸네일·동영상 표지를 만드는 동안 한 로그아웃이 되살아나지 않게). 아래는 세션 값을 읽기만 함
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

if ($debug) {
    header('Content-Type: text/plain; charset=utf-8');
    echo "GET file: " . htmlspecialchars($_GET['file'], ENT_QUOTES, 'UTF-8') . "\n";
    echo "Decoded file: " . htmlspecialchars($file, ENT_QUOTES, 'UTF-8') . "\n";
    echo "Full filepath: " . htmlspecialchars($filepath, ENT_QUOTES, 'UTF-8') . "\n";
    echo "base_dir: " . htmlspecialchars($base_dir, ENT_QUOTES, 'UTF-8') . "\n";
    echo "bidx: " . htmlspecialchars($bidx, ENT_QUOTES, 'UTF-8') . "\n";
    echo "is_dir: " . (is_dir($filepath) ? 'yes' : 'no') . "\n";
    echo "is_file: " . (is_file($filepath) ? 'yes' : 'no') . "\n";
    $json_file = get_cache_json_path($filepath);
    echo "JSON file: " . htmlspecialchars($json_file, ENT_QUOTES, 'UTF-8') . "\n";
    echo "JSON exists: " . (is_file($json_file) ? 'yes' : 'no') . "\n";
    exit;
}

// ★ (2026-12-15 16:41, 펜닐 요청 — v2.5.13) bg=1: 작품 상세 배경용 큰 표지(긴 변 1200px — function.php mc_cover_bg_bytes). 위 경로·권한 검사를 지난 뒤에만.
//   만들 수 없으면(동영상·그림 없음·실패) 아래 원래 썸네일 흐름 그대로(배경은 썸네일로 남음). bg 가 없는 요청은 아무것도 바뀌지 않음
if (!empty($_GET['bg']) && $type === 'auto' && function_exists('mc_cover_bg_bytes')) {
    $__bg = mc_cover_bg_bytes($filepath);
    if (is_string($__bg) && $__bg !== '') {
        header('Content-Type: image/jpeg');
        header('Content-Length: ' . strlen($__bg));
        header('Cache-Control: private, max-age=86400');
        echo $__bg;
        exit;
    }
    unset($__bg);
}

// ★ (2026-11-10 13:52, 펜닐 요청 — fix98) 관리자가 직접 고른 파일 표지(src/covers)가 있으면 그것을 먼저 — 폴더 표지(type=cover)는 그대로
if ($type !== 'cover' && function_exists('mc_file_cover_path')) {
    $__fc = mc_file_cover_path($filepath);
    if (is_file($__fc)) {
        $__fcd = @file_get_contents($__fc);
        if ($__fcd !== false && $__fcd !== '') {
            header('Content-Type: image/jpeg');
            header('Content-Length: ' . strlen($__fcd));
            // ★ (2026-11-11 07:59 fix111) 주소의 cv 가 이 표지의 시각과 다르면(버전 없는 옛 주소 등) 브라우저에 저장하지 않음 — 저장되면 자동으로 되돌린 뒤에도
            //   같은 주소에서 지운 표지가 하루 동안 보여 강력 새로고침이 필요했음. 목록·즐겨찾기 등 지금 주소는 cv=시각이라 그대로 저장
            header(((string)($_GET['cv'] ?? '') === (string)(int)@filemtime($__fc)) ? 'Cache-Control: private, max-age=86400' : 'Cache-Control: no-store');
            echo $__fcd;
            exit;
        }
    }
}

// auto 모드: 파일/폴더 유형에 따라 자동 결정
if ($type === 'auto') {
    if (is_dir($filepath)) {
        // 폴더인 경우 - [cover].jpg 우선, 없으면 .image_files.json
        if (is_file($filepath . '/[cover].jpg')) {
            $type = 'cover';
        } else {
            $type = 'imgfolder';
        }
    } elseif (preg_match('/\.(txt|epub)$/i', $filepath)
        || (preg_match('/\.hwpx?$/i', $filepath) && (is_file(preg_replace('/\.hwpx?$/i', '', $filepath) . '.jpg') || is_file($filepath . '.jpg')))) {
        // ★ (2026-11-02 14:34) hwp·hwpx 도 같은 이름 .jpg 가 있으면 그것을 표지로(목록 화면과 같게) — 없으면 전처럼 아래 압축 처리
        // TXT/EPUB 파일 - 같은 이름의 이미지 파일 찾기
        $type = 'book';
    } elseif (preg_match('/\.pdf$/i', $filepath)) {
        // ★ (2026-11-02 19:10) PDF — 목록 화면처럼 같은 이름 그림(이름.jpg·png…)을 표지로(즐겨찾기·북마크 화면 표지가 빈칸이었음). 없으면 기본 그림
        $type = 'book';
    } elseif (function_exists('is_video_file') && is_video_file($filepath)) {
        // ★ (2026-11-02 19:10) 동영상 — 목록 화면이 만들어 둔 '이름.video_thumb.jpg' 가 있으면 그것(여기서 새로 만들지는 않음). 없으면 기본 그림
        $type = 'vthumb';
    } else {
        $type = 'zip';
    }
}

// 타입별 처리
if ($type === 'cover') {
    // [cover].jpg 직접 출력
    $cover_file = $filepath . '/[cover].jpg';
    // ★ (2026-11-13 11:19, 펜닐 제보 — fix142) 목록의 빈 폴더 카드가 묻는 요청(mk=1)이면 표지를 지금 만들어 봄(mc_folder_cover_try — 있으면 그대로) → 새로고침 없이 표지가 보이게
    if (!is_file($cover_file) && !empty($_GET['mk']) && is_dir($filepath) && function_exists('mc_folder_cover_try')) {
        try { mc_folder_cover_try($filepath); } catch (\Throwable $e) {}
        clearstatcache(true, $cover_file);
    }
    
    if (!is_file($cover_file)) {
        output_placeholder_image();  // ✅ 404 대신 placeholder
    }
    
    $thumbnail = @file_get_contents($cover_file);
    if ($thumbnail === false) {
        output_placeholder_image();  // ✅ 500 대신 placeholder
    }
    // ★ (2026-11-12 10:10, 펜닐 요청) 옛 자동 표지(400×400 정사각형 — 책 썸네일을 그대로 복사한 것)면 그 책 썸네일을 원본 비율로 다시 만들고
    //   표지도 함께 바꿈(mc_thumb_fit_upgrade 가 바이트가 같은 [cover].jpg 만 바꿈 — 수동 표지는 그대로). 앞쪽 책 30권까지만 봄
    $__cs = @getimagesizefromstring($thumbnail);
    if ($__cs && (int)$__cs[0] === 400 && (int)$__cs[1] === 400 && function_exists('mc_thumb_fit_upgrade')) {
        $__arcs = []; $__books = [];
        foreach ((@scandir($filepath) ?: []) as $__n) {
            if ($__n === '' || $__n[0] === '.') continue;
            if (preg_match('/\.(zip|cbz|rar|cbr|7z|cb7)$/i', $__n) && is_file($filepath . '/' . $__n)) $__arcs[] = $__n;
            elseif (is_dir($filepath . '/' . $__n) && is_file($filepath . '/' . $__n . '.image_files.json')) $__books[] = $__n;
        }
        $__cands = [];
        foreach (array_slice(array_values(n_sort($__arcs)), 0, 30) as $__n) $__cands[] = [get_cache_json_path($filepath . '/' . $__n), $filepath . '/' . $__n, 'zip'];
        foreach (array_slice(array_values(n_sort($__books)), 0, 30) as $__n) $__cands[] = [$filepath . '/' . $__n . '.image_files.json', $filepath . '/' . $__n, 'imgfolder'];
        foreach ($__cands as $__c) {
            $__j = is_file($__c[0]) ? @json_decode((string)@file_get_contents($__c[0]), true) : null;
            if (!is_array($__j) || empty($__j['thumbnail']) || !is_string($__j['thumbnail'])) continue;
            if (base64_decode($__j['thumbnail'], true) !== $thumbnail) continue;
            $__mf = (int)($__j['thumb_fit'] ?? 0); // ★ fix127 기록용 — 이미 원본 비율(1)인 정사각 그림이면 기록하지 않음
            // ★ (2026-11-12 17:26 fix128) 잘못 만든 정사각형(이미지 폴더 책 — function.php mc_thumb_fit_needs 2)도 다시 만듦
            $__nd = function_exists('mc_thumb_fit_needs') ? mc_thumb_fit_needs($__j, $__c[1], $__c[2]) : (empty($__j['thumb_fit']) ? 1 : 0);
            if ($__nd > 0) { $__nw = mc_thumb_fit_upgrade($__c[0], $__j, $__c[1], $__c[2], $__nd === 2); if ($__nw !== false) { $thumbnail = $__nw; $__mf = 1; } }
            break;
        }
        // ★ (2026-11-12 17:26, 펜닐 로그 — fix128) 이 폴더가 이미지 폴더 책이면(옆에 '폴더.image_files.json') 이 [cover].jpg 는 목록이 그 책 썸네일로 만든 카드 그림 —
        //   그 책 썸네일을 원본 비율로 다시 만들며 함께 바꾸고(mc_thumb_fit_upgrade 가 안쪽 표지도 바꿈), 썸네일은 이미 바뀌었는데 안쪽 표지만 옛 정사각형이면 썸네일로 바꿈
        //   종전엔 책 폴더 안에서 다른 책을 찾다가(books 0) 그대로 보내 이미지 폴더 책 카드가 계속 잘렸음
        // ★ (2026-11-12 18:53 fix129) 진짜 이미지 폴더 책일 때만 — 안에 다른 책(압축·이미지 폴더 책)이 없고 쪽 그림이 있을 때. 종전(fix128)엔 책이 든 보통 폴더라도
        //   옆에 예전 정보 파일(그림 폴더였던 흔적)이 남아 있으면 직접 넣은 400×400 표지를 그 옛 썸네일로 덮어썼음(재현)
        if (!isset($__mf) && !$__cands && mc_thumb_wh($thumbnail) === '400x400' && is_file($filepath . '.image_files.json') && function_exists('mc_thumb_fit_needs') && function_exists('mc_imgbook_first_page') && mc_imgbook_first_page($filepath) !== '') {
            $__sjf = $filepath . '.image_files.json';
            $__sj = @json_decode((string)@file_get_contents($__sjf), true);
            $__nd = is_array($__sj) ? mc_thumb_fit_needs($__sj, $filepath, 'imgfolder') : 0;
            if ($__nd > 0) {
                $__nw = mc_thumb_fit_upgrade($__sjf, $__sj, $filepath, 'imgfolder', $__nd === 2);
                if ($__nw !== false) { clearstatcache(true, $cover_file); $__cd = @file_get_contents($cover_file); $thumbnail = ($__cd !== false && $__cd !== '') ? $__cd : $__nw; $__mf = 1; }
            } elseif (is_array($__sj) && (int)($__sj['thumb_fit'] ?? 0) === 1 && !empty($__sj['thumbnail'])) {
                $__st = base64_decode((string)$__sj['thumbnail'], true);
                if (is_string($__st) && mc_thumb_wh($__st) === '400x400') $__mf = 1; // 첫 쪽이 정말 정사각형(바꿀 것 없음) — 옛 그림 기록(serve_old)에서 뺌
                if (is_string($__st) && $__st !== '' && mc_thumb_wh($__st) !== '' && mc_thumb_wh($__st) !== '400x400') {
                    $__tmp = $cover_file . '.tf' . bin2hex(random_bytes(4)) . '.tmp';
                    if (@file_put_contents($__tmp, $__st, LOCK_EX) === strlen($__st)) { if (!@rename($__tmp, $cover_file)) { @copy($__tmp, $cover_file); @unlink($__tmp); } $thumbnail = $__st; $__mf = 1; } else { @unlink($__tmp); }
                    if (function_exists('mc_thumb_log')) mc_thumb_log('upgrade', ['file' => (string)$cover_file, 'kind' => 'imgfolder 안쪽 표지', 'old' => '400x400', 'new' => mc_thumb_wh($__st), 'res' => isset($__mf) ? '성공(바뀐 썸네일로)' : '쓰기 실패']);
                }
            }
        }
        // ★ (2026-11-12 16:36, 펜닐 요청 — fix127) 그래도 400×400 그대로 보내면 기록(src/perf/thumb_날짜.log) — 어느 책 썸네일과도 같지 않은 옛 표지 등. 동작은 그대로
        if (function_exists('mc_thumb_log') && (int)($__mf ?? 0) !== 1 && mc_thumb_wh($thumbnail) === '400x400') mc_thumb_log('serve_old', ['file' => (string)$cover_file, 'what' => isset($__mf) ? '폴더 표지 400x400 그대로(같은 책 썸네일 다시 만들기 실패)' : '폴더 표지 400x400 그대로(같은 썸네일인 책을 앞 30권에서 못 찾음)', 'books' => count($__cands)]);
    }
    
} elseif ($type === 'book') {
    // TXT/EPUB 파일의 썸네일 - 같은 이름의 이미지 파일 찾기
    $base_name = preg_replace('/\.(txt|epub|hwpx?|pdf)$/i', '', $filepath);
    $thumb_file = '';
    
    // 가능한 썸네일 파일 검색
    $possible_thumbs = [
        $base_name . '.jpg',      // 소설.jpg
        $base_name . '.jpeg',
        $base_name . '.png',
        $base_name . '.webp',
        $filepath . '.jpg',       // 소설.txt.jpg
        $filepath . '.jpeg',
        $filepath . '.png',
        $filepath . '.webp',
    ];
    
    foreach ($possible_thumbs as $pt) {
        if (is_file($pt)) {
            $thumb_file = $pt;
            break;
        }
    }
    
    if (empty($thumb_file)) {
        output_placeholder_image();  // ✅ 404 대신 placeholder
    }
    
    $thumbnail = @file_get_contents($thumb_file);
    if ($thumbnail === false) {
        output_placeholder_image();  // ✅ 500 대신 placeholder
    }
    
} elseif ($type === 'vthumb') {
    $__vt = $filepath . '.video_thumb.jpg';
    if (!is_file($__vt)) output_placeholder_image();
    $thumbnail = @file_get_contents($__vt);
    if ($thumbnail === false || $thumbnail === '') output_placeholder_image();

} elseif ($type === 'imgfolder') {
    // imgfolder: 폴더경로.image_files.json
    $json_file = $filepath . '.image_files.json';
    
    $data = safe_json_read($json_file, true);  // ✅ 손상된 JSON 자동 복구
    if (!$data || !isset($data['thumbnail']) || empty($data['thumbnail'])) {
        output_placeholder_image();  // ✅ 썸네일 없으면 placeholder
    }
    
    $thumbnail = base64_decode($data['thumbnail']);
    if ($thumbnail === false) {
        output_placeholder_image();  // ✅ 디코딩 실패 시 placeholder
    }
    // ★ (2026-11-12 10:10, 펜닐 요청) 옛 정사각형 썸네일이면 한 번만 원본 비율로 다시 만듦
    $__nd = function_exists('mc_thumb_fit_needs') ? mc_thumb_fit_needs($data, $filepath, 'imgfolder') : (empty($data['thumb_fit']) ? 1 : 0); // ★ (2026-11-12 17:26 fix128) 잘못 만든 정사각형도
    if ($__nd > 0 && function_exists('mc_thumb_fit_upgrade') && is_dir($filepath)) {
        $__nw = mc_thumb_fit_upgrade($json_file, $data, $filepath, 'imgfolder', $__nd === 2);
        if ($__nw !== false) $thumbnail = $__nw;
    } elseif (isset($data['thumb_fit']) && (int)$data['thumb_fit'] === -1 && function_exists('mc_thumb_log')) {
        mc_thumb_log('serve_old', ['file' => (string)$filepath, 'what' => '전에 다시 만들기 실패(thumb_fit=-1) — 옛 썸네일 ' . mc_thumb_wh($thumbnail)]); // ★ (2026-11-12 16:36 fix127)
    }
    
} else {
    // ZIP/RAR/7Z 파일: 파일명.json (확장자 제거)
    // 예: 파일명.zip → 파일명.json, 파일명.rar → 파일명.json
    $json_file = get_cache_json_path($filepath);
    // ★ (2026-11-02 08:55) 지원하지 않는 확장자면 캐시 경로가 원본 그대로 — 원본(영상 등 큰 파일)을 통째로 읽거나 '복구'로 덮어쓰지 않게 바로 기본 그림
    if ($json_file === $filepath && !$debug) {
        output_placeholder_image();
    }
    
    // ✅ 동영상 ZIP 감지 (함수화로 효율성 개선)
    if ($debug) {
        header('Content-Type: text/plain; charset=utf-8');
        echo "=== ZIP 파일 처리 디버그 ===\n";
        echo "filepath: $filepath\n";
        echo "json_file: $json_file\n";
        echo "video_json_file: {$filepath}.video_files.json\n";
        echo "json_file exists: " . (is_file($json_file) ? 'YES' : 'NO') . "\n";
        echo "video_json_file exists: " . (is_file($filepath . '.video_files.json') ? 'YES' : 'NO') . "\n";
    }
    
    $video_check = detect_video_archive($filepath, $json_file);
    $is_video_archive = $video_check['is_video'];
    $has_thumbnail = $video_check['has_thumbnail'];
    
    if ($debug) {
        echo "\n=== 최종 결과 ===\n";
        echo "is_video_archive: " . ($is_video_archive ? 'TRUE' : 'FALSE') . "\n";
        echo "has_thumbnail: " . ($has_thumbnail ? 'TRUE' : 'FALSE') . "\n";
        exit;
    }
    
    // ✅ 동영상 ZIP이면 동영상 아이콘 반환
    if ($is_video_archive) {
        output_video_icon_image();
    }
    
    if (!is_file($json_file)) {
        output_placeholder_image();  // ✅ JSON 없으면 placeholder
    }
    
    $data = safe_json_read($json_file, true);  // ✅ 손상된 JSON 자동 복구
    
    if (!$data || !isset($data['thumbnail']) || empty($data['thumbnail'])) {
        output_placeholder_image();  // ✅ 썸네일 없으면 placeholder
    }
    
    $thumbnail = base64_decode($data['thumbnail']);
    if ($thumbnail === false) {
        output_placeholder_image();  // ✅ 디코딩 실패 시 placeholder
    }
    // ★ (2026-11-12 10:10, 펜닐 요청) 옛 정사각형 썸네일이면 한 번만 원본 비율로 다시 만듦(압축 파일만 — 다른 형식의 json 은 건드리지 않음)
    if (empty($data['thumb_fit']) && function_exists('mc_thumb_fit_upgrade') && preg_match('/\.(zip|cbz|rar|cbr|7z|cb7)$/i', $filepath)) {
        $__nw = mc_thumb_fit_upgrade($json_file, $data, $filepath, 'zip');
        if ($__nw !== false) $thumbnail = $__nw;
    } elseif (isset($data['thumb_fit']) && (int)$data['thumb_fit'] === -1 && function_exists('mc_thumb_log')) {
        mc_thumb_log('serve_old', ['file' => (string)$filepath, 'what' => '전에 다시 만들기 실패(thumb_fit=-1) — 옛 썸네일 ' . mc_thumb_wh($thumbnail)]); // ★ (2026-11-12 16:36 fix127)
    }
}

// MIME 타입 감지
$mime = 'image/jpeg';
if (isset($thumbnail[0], $thumbnail[1])) {
    if ($thumbnail[0] === "\xFF" && $thumbnail[1] === "\xD8") {
        $mime = 'image/jpeg';
    } elseif (substr($thumbnail, 0, 8) === "\x89PNG\x0D\x0A\x1A\x0A") {
        $mime = 'image/png';
    } elseif (substr($thumbnail, 0, 6) === "GIF87a" || substr($thumbnail, 0, 6) === "GIF89a") {
        $mime = 'image/gif';
    } elseif (substr($thumbnail, 0, 4) === "RIFF" && substr($thumbnail, 8, 4) === "WEBP") {
        $mime = 'image/webp';
    }
}

// 캐시 헤더 설정 (1일)
header('Content-Type: ' . $mime);
header('Content-Length: ' . strlen($thumbnail));
header('Cache-Control: private, max-age=86400');
header('Expires: ' . gmdate('D, d M Y H:i:s', time() + 86400) . ' GMT');

echo $thumbnail;
exit;