<?php
/**
 * myComix 서재 — 일반 책·소설·라이트노벨 정보 가져오기
 * ★ (2026-12-17 13:18, 펜닐 요청 — 시안 확인 후) 신규
 *
 * - 출처 두 가지: ① 파일 안 정보(EPUB 안의 제목·작가·그림·옮긴이·출판사·날짜·ISBN·소개·표지 — 인터넷 안 씀)
 *                 ② 카카오 책 검색(국내 책 — 관리자가 넣은 REST API 키가 있을 때만, 하루 3만 번 무료)
 * - 히토미 번호가 있는 작품(파일 이름 끝 (번호), 또는 히토미 정보를 가져온 작품)은 여기서 다루지 않음(library_hitomi.php)
 * - 작가는 서재 용어로(출처 'book'), 소개는 작품 설명 칸으로, 그림·옮긴이·출판사·출간일·ISBN 은 이 파일의 표(series_bk)에만 두고 작품 상세에 보여 줌
 * - 표지: 대표 권(서재 카드 표지)이 TXT·EPUB·PDF 이고 그 파일 표지가 없을 때만 — EPUB 안 표지 먼저, 없으면 카카오 표지. 직접 고른 표지는 건드리지 않음
 * - 관리자가 [정보 편집]에서 직접 정한 항목(manual 2=작가, 4=설명)은 자동·수동 모두 덮어쓰지 않음
 * - 자동(기본 켬)은 "확실할 때만" 넣음: ISBN 일치, 또는 제목·작가 둘 다 일치(한 작품으로 좁혀질 때),
 *   ★ (13:59 만화책) 또는 작가가 없거나 달라도 제목이 같은 책이 한 출판사의 권 번호 시리즈로만 나올 때. 애매하면 '고르기 필요'로 남김
 *   카카오 키가 없으면 EPUB 안 정보만(파일 자신의 정보라 그대로 넣음). 키가 있는데 카카오를 잠시 못 쓰면(연결·한도·틀린 키) 자동은 쉼
 * - 받는 크기 제한(검색 1MB·표지 3MB), 표지 주소는 카카오·다음 그림 서버만, TLS 확인 켜 둠
 */
require_once __DIR__ . '/library.php';
require_once __DIR__ . '/library_hitomi.php';

const MC_BK_KAKAO = 'https://dapi.kakao.com';

/** 표 준비(처음 한 번, 트랜잭션 밖에서) — 서재 스키마 번호는 건드리지 않음 */
function mc_bk_ready(PDO $db) {
    static $ok = null;
    if ($ok !== null) return $ok;
    $ok = false;
    try {
        $db->exec('CREATE TABLE IF NOT EXISTS series_bk (
            series_id INTEGER PRIMARY KEY REFERENCES series(id) ON DELETE CASCADE,
            src TEXT NOT NULL DEFAULT \'\',
            isbn TEXT NOT NULL DEFAULT \'\',
            state TEXT NOT NULL DEFAULT \'\',
            data TEXT NOT NULL DEFAULT \'\',
            cands TEXT NOT NULL DEFAULT \'\',
            skip TEXT NOT NULL DEFAULT \'\',
            applied TEXT NOT NULL DEFAULT \'\',
            fetched_at INTEGER NOT NULL DEFAULT 0,
            tries INTEGER NOT NULL DEFAULT 0,
            next_at INTEGER NOT NULL DEFAULT 0,
            err TEXT NOT NULL DEFAULT \'\'
        )');
        $db->exec('CREATE INDEX IF NOT EXISTS ix_bk_state ON series_bk(state, next_at)');
        $ok = true;
    } catch (\Throwable $e) { error_log('[book] ready: ' . $e->getMessage()); }
    return $ok;
}

/** 설정 — epub: 파일 안 정보(기본 켬), kakao: 카카오 책(기본 켬 — 키가 있어야 동작), key: 카카오 REST API 키, auto: 새 작품 자동(기본 켬) */
function mc_bk_cfg(PDO $db) {
    $c = json_decode(mc_lib_meta_get($db, 'bk_cfg', ''), true);
    $c = is_array($c) ? $c : [];
    $b = function ($k) use ($c) { return array_key_exists($k, $c) ? !empty($c[$k]) : true; };
    return ['epub' => $b('epub'), 'kakao' => $b('kakao'), 'auto' => $b('auto'), 'key' => is_string($c['key'] ?? null) ? $c['key'] : ''];
}
function mc_bk_use_kakao(array $c) { return $c['kakao'] && $c['key'] !== ''; }
function mc_bk_on(array $c) { return $c['epub'] || mc_bk_use_kakao($c); }
/** 화면에 보일 키(끝 4자리만) */
function mc_bk_key_mask($k) { $k = (string)$k; return $k === '' ? '' : str_repeat('•', 8) . substr($k, -4); }

/** 필드 목록 — 작가(용어), 그림·옮긴이·출판사·출간·ISBN(표시만), 소개(작품 설명), 표지 */
function mc_bk_all_fields() { return ['author', 'ill', 'trl', 'pub', 'date', 'isbn', 'desc', 'cover']; }

/** ISBN 정리 — 10·13자리 확인(검사 숫자까지), 10자리는 13자리로. 아니면 '' */
function mc_bk_isbn($s) {
    $s = strtoupper(preg_replace('/[^0-9Xx]/', '', (string)$s));
    if (strlen($s) === 13 && ctype_digit($s) && preg_match('/^97[89]/', $s)) {
        $sum = 0; for ($i = 0; $i < 12; $i++) $sum += (int)$s[$i] * ($i % 2 ? 3 : 1);
        return ((10 - $sum % 10) % 10) === (int)$s[12] ? $s : '';
    }
    if (strlen($s) === 10 && preg_match('/^\d{9}[\dX]$/', $s)) {
        $sum = 0; for ($i = 0; $i < 10; $i++) $sum += ($s[$i] === 'X' ? 10 : (int)$s[$i]) * (10 - $i);
        if ($sum % 11 !== 0) return '';
        $t = '978' . substr($s, 0, 9); $sum = 0; for ($i = 0; $i < 12; $i++) $sum += (int)$t[$i] * ($i % 2 ? 3 : 1);
        return $t . ((10 - $sum % 10) % 10);
    }
    return '';
}
/** 글 안에서 ISBN 찾기(입력란·EPUB 식별자) */
function mc_bk_isbn_in($s) {
    if (preg_match_all('/(?<![0-9])(97[89][0-9\- ]{10,16}|[0-9][0-9\- ]{8,12}[0-9Xx])(?![0-9])/', (string)$s, $m)) {
        foreach ($m[1] as $x) { $i = mc_bk_isbn($x); if ($i !== '') return $i; }
    }
    return '';
}

/** 제목 비교 키 — 괄호 안(특장판·부제 등)·끝 권 번호를 빼고 서재 이름 키로 */
function mc_bk_title_key($t) {
    $t = mc_lib_nfc((string)$t);
    $t = preg_replace('/[\(\[（［【〈《「『][^\)\]）］】〉》」』]*[\)\]）］】〉》」』]/u', ' ', $t);
    $t = preg_replace('/\s*(?:제?\s*\d{1,4}\s*(?:권|부|화|巻|卷)?|vol\.?\s*\d{1,4}|\d{1,4}\s*[-~]\s*\d{1,4})\s*$/iu', '', (string)$t);
    return mc_lib_name_key((string)$t);
}
/** 끝 권 번호(없으면 0) — 같은 작품의 여러 권 중 1권을 고를 때 */
function mc_bk_title_no($t) {
    $t = preg_replace('/[\(\[（［【][^\)\]）］】]*[\)\]）］】]\s*$/u', '', mc_lib_nfc((string)$t));
    return preg_match('/(\d{1,4})\s*(?:권|巻|卷)?\s*$/u', (string)$t, $m) ? (int)$m[1] : 0;
}
/** 사람 이름 비교 키 */
function mc_bk_person_key($n) {
    $n = preg_replace('/\((?:지은이|지음|저|글|그림|옮긴이|옮김|역|일러스트|원작)\)|\s+(?:지음|저|글|그림|옮김|역)$/u', '', mc_lib_nfc((string)$n));
    return mc_lib_name_key((string)$n);
}
function mc_bk_people_match(array $a, array $b) {
    $ka = array_filter(array_map('mc_bk_person_key', $a)); $kb = array_filter(array_map('mc_bk_person_key', $b));
    return (bool)array_intersect($ka, $kb);
}

/** 글 정리(태그·엔티티 빼고 한 줄 공백) */
function mc_bk_text($s, $max) {
    $s = html_entity_decode(strip_tags(preg_replace('/<\s*(br|\/p|\/div|\/li)\b[^>]*>/i', "\n", (string)$s)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $s = mc_lib_nfc($s);
    $s = preg_replace("/[ \t\x{00A0}]+/u", ' ', (string)$s);
    $s = trim(preg_replace("/\s*\n\s*(\n\s*)+/u", "\n\n", (string)$s));
    if (mb_strlen($s, 'UTF-8') > $max) $s = rtrim(mb_substr($s, 0, $max, 'UTF-8')) . '…';
    return $s;
}
function mc_bk_name($s) { return mb_substr(mc_lib_clean(mc_lib_nfc((string)$s)), 0, 60, 'UTF-8'); }
function mc_bk_names(array $a) { $o = []; foreach ($a as $x) { $n = mc_bk_name($x); if ($n !== '' && !in_array($n, $o, true)) $o[] = $n; if (count($o) >= 10) break; } return $o; }
/** 날짜 → YYYY-MM-DD / YYYY-MM / YYYY */
function mc_bk_date($s) {
    if (preg_match('/^(\d{4})(?:-(\d{2})(?:-(\d{2}))?)?/', trim((string)$s), $m)) {
        if ((int)$m[1] < 1000) return '';
        return $m[1] . (isset($m[2]) && $m[2] !== '' ? '-' . $m[2] . (isset($m[3]) && $m[3] !== '' ? '-' . $m[3] : '') : '');
    }
    return '';
}

/** 작품의 권 — 서재 카드와 같은 순서(대표 사본 기준). 접근 권한은 보지 않음(관리자·서버 일) */
function mc_bk_series_vols(PDO $db, $sid) {
    $st = $db->prepare('SELECT * FROM volumes WHERE series_id=? AND missing=0 LIMIT 500');
    $st->execute([(int)$sid]);
    $rows = $st->fetchAll();
    if (!$rows) return [];
    $imp = mc_lib_implicit_first($rows);
    usort($rows, function ($a, $b) use ($imp) {
        $va = mc_lib_vol_sort_no($a, $imp); $vb = mc_lib_vol_sort_no($b, $imp);
        if ($va != $vb) return $va < $vb ? -1 : 1;
        return strnatcasecmp($a['filename'], $b['filename']);
    });
    return mc_lib_group_dups($rows, []);
}
/** 권의 실제 경로(콘텐츠 폴더 안일 때만) */
function mc_bk_abs(array $v) {
    $base = mc_lib_base((int)$v['bidx']);
    if (!$base || !mc_lib_inside_base((int)$v['bidx'], (string)$v['path'])) return '';
    return $base . $v['path'];
}

/** 히토미가 맡는 작품인지(파일 이름 끝 번호 또는 히토미 정보를 넣은 작품) */
function mc_bk_is_hm(PDO $db, $sid) {
    [$g] = mc_hm_series_gid($db, $sid);
    if ($g > 0) return true;
    if (!mc_hm_ready($db)) return false;
    $st = $db->prepare("SELECT 1 FROM series_hm WHERE series_id=? AND gid>0 AND state IN ('ok','check')");
    $st->execute([(int)$sid]);
    $r = (bool)$st->fetchColumn(); $st->closeCursor();
    return $r;
}

// ------------------------------------------------------------
// ① EPUB 안 정보
// ------------------------------------------------------------

/** EPUB 안 정보 읽기 — 실패하면 null. $cover=true 면 표지 그림 바이트도('cover_bytes') */
function mc_bk_epub_read($abs, $cover = false) {
    if ($abs === '' || !is_file($abs) || !class_exists('ZipArchive')) return null;
    $z = new ZipArchive();
    if ($z->open($abs) !== true) return null;
    try {
        $get = function ($name, $max) use ($z) {
            $i = $z->locateName($name);
            if ($i === false) $i = $z->locateName($name, ZipArchive::FL_NOCASE);
            if ($i === false) return null;
            $s = $z->statIndex($i);
            if (!$s || $s['size'] > $max) return null;
            $d = $z->getFromIndex($i);
            return is_string($d) ? $d : null;
        };
        $xml = function ($s) {
            if (!is_string($s) || $s === '' || stripos($s, '<!ENTITY') !== false) return null; // 엔티티 선언은 안 받음
            $prev = libxml_use_internal_errors(true);
            $d = new DOMDocument();
            $ok = $d->loadXML($s, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_COMPACT);
            libxml_clear_errors(); libxml_use_internal_errors($prev);
            return $ok ? $d : null;
        };
        $c = $xml($get('META-INF/container.xml', 65536));
        if (!$c) return null;
        $rf = $c->getElementsByTagName('rootfile')->item(0);
        $opfPath = $rf ? ltrim(str_replace('\\', '/', (string)$rf->getAttribute('full-path')), '/') : '';
        if ($opfPath === '') return null;
        $d = $xml($get($opfPath, 1048576));
        if (!$d) return null;
        $DC = 'http://purl.org/dc/elements/1.1/';
        $md = function ($tag) use ($d, $DC) { $o = []; foreach ($d->getElementsByTagNameNS($DC, $tag) as $n) $o[] = $n; return $o; };
        // EPUB3: <meta refines="#id" property="role">ill</meta>
        $refRole = [];
        foreach ($d->getElementsByTagName('meta') as $m) {
            if ($m->getAttribute('property') === 'role' && ($r = ltrim((string)$m->getAttribute('refines'), '#')) !== '') $refRole[$r] = strtolower(trim($m->textContent));
        }
        $out = ['src' => 'epub', 'title' => '', 'authors' => [], 'ill' => [], 'trl' => [], 'pub' => '', 'date' => '', 'isbn' => '', 'desc' => '', 'cover' => ''];
        $t = $md('title'); if ($t) $out['title'] = mb_substr(mc_lib_clean(mc_lib_nfc($t[0]->textContent)), 0, 300, 'UTF-8');
        foreach (array_merge($md('creator'), $md('contributor')) as $n) {
            $name = mc_lib_clean(mc_lib_nfc($n->textContent));
            if ($name === '') continue;
            $role = strtolower(trim((string)$n->getAttributeNS('http://www.idpf.org/2007/opf', 'role')));
            if ($role === '' && ($id = (string)$n->getAttribute('id')) !== '' && isset($refRole[$id])) $role = $refRole[$id];
            // 이름에 붙은 역할 글자("모모 (그림)", "홍길동 옮김")
            if (preg_match('/^(.*?)\s*(?:\(\s*(그림|일러스트|삽화|옮긴이|옮김|역|번역|지은이|지음|저|글)\s*\)|\s(그림|일러스트|옮김|역|번역|지음|저))$/u', $name, $mm)) {
                $name = trim($mm[1]); $w = $mm[2] !== '' ? $mm[2] : ($mm[3] ?? '');
                if ($role === '') $role = in_array($w, ['그림', '일러스트', '삽화'], true) ? 'ill' : (in_array($w, ['옮긴이', '옮김', '역', '번역'], true) ? 'trl' : 'aut');
            }
            if ($name === '') continue;
            $isCreator = $n->localName === 'creator';
            if (in_array($role, ['ill', 'art', 'clr'], true)) $out['ill'][] = $name;
            elseif ($role === 'trl') $out['trl'][] = $name;
            elseif ($role === 'aut' || ($role === '' && $isCreator)) $out['authors'][] = $name;
        }
        foreach (['authors', 'ill', 'trl'] as $k) $out[$k] = mc_bk_names($out[$k]);
        $p = $md('publisher'); if ($p) $out['pub'] = mc_bk_name($p[0]->textContent);
        foreach ($md('date') as $n) { $dt = mc_bk_date($n->textContent); if ($dt !== '') { $out['date'] = $dt; break; } }
        foreach ($md('identifier') as $n) { $i = mc_bk_isbn_in($n->textContent); if ($i !== '') { $out['isbn'] = $i; break; } }
        $ds = $md('description'); if ($ds) $out['desc'] = mc_bk_text($ds[0]->textContent, 2000);
        // 표지: EPUB3 properties="cover-image" → EPUB2 <meta name="cover" content="id"> → id·주소에 cover 가 든 그림
        $items = []; $coverId = '';
        foreach ($d->getElementsByTagName('meta') as $m) if (strtolower((string)$m->getAttribute('name')) === 'cover') { $coverId = (string)$m->getAttribute('content'); break; }
        $href = '';
        foreach ($d->getElementsByTagName('item') as $it) {
            $mt = strtolower((string)$it->getAttribute('media-type'));
            if (strpos($mt, 'image/') !== 0) continue;
            $h = (string)$it->getAttribute('href'); $id = (string)$it->getAttribute('id');
            if (preg_match('/(^|\s)cover-image(\s|$)/', (string)$it->getAttribute('properties'))) { $href = $h; break; }
            if ($coverId !== '' && $id === $coverId) $href = $h;
            $items[] = [$id, $h];
        }
        if ($href === '') foreach ($items as [$id, $h]) if (stripos($id . ' ' . $h, 'cover') !== false) { $href = $h; break; }
        if ($href !== '') {
            $dir = strpos($opfPath, '/') !== false ? substr($opfPath, 0, strrpos($opfPath, '/') + 1) : '';
            $parts = [];
            foreach (explode('/', $dir . rawurldecode(preg_replace('/[?#].*$/', '', $href))) as $seg) {
                if ($seg === '' || $seg === '.') continue;
                if ($seg === '..') { array_pop($parts); continue; }
                $parts[] = $seg;
            }
            $cp = implode('/', $parts);
            $i = $z->locateName($cp);
            if ($i !== false) {
                $out['cover'] = 'epub';
                if ($cover) { $s = $z->statIndex($i); if ($s && $s['size'] > 0 && $s['size'] <= 8388608) { $b = $z->getFromIndex($i); if (is_string($b)) $out['cover_bytes'] = $b; } }
            }
        }
        return $out;
    } catch (\Throwable $e) {
        error_log('[book] epub: ' . $e->getMessage());
        return null;
    } finally {
        $z->close();
    }
}

/** 작품의 첫 EPUB 권 정보(없으면 null) */
function mc_bk_series_epub(PDO $db, $sid, $cover = false) {
    foreach (mc_bk_series_vols($db, $sid) as $v) {
        if (strtolower((string)$v['ext']) !== 'epub') continue;
        $e = mc_bk_epub_read(mc_bk_abs($v), $cover);
        return $e ?: null;
    }
    return null;
}

// ------------------------------------------------------------
// ② 카카오 책 검색
// ------------------------------------------------------------

/** 카카오 책 검색 — ['ok'=>bool, 'err'=>''|'key'|'quota'|'net'|'ssl'|'bad'|'nocurl', 'msg'=>원인, 'docs'=>[...]] */
function mc_bk_kakao($key, array $params) {
    if (!function_exists('curl_init')) return ['ok' => false, 'err' => 'nocurl', 'msg' => 'curl'];
    if ((string)$key === '') return ['ok' => false, 'err' => 'key', 'msg' => 'no key'];
    $base = MC_BK_KAKAO;
    $t = getenv('MC_BK_TEST_BASE'); // 시험 서버용(운영에는 없음 — 서버 환경 변수로만)
    if (is_string($t) && preg_match('~^http://127\.0\.0\.1:\d+$~', $t)) $base = $t;
    $ch = curl_init($base . '/v3/search/book?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
    $buf = ''; $big = false;
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => false, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => 12,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
        CURLOPT_HTTPHEADER => ['Authorization: KakaoAK ' . preg_replace('/[^A-Za-z0-9_\-]/', '', (string)$key), 'Accept: application/json'],
        CURLOPT_USERAGENT => 'myComix',
        CURLOPT_ENCODING => '',
        CURLOPT_WRITEFUNCTION => function ($c, $d) use (&$buf, &$big) { $buf .= $d; if (strlen($buf) > 1048576) { $big = true; return 0; } return strlen($d); },
    ]);
    $ok = mc_ca_exec($ch, function () use (&$buf, &$big) { $buf = ''; $big = false; }); // ★ (2026-12-18 10:41) 인증서 오류면 대신 인증서 묶음으로 한 번 더(mc_ca.php)
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $eno = curl_errno($ch); $emsg = curl_error($ch);
    curl_close($ch);
    if ($big) return ['ok' => false, 'err' => 'bad', 'msg' => 'too big'];
    if ($ok === false || $code === 0) {
        $ssl = in_array($eno, [35, 51, 58, 59, 60, 77, 80, 82, 83, 90, 91], true);
        return ['ok' => false, 'err' => $ssl ? 'ssl' : 'net', 'msg' => $emsg];
    }
    $j = json_decode($buf, true);
    if ($code === 401 || $code === 403) return ['ok' => false, 'err' => 'key', 'msg' => 'HTTP ' . $code . (is_array($j) && !empty($j['message']) ? ' ' . mb_substr((string)$j['message'], 0, 100, 'UTF-8') : '')];
    if ($code === 429) return ['ok' => false, 'err' => 'quota', 'msg' => 'HTTP 429'];
    if ($code !== 200) return ['ok' => false, 'err' => 'net', 'msg' => 'HTTP ' . $code];
    if (!is_array($j) || !isset($j['documents']) || !is_array($j['documents'])) return ['ok' => false, 'err' => 'bad', 'msg' => 'parse'];
    $docs = [];
    foreach (array_slice($j['documents'], 0, 30) as $x) if (is_array($x)) $docs[] = mc_bk_kakao_norm($x);
    return ['ok' => true, 'err' => '', 'msg' => '', 'docs' => $docs];
}

/** 그림 주소 확인 — https 이고 카카오·다음 그림 서버만 */
function mc_bk_img_url($u) {
    $u = trim((string)$u);
    if (!preg_match('~^https://([a-z0-9.-]+)/~i', $u, $m) || strlen($u) > 1000) return '';
    $h = strtolower($m[1]);
    return preg_match('/(^|\.)(kakaocdn\.net|daumcdn\.net)$/', $h) ? $u : '';
}
/** 카카오 결과 한 권 정리 */
function mc_bk_kakao_norm(array $x) {
    $isbn = '';
    // 13자리가 있으면 그것(10자리를 바꾼 값보다 먼저), 없으면 10자리를 13자리로
    foreach (preg_split('/\s+/', trim((string)($x['isbn'] ?? ''))) as $raw) { $i = mc_bk_isbn($raw); if ($i === '') continue; if (strlen(preg_replace('/[^0-9Xx]/', '', $raw)) === 13) { $isbn = $i; break; } if ($isbn === '') $isbn = $i; }
    $th = mc_bk_img_url($x['thumbnail'] ?? '');
    // 작은 그림 주소(…/thumb/R120x174…?fname=원본) → 원본 주소도 같이(표지로 쓸 때 먼저 시도)
    $big = '';
    $qs = $th !== '' ? (string)parse_url($th, PHP_URL_QUERY) : '';
    if ($qs !== '') { $p = []; parse_str($qs, $p); if (!empty($p['fname']) && is_string($p['fname'])) $big = mc_bk_img_url(preg_replace('~^http://~i', 'https://', $p['fname'])); }
    $date = '';
    if (!empty($x['datetime'])) $date = mc_bk_date(substr((string)$x['datetime'], 0, 10));
    return [
        'src' => 'kakao', 'title' => mb_substr(mc_lib_clean(mc_lib_nfc((string)($x['title'] ?? ''))), 0, 300, 'UTF-8'),
        'authors' => mc_bk_names((array)($x['authors'] ?? [])), 'ill' => [], 'trl' => mc_bk_names((array)($x['translators'] ?? [])),
        'pub' => mc_bk_name($x['publisher'] ?? ''), 'date' => $date, 'isbn' => $isbn,
        'desc' => mc_bk_text($x['contents'] ?? '', 2000), 'cover' => $th !== '' ? 'kakao' : '', 'thumb' => $th, 'thumb_big' => $big,
    ];
}

// ------------------------------------------------------------
// 찾기(후보 만들기) — 수동 창·자동 모두
// ------------------------------------------------------------

/**
 * 후보 찾기
 * @param array $opt ['q'=>제목, 'a'=>작가, 'isbn'=>ISBN] — 비우면 작품 이름·작가·EPUB ISBN
 * @return array ['ok'=>bool, 'err'=>…, 'msg'=>…, 'cands'=>[...], 'best'=>확실한 후보 번호(-1 = 없음), 'q'=>…, 'a'=>…]
 */
function mc_bk_find(PDO $db, $sid, array $opt = []) {
    $c = mc_bk_cfg($db);
    $sid = (int)$sid;
    $st = $db->prepare('SELECT name FROM series WHERE id=?'); $st->execute([$sid]); $name = (string)$st->fetchColumn(); $st->closeCursor();
    $terms = mc_lib_series_terms($db, $sid);
    $myAuthors = array_map(function ($r) { return (string)$r['name']; }, $terms['author'] ?? []);
    $ep = $c['epub'] ? mc_bk_series_epub($db, $sid) : null;
    if ($ep && !$myAuthors) $myAuthors = $ep['authors'];
    $q = trim((string)($opt['q'] ?? '')); $a = trim((string)($opt['a'] ?? ''));
    $isbn = mc_bk_isbn_in((string)($opt['isbn'] ?? ''));
    if ($isbn === '' && $q !== '' && preg_match('/^[0-9Xx\- ]+$/', $q)) { $isbn = mc_bk_isbn_in($q); if ($isbn !== '') $q = ''; } // 제목 칸에 ISBN 만 넣었으면
    $manual = $q !== '' || $a !== '' || $isbn !== '';
    if (!$manual) { $q = $name; $a = $myAuthors[0] ?? ''; $isbn = $ep['isbn'] ?? ''; }
    if (mb_strlen($q, 'UTF-8') > 100) $q = mb_substr($q, 0, 100, 'UTF-8');
    if (mb_strlen($a, 'UTF-8') > 60) $a = mb_substr($a, 0, 60, 'UTF-8');
    $wantAuthors = $a !== '' ? [$a] : $myAuthors;
    $out = ['ok' => true, 'err' => '', 'msg' => '', 'cands' => [], 'best' => -1, 'q' => $q, 'a' => $a, 'isbn' => $isbn, 'epub' => $ep ? 1 : 0];
    $kk = [];
    if (mc_bk_use_kakao($c)) {
        $seen = [];
        $add = function (array $docs, $why) use (&$kk, &$seen) { foreach ($docs as $d) { $k = $d['isbn'] !== '' ? $d['isbn'] : md5($d['title'] . '|' . implode(',', $d['authors']) . '|' . $d['pub']); if (isset($seen[$k])) continue; $seen[$k] = 1; $d['why'] = $why; $kk[] = $d; } };
        if ($isbn !== '') {
            $r = mc_bk_kakao($c['key'], ['query' => $isbn, 'target' => 'isbn', 'size' => 5]);
            if (!$r['ok']) return array_merge($out, ['ok' => false, 'err' => $r['err'], 'msg' => $r['msg']]);
            $add(array_values(array_filter($r['docs'], function ($d) use ($isbn) { return $d['isbn'] === $isbn; })), 'isbn');
        }
        if ($q !== '') {
            usleep($isbn !== '' ? 300000 : 0);
            // 직접 넣은 작가가 있으면 제목+작가로(대상 지정 없이) 먼저, 안 나오면 제목만
            $r = mc_bk_kakao($c['key'], $a !== '' && $manual ? ['query' => $q . ' ' . $a, 'size' => 20] : ['query' => $q, 'target' => 'title', 'size' => 20]);
            if (!$r['ok']) return array_merge($out, ['ok' => false, 'err' => $r['err'], 'msg' => $r['msg']]);
            $tk = mc_bk_title_key($q);
            $docs = $r['docs'];
            if ($a !== '' && $manual && !$docs) { // 제목+작가로 안 나오면 제목만으로
                $r = mc_bk_kakao($c['key'], ['query' => $q, 'target' => 'title', 'size' => 20]);
                if (!$r['ok']) return array_merge($out, ['ok' => false, 'err' => $r['err'], 'msg' => $r['msg']]);
                $docs = $r['docs'];
            }
            foreach ($docs as &$d) {
                $same = $tk !== '' && mc_bk_title_key($d['title']) === $tk;
                $d['why'] = $same && $wantAuthors && mc_bk_people_match($wantAuthors, $d['authors']) ? 'match' : ($same ? 'title' : '');
            }
            unset($d);
            // 확실한 것 먼저, 같은 등급이면 1권(또는 번호 없는 책)·먼저 나온 책 먼저
            usort($docs, function ($x, $y) {
                $r = ['match' => 0, 'title' => 1, '' => 2];
                if ($r[$x['why']] !== $r[$y['why']]) return $r[$x['why']] - $r[$y['why']];
                $nx = mc_bk_title_no($x['title']); $ny = mc_bk_title_no($y['title']);
                $nx = $nx <= 1 ? 0 : $nx; $ny = $ny <= 1 ? 0 : $ny;
                if ($nx !== $ny) return $nx - $ny;
                return strcmp($x['date'] ?: '9999', $y['date'] ?: '9999');
            });
            foreach ($docs as $d) { $w = $d['why']; unset($d['why']); $add([$d], $w); }
        }
    }
    // 후보: 파일 안 정보(있으면 맨 앞) + 카카오(최대 10)
    $cands = [];
    if ($ep && ($ep['authors'] || $ep['pub'] || $ep['isbn'] || $ep['desc'] || $ep['ill'] || $ep['cover'])) { $e = $ep; $e['why'] = 'file'; $e['thumb'] = ''; $e['thumb_big'] = ''; $cands[] = $e; }
    foreach (array_slice($kk, 0, 10) as $d) {
        // 파일 자신의 정보로 빈 칸 채움(그림·옮긴이), 소개는 EPUB 것이 있으면 그것(카카오는 앞부분만), 표지는 EPUB 안 표지 먼저
        if ($ep) {
            if (!$d['ill']) $d['ill'] = $ep['ill'];
            if (!$d['trl']) $d['trl'] = $ep['trl'];
            if ($ep['desc'] !== '') $d['desc'] = $ep['desc'];
            if ($ep['cover'] !== '') $d['cover'] = 'epub';
        }
        $cands[] = $d;
    }
    foreach ($cands as $i => &$cd) $cd['k'] = $i;
    unset($cd);
    $out['cands'] = $cands;
    // 확실한 후보: ISBN 일치 → 제목·작가 일치가 한 작품(같은 출판사)으로 좁혀질 때 그 1권 → (카카오가 못 정하면) 파일 안 정보
    $best = -1;
    foreach ($cands as $i => $cd) if ($cd['why'] === 'isbn') { $best = $i; break; }
    if ($best < 0) {
        $m = array_values(array_filter($cands, function ($x) { return $x['why'] === 'match'; }));
        // 특장판·리커버 등 괄호 붙은 판은 빼고 봄(남는 게 없으면 모두) — 남은 책이 한 작품(같은 출판사)이면 그 1권
        $plain = array_values(array_filter($m, function ($x) { return !preg_match('/[\(\[（［【〈《]/u', $x['title']); }));
        if ($plain) $m = $plain;
        if ($m) {
            $works = [];
            foreach ($m as $x) $works[mc_bk_title_key($x['title']) . '|' . mc_lib_name_key($x['pub'])] = 1;
            if (count($works) === 1) $best = $m[0]['k'];
        }
    }
    // ★ (2026-12-17 13:59, 펜닐 요청 — 만화책) 작가가 없거나 다르게 적힌 경우(영어·일본어 읽기 등): 제목이 같은 책이 한 출판사의 권 번호 시리즈(서로 다른 번호 2권 이상)로만
    //   나오면 그 시리즈의 1권(괄호 붙은 판은 빼고 봄). 번호 없는 같은 제목 책이 섞이거나 출판사가 둘 이상이면 애매 → 고르기
    if ($best < 0) {
        $same = array_values(array_filter($cands, function ($x) { return in_array($x['why'], ['match', 'title'], true) && !preg_match('/[\(\[（［【〈《]/u', $x['title']); }));
        $pubs = []; $nos = []; $plainNo = false;
        foreach ($same as $x) { $pubs[mc_lib_name_key($x['pub'])] = 1; $n = mc_bk_title_no($x['title']); if ($n >= 1) $nos[$n] = 1; else $plainNo = true; }
        if ($same && count($pubs) === 1 && count($nos) >= 2 && !$plainNo) {
            $best = $same[0]['k']; // 정렬이 1권 먼저
            foreach ($same as $x) if ($cands[$x['k']]['why'] === 'title') $cands[$x['k']]['why'] = 'series';
            $out['cands'] = $cands;
        }
    }
    if ($best < 0 && $ep && isset($cands[0]) && $cands[0]['why'] === 'file' && (!$manual || !empty($opt['auto']))) {
        // 카카오에 제목은 같은데 작가가 다른 책만 있으면 애매함 — 그래도 파일 자신의 정보는 맞으므로 넣음
        $best = 0;
    }
    $out['best'] = $best;
    return $out;
}

// ------------------------------------------------------------
// 표지
// ------------------------------------------------------------

/** 대표 권과 그 파일의 지금 표지 상태 — ['vol'=>권|null, 'abs'=>경로, 'kind'=>'none'|'file'(같은 이름 그림)|'mine'(직접 고른 표지)|'ours'(여기서 넣은 표지)|'na'(TXT·EPUB·PDF 아님)] */
function mc_bk_cover_state(PDO $db, $sid, array $applied) {
    $vols = mc_bk_series_vols($db, $sid);
    $v = $vols[0] ?? null;
    if (!$v) return ['vol' => null, 'abs' => '', 'kind' => 'na'];
    $ext = strtolower((string)$v['ext']);
    $abs = mc_bk_abs($v);
    if ($abs === '' || !in_array($ext, ['txt', 'epub', 'pdf'], true)) return ['vol' => $v, 'abs' => $abs, 'kind' => 'na'];
    $o = ['vol' => $v, 'abs' => $abs, 'kind' => 'none'];
    if (function_exists('mc_file_cover_path')) {
        $fc = mc_file_cover_path($abs);
        if (is_file($fc)) {
            $mine = !empty($applied['cover']) && ($applied['cover']['p'] ?? '') === md5($fc) && (int)($applied['cover']['t'] ?? -1) === (int)@filemtime($fc);
            $o['kind'] = $mine ? 'ours' : 'mine';
            return $o;
        }
    }
    $bn = preg_replace('/\.(txt|epub|pdf)$/i', '', $abs);
    foreach ([$bn . '.jpg', $bn . '.jpeg', $bn . '.png', $bn . '.webp', $abs . '.jpg', $abs . '.jpeg', $abs . '.png', $abs . '.webp'] as $p) if (is_file($p)) { $o['kind'] = 'file'; return $o; }
    return $o;
}

/** 그림 받기(카카오·다음 그림 서버만, 3MB 까지) */
function mc_bk_get_img($url) {
    $url = mc_bk_img_url($url);
    $t = getenv('MC_BK_TEST_BASE');
    $test = is_string($t) && preg_match('~^http://127\.0\.0\.1:\d+$~', $t);
    if ($url === '' || !function_exists('curl_init')) return '';
    if ($test) $url = $t . '/img?u=' . rawurlencode($url); // 시험 서버: 가짜 그림 서버로
    $ch = curl_init($url);
    $buf = ''; $big = false;
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => false, CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => 15,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | ($test ? CURLPROTO_HTTP : 0), CURLOPT_USERAGENT => 'myComix',
        CURLOPT_WRITEFUNCTION => function ($c, $d) use (&$buf, &$big) { $buf .= $d; if (strlen($buf) > 3145728) { $big = true; return 0; } return strlen($d); },
    ]);
    $ok = mc_ca_exec($ch, function () use (&$buf, &$big) { $buf = ''; $big = false; }); // ★ (2026-12-18 10:41) 인증서 오류면 대신 인증서 묶음으로
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ($ok !== false && !$big && $code === 200) ? $buf : '';
}

/**
 * 표지 넣기·빼기(트랜잭션 밖 — 파일·네트워크) — 고친 applied['cover'] 를 돌려줌
 * $want=true: 표지가 없거나 여기서 넣은 표지일 때만 새로 넣음 / false: 여기서 넣은 표지면 뗌(직접 고른 표지·같은 이름 그림은 그대로)
 */
function mc_bk_cover_do(PDO $db, $sid, array $cand, $want, array $applied) {
    $cs = mc_bk_cover_state($db, $sid, $applied);
    $cur = $applied['cover'] ?? null;
    if (!in_array($cs['kind'], ['none', 'ours'], true)) return $cs['kind'] === 'mine' || $cs['kind'] === 'file' ? null : $cur; // 다른 표지가 있음 → 우리 기록은 지움
    $fc = function_exists('mc_file_cover_path') ? mc_file_cover_path($cs['abs']) : '';
    if (!$want) {
        if ($cs['kind'] === 'ours' && $fc !== '') @unlink($fc);
        return null;
    }
    $bytes = '';
    if (($cand['cover'] ?? '') === 'epub') {
        foreach (mc_bk_series_vols($db, $sid) as $v) { if (strtolower((string)$v['ext']) !== 'epub') continue; $e = mc_bk_epub_read(mc_bk_abs($v), true); $bytes = (string)($e['cover_bytes'] ?? ''); break; }
        if ($bytes === '' && !empty($cand['thumb'])) $bytes = mc_bk_get_img($cand['thumb']);
    } elseif (($cand['cover'] ?? '') === 'kakao') {
        if (!empty($cand['thumb_big'])) $bytes = mc_bk_get_img($cand['thumb_big']);
        if ($bytes === '' && !empty($cand['thumb'])) $bytes = mc_bk_get_img($cand['thumb']);
    }
    if ($bytes === '' || !function_exists('mc_write_file_cover') || !mc_write_file_cover($cs['abs'], $bytes)) return $cs['kind'] === 'ours' ? $cur : null;
    clearstatcache(true, $fc);
    return ['p' => md5($fc), 't' => (int)@filemtime($fc)];
}

// ------------------------------------------------------------
// 적용
// ------------------------------------------------------------

/**
 * 적용(트랜잭션 안에서 부름) — $fields 에 든 항목만, 빠진 항목은 skip 으로 기억. 직접 정한 항목(작가 2·설명 4)은 건드리지 않음
 * $applied: 이전 적용 기록(소개 지문·표지) — 표지는 미리 mc_bk_cover_do 로 처리해 넘김
 */
function mc_bk_apply(PDO $db, $sid, array $cand, array $fields, array $applied, $state = 'ok') {
    $sid = (int)$sid;
    $st = $db->prepare('SELECT manual, description FROM series WHERE id=?');
    $st->execute([$sid]);
    $s = $st->fetch(); $st->closeCursor();
    if (!$s) return false;
    $man = (int)$s['manual'];
    $fields = array_values(array_intersect(mc_bk_all_fields(), $fields));
    // 작가 — 여기서 넣었던 값만 떼고 다시
    if (!($man & 2)) {
        $db->prepare("DELETE FROM series_terms WHERE series_id=? AND source='book' AND term_id IN (SELECT id FROM terms WHERE kind='author')")->execute([$sid]);
        if (in_array('author', $fields, true)) {
            $ins = $db->prepare("INSERT OR IGNORE INTO series_terms(series_id, term_id, source) VALUES(?,?,'book')");
            foreach ((array)($cand['authors'] ?? []) as $n) { $tid = mc_lib_term_id($db, 'author', $n); if ($tid) $ins->execute([$sid, $tid]); }
        }
    }
    // 소개 — 비어 있거나 여기서 넣은 글일 때만 바꿈
    $curDesc = (string)$s['description'];
    $ours = isset($applied['desc']) && $curDesc !== '' && md5($curDesc) === $applied['desc'];
    if (!($man & 4)) {
        $nd = (string)($cand['desc'] ?? '');
        if (in_array('desc', $fields, true) && $nd !== '' && ($curDesc === '' || $ours)) {
            $db->prepare('UPDATE series SET description=? WHERE id=?')->execute([$nd, $sid]);
            $applied['desc'] = md5($nd);
        } elseif ($ours && !in_array('desc', $fields, true)) {
            $db->prepare("UPDATE series SET description='' WHERE id=?")->execute([$sid]);
            unset($applied['desc']);
        } elseif (!$ours) unset($applied['desc']);
    }
    $skip = array_values(array_diff(mc_bk_all_fields(), $fields));
    $data = $cand; unset($data['cover_bytes'], $data['k']);
    $db->prepare('INSERT INTO series_bk(series_id, src, isbn, state, data, skip, applied, fetched_at, tries, next_at, err) VALUES(?,?,?,?,?,?,?,?,0,0,\'\')
        ON CONFLICT(series_id) DO UPDATE SET src=excluded.src, isbn=excluded.isbn, state=excluded.state, data=excluded.data, skip=excluded.skip, applied=excluded.applied, fetched_at=excluded.fetched_at, tries=0, next_at=0, err=\'\'')
        ->execute([$sid, (string)($cand['src'] ?? ''), (string)($cand['isbn'] ?? ''), $state, json_encode($data, JSON_UNESCAPED_UNICODE), implode(',', $skip), json_encode($applied), time()]);
    $db->prepare('UPDATE series SET updated_at=? WHERE id=?')->execute([time(), $sid]);
    return true;
}

/** 작품 상세에 보일 값 — 없으면 null */
function mc_bk_get(PDO $db, $sid) {
    if (!mc_bk_ready($db)) return null;
    $st = $db->prepare('SELECT * FROM series_bk WHERE series_id=?');
    $st->execute([(int)$sid]);
    $r = $st->fetch(); $st->closeCursor();
    if (!$r) return null;
    $r['data'] = json_decode((string)$r['data'], true) ?: [];
    $r['skip'] = array_values(array_filter(explode(',', (string)$r['skip'])));
    $r['applied'] = json_decode((string)$r['applied'], true) ?: [];
    return $r;
}

/** 진행 상황 숫자 */
function mc_bk_stats(PDO $db) {
    $o = ['wait' => 0, 'ok' => 0, 'today' => 0, 'pick' => 0, 'none' => 0, 'fail' => 0, 'hm' => 0];
    if (!mc_bk_ready($db)) return $o;
    foreach ($db->query('SELECT state, COUNT(*) AS n FROM series_bk GROUP BY state')->fetchAll() as $r) if (isset($o[$r['state']])) $o[$r['state']] = (int)$r['n'];
    $st = $db->prepare("SELECT COUNT(*) FROM series_bk WHERE state='ok' AND fetched_at>=?");
    $st->execute([strtotime('today')]);
    $o['today'] = (int)$st->fetchColumn();
    $o['new'] = (int)$db->query('SELECT COUNT(*) FROM series s LEFT JOIN series_bk b ON b.series_id=s.id WHERE b.series_id IS NULL')->fetchColumn();
    $o['net'] = (int)mc_lib_meta_get($db, 'bk_net_fail', '0');
    $o['net_msg'] = mc_lib_meta_get($db, 'bk_net_msg', '');
    $o['key_bad'] = (int)mc_lib_meta_get($db, 'bk_key_bad', '0');
    $o['last_ok'] = (int)mc_lib_meta_get($db, 'bk_last_ok', '0');
    return $o;
}

/** 연결 쉬는 중인지(연결 실패 30분·하루 한도 1시간) */
function mc_bk_resting(PDO $db) {
    $now = time();
    $nf = (int)mc_lib_meta_get($db, 'bk_net_fail', '0');
    $rest = mc_lib_meta_get($db, 'bk_net_msg', '') === 'quota' ? 3600 : 1800;
    return $now - $nf < $rest;
}

/** 자동으로 할 일이 있는지(가볍게 — 없으면 5분 동안 다시 안 봄) */
function mc_bk_due(PDO $db) {
    try {
        $c = mc_bk_cfg($db);
        if (!mc_bk_on($c)) return false;
        $now = time();
        if ((int)mc_lib_meta_get($db, 'bk_idle_until', '0') > $now) return false;
        if ($now - (int)substr(mc_lib_meta_get($db, 'bk_lock', ''), 17) < 90) return false; // 누가 하는 중
        if (!mc_bk_ready($db)) return false;
        $st = $db->prepare("SELECT 1 FROM series_bk WHERE state IN ('wait','fail') AND next_at<=? LIMIT 1");
        $st->execute([$now]);
        $has = (bool)$st->fetchColumn();
        if (!$has && $c['auto']) $has = (bool)$db->query('SELECT 1 FROM series s LEFT JOIN series_bk b ON b.series_id=s.id WHERE b.series_id IS NULL LIMIT 1')->fetchColumn();
        if (!$has && $c['auto']) { $st = $db->prepare("SELECT 1 FROM series_bk WHERE state IN ('none','pick','hm') AND fetched_at<? LIMIT 1"); $st->execute([$now - 2592000]); $has = (bool)$st->fetchColumn(); }
        // 카카오 키를 쓰는데 지금 못 씀(연결 안 됨·한도·틀린 키) → 쉼(EPUB 정보만으로 넣으면 카카오 정보가 있던 작품이 덜 채워질 수 있어서)
        if ($has && mc_bk_use_kakao($c) && (mc_bk_resting($db) || (int)mc_lib_meta_get($db, 'bk_key_bad', '0'))) $has = false;
        if (!$has) mc_lib_meta_set($db, 'bk_idle_until', (string)($now + 300));
        return $has;
    } catch (\Throwable $e) { error_log('[book] due: ' . $e->getMessage()); return false; }
}

/** 대기열 채우기 — 새 작품(표에 없는 것)·못 찾음·고르기 필요·히토미 작품(30일마다 다시 봄) */
function mc_bk_enqueue(PDO $db, $max = 300) {
    $now = time();
    $ids = $db->query('SELECT s.id FROM series s LEFT JOIN series_bk b ON b.series_id=s.id WHERE b.series_id IS NULL ORDER BY s.id DESC LIMIT ' . (int)$max)->fetchAll(PDO::FETCH_COLUMN);
    $st = $db->prepare("SELECT series_id FROM series_bk WHERE state IN ('none','pick','hm') AND fetched_at<? LIMIT " . (int)$max);
    $st->execute([$now - 2592000]);
    $ids = array_merge($ids, $st->fetchAll(PDO::FETCH_COLUMN));
    if (!$ids) return 0;
    $up = $db->prepare("INSERT INTO series_bk(series_id, state, fetched_at, next_at) VALUES(?,?,?,0)
        ON CONFLICT(series_id) DO UPDATE SET state=excluded.state, fetched_at=excluded.fetched_at, next_at=0");
    mc_lib_begin_write($db);
    foreach ($ids as $sid) $up->execute([(int)$sid, mc_bk_is_hm($db, (int)$sid) ? 'hm' : 'wait', $now]);
    $db->commit();
    return count($ids);
}

/**
 * 자동 한 차례(서버에서) — 동시에 하나만. 확실할 때만 넣음
 * @return array ['done'=>넣은 수, 'left'=>남은 대기 수(대략)]
 */
function mc_bk_auto_step(PDO $db, $maxN = 8, $budget = 25) {
    $out = ['done' => 0, 'left' => 0];
    $c = mc_bk_cfg($db);
    if (!mc_bk_on($c) || !mc_bk_ready($db)) return $out;
    // 카카오 키를 쓰는데 지금 못 씀 → 이번 차례는 쉼(위 mc_bk_due 와 같은 이유)
    if (mc_bk_use_kakao($c) && (mc_bk_resting($db) || (int)mc_lib_meta_get($db, 'bk_key_bad', '0'))) return $out;
    $now = time();
    $tok = bin2hex(random_bytes(8));
    $st = $db->prepare("INSERT INTO meta(k, v) VALUES('bk_lock', ?) ON CONFLICT(k) DO UPDATE SET v=excluded.v WHERE CAST(substr(meta.v, 18) AS INTEGER) < ?");
    $st->execute([$tok . '|' . $now, $now - 90]);
    if (mc_lib_meta_get($db, 'bk_lock', '') !== $tok . '|' . $now) return $out;
    $t0 = microtime(true);
    try {
        if ($c['auto']) mc_bk_enqueue($db);
        $kakaoNow = mc_bk_use_kakao($c);
        $q = $db->prepare("SELECT series_id, tries, skip, applied FROM series_bk WHERE state IN ('wait','fail') AND next_at<=? ORDER BY next_at, series_id DESC LIMIT " . (int)$maxN);
        $q->execute([$now]);
        $calls = 0;
        foreach ($q->fetchAll() as $r) {
            if (microtime(true) - $t0 > $budget) break;
            mc_lib_meta_set($db, 'bk_lock', $tok . '|' . time());
            $sid = (int)$r['series_id'];
            if (mc_bk_is_hm($db, $sid)) { $db->prepare("UPDATE series_bk SET state='hm', fetched_at=? WHERE series_id=?")->execute([time(), $sid]); continue; }
            if ($calls > 0 && $kakaoNow) usleep(1000000); // 1초 간격(카카오에 몰리지 않게)
            $applied = json_decode((string)$r['applied'], true) ?: [];
            // 관리자가 직접 고른 책이면 그 책(ISBN)으로 다시 — 전체 다시 가져오기 때 다른 책으로 바뀌거나 '고르기 필요'가 되지 않게
            $pick = (string)($applied['pick'] ?? '');
            $f = mc_bk_find($db, $sid, ($pick !== '' && $pick !== 'epub') ? ['isbn' => $pick, 'auto' => 1] : []);
            if ($f['ok'] && $pick === 'epub') foreach ($f['cands'] as $i => $cd) if ($cd['why'] === 'file') { $f['best'] = $i; break; }
            if ($kakaoNow) $calls++;
            if (!$f['ok']) {
                if (in_array($f['err'], ['net', 'ssl', 'nocurl', 'quota'], true)) {
                    mc_lib_meta_set($db, 'bk_net_fail', (string)time());
                    mc_lib_meta_set($db, 'bk_net_msg', $f['err'] === 'quota' ? 'quota' : $f['err'] . ($f['msg'] !== '' ? ': ' . mb_substr($f['msg'], 0, 200, 'UTF-8') : ''));
                    break;
                }
                if ($f['err'] === 'key') { mc_lib_meta_set($db, 'bk_key_bad', (string)time()); break; }
                $tries = (int)$r['tries'] + 1;
                $db->prepare("UPDATE series_bk SET state='fail', tries=?, next_at=?, err=? WHERE series_id=?")->execute([$tries, time() + min(604800, 3600 * (2 ** min(7, $tries))), mb_substr($f['msg'], 0, 100, 'UTF-8'), $sid]);
                continue;
            }
            $cands = $f['cands'];
            if ($f['best'] < 0) {
                $state = $cands ? 'pick' : 'none';
                $db->prepare("UPDATE series_bk SET state=?, cands=?, fetched_at=?, err='' WHERE series_id=?")->execute([$state, json_encode(mc_bk_cands_store($cands), JSON_UNESCAPED_UNICODE), time(), $sid]);
                continue;
            }
            $cand = $cands[$f['best']];
            $skip = array_filter(explode(',', (string)$r['skip']));
            $fields = array_values(array_diff(mc_bk_all_fields(), $skip));
            $applied['cover'] = mc_bk_cover_do($db, $sid, $cand, in_array('cover', $fields, true), $applied);
            if ($applied['cover'] === null) unset($applied['cover']);
            mc_lib_begin_write($db);
            mc_bk_apply($db, $sid, $cand, $fields, $applied);
            $db->prepare("UPDATE series_bk SET cands=? WHERE series_id=?")->execute([json_encode(mc_bk_cands_store($cands), JSON_UNESCAPED_UNICODE), $sid]);
            $db->commit();
            mc_lib_meta_set($db, 'bk_last_ok', (string)time());
            $out['done']++;
        }
        $st = $db->prepare("SELECT COUNT(*) FROM series_bk WHERE state IN ('wait','fail') AND next_at<=?");
        $st->execute([time()]);
        $out['left'] = (int)$st->fetchColumn();
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('[book] step: ' . $e->getMessage());
    } finally {
        try { $db->prepare("UPDATE meta SET v='' WHERE k='bk_lock' AND v LIKE ?")->execute([$tok . '|%']); } catch (\Throwable $e) {}
    }
    return $out;
}

/** 저장해 둘 후보(그림 바이트 등 무거운 것 빼고, 최대 11개) */
function mc_bk_cands_store(array $cands) {
    $o = [];
    foreach (array_slice($cands, 0, 11) as $cd) { unset($cd['cover_bytes']); $o[] = $cd; }
    return $o;
}
