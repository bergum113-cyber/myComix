<?php
/**
 * myComix 서재 — 히토미 작품 정보 가져오기
 * ★ (2026-12-17 11:17, 펜닐 요청 — 시안 2차) 신규
 *
 * - 파일 이름 끝 "(번호)" = 히토미 작품 번호 → 히토미 정보 파일(galleries/번호.js)에서 원제·작가·서클·원작·캐릭터·언어·태그를 읽음
 * - 작가·서클·태그는 서재 용어로(출처 'hitomi'), 원제·원작·캐릭터·언어·종류는 이 파일의 표(series_hm)에만 두고 작품 상세에 보여 줌
 * - 관리자가 [정보 편집]에서 직접 정한 항목(manual 2=작가, 32=서클, 16=태그)은 자동·수동 모두 덮어쓰지 않음
 * - 자동: 서재 화면을 열 때 붙는 자동 확인(library_auto.php)이 새 작품만 몇 개씩 천천히 가져옴(한 번에 최대 20개·25초, 1초 간격)
 *   ★ (2026-12-17 17:23, 펜닐 제보 '자동이 너무 느림') 한 번에 8개 → 20개, 화면을 열어 두면 끝날 때까지 30초마다 이어서(최대 1시간)
 * - ★ (2026-12-17 18:11, 펜닐 요청 '몇만 개') 요청 간격 1초 → 0.5초(1초에 2개) · 관리자 [끝까지 받기]: 화면을 닫아도 서버가 남은 작품을 끝까지
 *   ★ (2026-12-17 19:25, 펜닐 요청 'FileStation 미디어처럼') 요청 하나가 응답을 먼저 보내고 끝까지 돎(FileStation 전체 받기와 같음 — 바퀴마다 시간 제한을 다시 걺, 서재 스캔과 같음).
 *   종전(18:11)의 '4분씩 + 서버가 자기 자신을 다시 부름'은 뺌. 아파치 재시작 등으로 끊기면(살아 있음 표시가 90초 넘게 그대로) 다음에 누가 서재 화면을 열거나 설정 창이 열려 있을 때 이어 감
 * - ★ (2026-12-17 18:48, 펜닐 요청 '자동으로도') '새 작품 자동'이 켜져 있으면 자동 확인이 받을 게 있을 때 끝까지 받기로 시작(library_auto.php)
 *   관리자가 [멈춤]을 누르면(stop) 다시 [시작]할 때까지 자동은 예전처럼 몇 개씩만
 *   연결이 안 되면 30분 쉬고 다시. 작품 쪽수와 히토미 쪽수가 크게 다르면 자동으로 넣지 않고 '확인 필요'로 둠(번호가 다른 작품일 수 있어서)
 * - 서버가 히토미에 접속하지 못해도(차단·인증서 등) 서재·뷰어는 그대로 — 이 기능만 '연결 안 됨'
 * - 주소는 고정(번호만 바뀜), TLS 확인 켜 둠, 받는 크기 2MB 까지
 */
require_once __DIR__ . '/library.php';
require_once __DIR__ . '/mc_ca.php'; // ★ (2026-12-18 10:41) 인증서 오류면 대신 인증서 묶음으로(mc_ca_exec)

const MC_HM_HOSTS = ['https://ltn.gold-usergeneratedcontent.net']; // 2026-12 현재(gallery-dl 1.32.22 와 같음) — ★ (2026-12-17 23:25, 펜닐 확인 '예전 주소는 접속이 안 됨') 예전 주소 ltn.hitomi.la 뺌(이름을 못 찾음 — 실패할 때마다 한 번 더 묻기만 했음)

/** 표 준비(처음 한 번, 트랜잭션 밖에서) — 서재 스키마 번호는 건드리지 않음 */
function mc_hm_ready(PDO $db) {
    static $ok = null;
    if ($ok !== null) return $ok;
    $ok = false;
    try {
        $db->exec('CREATE TABLE IF NOT EXISTS series_hm (
            series_id INTEGER PRIMARY KEY REFERENCES series(id) ON DELETE CASCADE,
            gid INTEGER NOT NULL DEFAULT 0,
            state TEXT NOT NULL DEFAULT \'\',
            data TEXT NOT NULL DEFAULT \'\',
            skip TEXT NOT NULL DEFAULT \'\',
            fetched_at INTEGER NOT NULL DEFAULT 0,
            tries INTEGER NOT NULL DEFAULT 0,
            next_at INTEGER NOT NULL DEFAULT 0,
            err TEXT NOT NULL DEFAULT \'\'
        )');
        $db->exec('CREATE INDEX IF NOT EXISTS ix_hm_state ON series_hm(state, next_at)');
        $ok = true;
    } catch (\Throwable $e) { error_log('[hitomi] ready: ' . $e->getMessage()); }
    return $ok;
}

/** 설정 — on: 히토미 쓰기(기본 켬), auto: 새 작품 자동으로(기본 켬) */
function mc_hm_cfg(PDO $db) {
    $c = json_decode(mc_lib_meta_get($db, 'hm_cfg', ''), true);
    $c = is_array($c) ? $c : [];
    return ['on' => array_key_exists('on', $c) ? !empty($c['on']) : true, 'auto' => array_key_exists('auto', $c) ? !empty($c['auto']) : true];
}

/** 파일 이름 끝의 (번호) — 5~9자리만(제목 끝 "(2019)" 같은 연도는 아님) */
function mc_hm_gid_from_name($filename, $ext = '') {
    $s = (string)$filename;
    if ($ext !== '' && strcasecmp(substr($s, -strlen($ext) - 1), '.' . $ext) === 0) $s = substr($s, 0, -strlen($ext) - 1);
    if (preg_match('/[(（]\s*(\d{5,9})\s*[)）]\s*$/u', $s, $m)) return (int)$m[1];
    return 0;
}

/** 번호나 히토미 주소("…-1234567.html", "/galleries/1234567.html", "#1234567") → 번호 */
function mc_hm_gid_from_input($s) {
    $s = trim((string)$s);
    if (preg_match('/^#?\s*(\d{1,9})$/', $s, $m)) return (int)$m[1];
    if (preg_match('~hitomi\.la/.*?(\d{1,9})\.html~i', $s, $m)) return (int)$m[1];
    return 0;
}

/** 작품의 대표 번호 — 권 순서대로 처음 나오는 번호와 그 권의 쪽수 */
function mc_hm_series_gid(PDO $db, $sid) {
    $st = $db->prepare('SELECT filename, ext, pages FROM volumes WHERE series_id=? AND missing=0 ORDER BY (vol_no IS NULL), vol_no, filename LIMIT 200');
    $st->execute([(int)$sid]);
    $p0 = null;
    foreach ($st->fetchAll() as $v) {
        if ($p0 === null) $p0 = (int)$v['pages'];
        $g = mc_hm_gid_from_name($v['filename'], (string)$v['ext']);
        if ($g > 0) return [$g, (int)$v['pages']];
    }
    return [0, (int)$p0]; // 번호가 없으면 첫 권 쪽수(직접 넣은 번호와 비교용)
}

/** 받기만(저장 없음) — ['ok'=>bool, 'err'=>''|'net'|'ssl'|'gone'|'bad'|'nocurl', 'msg'=>사람이 읽을 원인, 'data'=>정리한 값] */
function mc_hm_fetch($gid) {
    $gid = (int)$gid;
    if ($gid <= 0) return ['ok' => false, 'err' => 'bad', 'msg' => 'id'];
    if (!function_exists('curl_init')) return ['ok' => false, 'err' => 'nocurl', 'msg' => 'curl'];
    $hosts = MC_HM_HOSTS;
    $t = getenv('MC_HM_TEST_BASE'); // 시험 서버용(운영에는 없음 — 서버 환경 변수로만)
    if (is_string($t) && preg_match('~^http://127\.0\.0\.1:\d+$~', $t)) $hosts = [$t];
    $last = ['ok' => false, 'err' => 'net', 'msg' => ''];
    // ★ (2026-12-17 23:18, 펜닐 제보 '제대로 작동 안 함 — 연결 안 돼 쉬는 중(Could not resolve host: ltn.hitomi.la)')
    //   지금 주소가 404(지워진 작품)라고 답해도 예전 주소(ltn.hitomi.la — 이제 이름을 못 찾음)의 '연결 안 됨'이 마지막 결과로 남아 전체가 30분 쉬었고,
    //   그 작품이 대기열 맨 앞에 그대로라 쉬고 나서도 같은 곳에서 또 멈췄음(재현: 7개 받고 멈춤 → 다시 돌려도 0개)
    //   → 어느 주소든 404 면 '지워진 작품', 연결 오류는 첫(지금) 주소의 것을 돌려줌
    $first = null; $gone = null;
    foreach ($hosts as $h) {
        $ch = curl_init($h . '/galleries/' . $gid . '.js');
        $buf = ''; $big = false;
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => false, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => 15,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_HTTPHEADER => ['Referer: https://hitomi.la/reader/' . $gid . '.html', 'Accept: */*'],
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36',
            CURLOPT_ENCODING => '',
            CURLOPT_WRITEFUNCTION => function ($c, $d) use (&$buf, &$big) { $buf .= $d; if (strlen($buf) > 2097152) { $big = true; return 0; } return strlen($d); },
        ]);
        $ok = mc_ca_exec($ch, function () use (&$buf, &$big) { $buf = ''; $big = false; }); // ★ (2026-12-18 10:41) 인증서 오류(60·77)면 myComix cacert.pem → Windows 인증서 저장소로 한 번 더
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $eno = curl_errno($ch); $emsg = curl_error($ch);
        curl_close($ch);
        if ($big) return ['ok' => false, 'err' => 'bad', 'msg' => 'too big'];
        if ($ok === false || $code === 0) {
            $ssl = in_array($eno, [35, 51, 58, 59, 60, 77, 80, 82, 83, 90, 91], true);
            $last = ['ok' => false, 'err' => $ssl ? 'ssl' : 'net', 'msg' => $emsg];
            if (!$first) $first = $last;
            continue; // 다음 주소
        }
        if ($code === 404) { $gone = $last = ['ok' => false, 'err' => 'gone', 'msg' => 'HTTP 404']; if (!$first) $first = $last; continue; }
        if ($code !== 200) { $last = ['ok' => false, 'err' => 'net', 'msg' => 'HTTP ' . $code]; if (!$first) $first = $last; continue; }
        $p = strpos($buf, '{');
        $j = $p === false ? null : json_decode(substr($buf, $p), true);
        // ★ (2026-12-19 09:56, 펜닐 제보 '실패 이유 parse 655') 히토미가 같은 작품을 새 번호로 다시 올리면 옛 번호 주소에 새 번호의 정보를 줌
        //   (확인: #3389415 → id 3972146 '셋째는 병원에서!', #3393626 → id 3396476 — 제목이 그 작품). 종전엔 번호가 다르면 '못 읽음(parse)'으로 버렸음
        //   → 정보가 제대로 읽히면 받음(번호가 다르면 moved 에 새 번호). 쪽수가 크게 다르면 지금처럼 '확인 필요'로 남아 엉뚱한 정보가 들어가는 건 막힘
        if (!is_array($j) || (int)($j['id'] ?? 0) <= 0) return ['ok' => false, 'err' => 'bad', 'msg' => 'parse'];
        $nid = (int)$j['id'];
        return ['ok' => true, 'err' => '', 'msg' => $nid !== $gid ? 'moved ' . $nid : '', 'moved' => $nid !== $gid ? $nid : 0, 'data' => mc_hm_norm($j)];
    }
    return $gone ?: ($first ?: $last);
}

/** 히토미 값 정리 — 이름은 영문 단어 첫 글자만 대문자(gallery-dl 과 같음), 태그 성별은 ♀·♂ */
function mc_hm_norm(array $j) {
    $cap = function ($s) {
        $s = mb_substr(mc_lib_clean(mc_lib_nfc((string)$s)), 0, 60, 'UTF-8');
        $r = preg_replace_callback('/(^|\s)([a-z])/u', function ($m) { return $m[1] . strtoupper($m[2]); }, $s);
        return is_string($r) ? $r : $s;
    };
    $list = function ($k, $f) use ($j, $cap) {
        $o = [];
        foreach ((array)($j[$k] ?? []) as $x) { if (!is_array($x)) continue; $n = $cap($x[$f] ?? ''); if ($n !== '' && !in_array($n, $o, true)) $o[] = $n; if (count($o) >= 50) break; }
        return $o;
    };
    $tags = [];
    foreach ((array)($j['tags'] ?? []) as $x) {
        if (!is_array($x)) continue;
        $n = $cap($x['tag'] ?? '');
        if ($n === '') continue;
        if (!empty($x['female'])) $n .= ' ♀'; elseif (!empty($x['male'])) $n .= ' ♂';
        if (!in_array($n, $tags, true)) $tags[] = $n;
        if (count($tags) >= 50) break;
    }
    $str = function ($v, $max) { $v = mc_lib_clean(mc_lib_nfc((string)$v)); return mb_substr($v, 0, $max, 'UTF-8'); };
    return [
        'id' => (int)$j['id'], 'title' => $str($j['title'] ?? '', 300), 'jtitle' => $str($j['japanese_title'] ?? '', 300),
        'type' => strtolower($str($j['type'] ?? '', 30)), 'lang' => strtolower($str($j['language'] ?? '', 30)),
        'artists' => $list('artists', 'artist'), 'groups' => $list('groups', 'group'), 'parodies' => $list('parodys', 'parody'),
        'characters' => $list('characters', 'character'), 'tags' => $tags, 'pages' => count((array)($j['files'] ?? [])),
        'date' => $str($j['date'] ?? '', 30),
    ];
}

/** 쪽수가 맞는지(모르면 맞다고 봄) — 차이 2쪽 또는 10% 까지 */
function mc_hm_pages_ok($mine, $theirs) {
    $mine = (int)$mine; $theirs = (int)$theirs;
    if ($mine <= 0 || $theirs <= 0) return true;
    return abs($mine - $theirs) <= max(2, (int)ceil($theirs * 0.1));
}

/** 항목 → [용어 종류, 직접 정함 표시 비트, 값 키] (작가·서클·태그만 서재 용어) */
function mc_hm_term_fields() {
    return ['artist' => ['author', 2, 'artists'], 'group' => ['group', 32, 'groups'], 'tag' => ['tag', 16, 'tags']];
}
function mc_hm_all_fields() { return ['jtitle', 'artist', 'group', 'parody', 'character', 'lang', 'tag']; }

/**
 * 적용(트랜잭션 안에서 부름) — $fields 에 든 항목만 넣고, 빠진 항목은 히토미 값을 빼고 skip 으로 기억(자동 다시 가져오기도 넣지 않음). 직접 정한 항목은 건드리지 않음
 */
function mc_hm_apply(PDO $db, $sid, array $data, array $fields, $state = 'ok') {
    $sid = (int)$sid;
    $st = $db->prepare('SELECT manual FROM series WHERE id=?');
    $st->execute([$sid]);
    $man = $st->fetchColumn();
    $st->closeCursor();
    if ($man === false) return false;
    $man = (int)$man;
    $fields = array_values(array_intersect(mc_hm_all_fields(), $fields));
    $del = $db->prepare("DELETE FROM series_terms WHERE series_id=? AND source='hitomi' AND term_id IN (SELECT id FROM terms WHERE kind=?)");
    $ins = $db->prepare("INSERT OR IGNORE INTO series_terms(series_id, term_id, source) VALUES(?,?,'hitomi')");
    foreach (mc_hm_term_fields() as $f => [$kind, $bit, $key]) {
        if ($man & $bit) continue;                 // 직접 정한 항목
        $del->execute([$sid, $kind]);              // 히토미에서 넣었던 값만 뗌(직접·파일 이름에서 붙은 값은 그대로)
        if (!in_array($f, $fields, true)) continue; // 뺀 항목 = 히토미 값 없이(작품 화면에서도 안 보임)
        foreach ((array)($data[$key] ?? []) as $n) { $tid = mc_lib_term_id($db, $kind, $n); if ($tid) $ins->execute([$sid, $tid]); }
    }
    $skip = array_values(array_diff(mc_hm_all_fields(), $fields));
    $db->prepare('INSERT INTO series_hm(series_id, gid, state, data, skip, fetched_at, tries, next_at, err) VALUES(?,?,?,?,?,?,0,0,\'\')
        ON CONFLICT(series_id) DO UPDATE SET gid=excluded.gid, state=excluded.state, data=excluded.data, skip=excluded.skip, fetched_at=excluded.fetched_at, tries=0, next_at=0, err=\'\'')
        ->execute([$sid, (int)($data['id'] ?? 0), $state, json_encode($data, JSON_UNESCAPED_UNICODE), implode(',', $skip), time()]);
    $db->prepare('UPDATE series SET updated_at=? WHERE id=?')->execute([time(), $sid]);
    return true;
}

/** 작품 상세에 보일 값 — 없으면 null */
function mc_hm_get(PDO $db, $sid) {
    if (!mc_hm_ready($db)) return null;
    $st = $db->prepare('SELECT * FROM series_hm WHERE series_id=?');
    $st->execute([(int)$sid]);
    $r = $st->fetch();
    $st->closeCursor();
    if (!$r) return null;
    $r['data'] = json_decode((string)$r['data'], true) ?: [];
    $r['skip'] = array_filter(explode(',', (string)$r['skip']));
    return $r;
}

/** ★ (2026-12-19 10:28, 펜닐 요청 '확인 필요 427 — 알아서 안전하게') '확인 필요'(쪽수가 크게 달라 넣지 않은 것) 목록 — 받아 둔 정보로 한 번에 보고 고르게. 쪽수 차이가 작은 것부터
 *  각 항목: 작품 이름·내 쪽수·히토미 쪽수·히토미 제목·번호·파일 이름 번호와 같은지 */
function mc_hm_check_list(PDO $db, $off = 0, $lim = 10) {
    $o = ['total' => 0, 'items' => []];
    if (!mc_hm_ready($db)) return $o;
    $rows = $db->query("SELECT h.series_id, h.gid, h.data, s.name FROM series_hm h JOIN series s ON s.id=h.series_id WHERE h.state='check'")->fetchAll();
    $it = [];
    foreach ($rows as $r) {
        $d = json_decode((string)$r['data'], true) ?: [];
        [$fg, $mine] = mc_hm_series_gid($db, (int)$r['series_id']);
        $th = (int)($d['pages'] ?? 0);
        $it[] = ['sid' => (int)$r['series_id'], 'name' => (string)$r['name'], 'mine' => (int)$mine, 'theirs' => $th, 'title' => (string)($d['title'] ?? ''),
            'gid' => (int)($d['id'] ?? $r['gid']), 'fgid' => (int)$fg, 'diff' => abs((int)$mine - $th)];
    }
    usort($it, function ($a, $b) { return $a['diff'] === $b['diff'] ? $a['sid'] - $b['sid'] : $a['diff'] - $b['diff']; });
    $o['total'] = count($it);
    $o['items'] = array_slice($it, max(0, (int)$off), max(1, (int)$lim));
    return $o;
}

/** 언어 표시 이름 */
function mc_hm_lang_label($l) {
    $map = ['korean' => 'lib_hm_lang_ko', 'japanese' => 'lib_hm_lang_ja', 'english' => 'lib_hm_lang_en', 'chinese' => 'lib_hm_lang_zh'];
    $l = strtolower((string)$l);
    return isset($map[$l]) ? __($map[$l]) : ($l === '' ? '' : ucfirst($l));
}

/** 진행 상황 숫자 */
function mc_hm_stats(PDO $db) {
    $o = ['wait' => 0, 'ok' => 0, 'today' => 0, 'noid' => 0, 'fail' => 0, 'gone' => 0, 'check' => 0];
    if (!mc_hm_ready($db)) return $o;
    foreach ($db->query('SELECT state, COUNT(*) AS n FROM series_hm GROUP BY state')->fetchAll() as $r) if (isset($o[$r['state']])) $o[$r['state']] = (int)$r['n'];
    $st = $db->prepare("SELECT COUNT(*) FROM series_hm WHERE state='ok' AND fetched_at>=?");
    $st->execute([strtotime('today')]);
    $o['today'] = (int)$st->fetchColumn();
    // 아직 대기열에 안 들어간 새 작품도 '대기'로 셈(자동이 켜져 있을 때만 들어감)
    $o['new'] = (int)$db->query('SELECT COUNT(*) FROM series s LEFT JOIN series_hm h ON h.series_id=s.id WHERE h.series_id IS NULL')->fetchColumn();
    $o['net'] = (int)mc_lib_meta_get($db, 'hm_net_fail', '0');
    $o['net_msg'] = mc_lib_meta_get($db, 'hm_net_msg', '');
    $o['last_ok'] = (int)mc_lib_meta_get($db, 'hm_last_ok', '0');
    // ★ (2026-12-19 01:46, 펜닐 요청 — 이미지 2(FileStation) 방식) 서버 지킴이(library.php mc_lib_watch)가 마지막으로 확인한 때 — 할 일이 없어도 간격마다 바뀜
    $o['watch_chk'] = (int)mc_lib_meta_get($db, 'auto_watch_chk', '0');
    $o['watch_min'] = function_exists('mc_lib_watch_gap') ? max(1, (int)round(mc_lib_watch_gap() / 60)) : 10;
    return $o;
}

/** ★ (2026-12-19 09:52, 펜닐 요청 '실패 로그 나오게') 실패 이유 — 이유별 개수 + 최근에 실패한 작품 $n 개(이름·번호·이유·몇 번째·실패한 때·다음 다시 시도)
 *  이유(err 칸): 'HTTP 403' 등 = 히토미가 정상 응답을 안 줌 · 'parse' = 응답을 못 읽음 · 'too big' = 응답이 너무 큼 · 'id' = 번호가 이상함 · 작품 없음(404)은 state='gone' */
function mc_hm_fail_info(PDO $db, $n = 15) {
    $o = ['by' => [], 'recent' => []];
    if (!mc_hm_ready($db)) return $o;
    foreach ($db->query("SELECT CASE WHEN state='gone' THEN 'HTTP 404' WHEN err='' THEN '?' ELSE err END AS e, COUNT(*) AS c FROM series_hm WHERE state IN ('fail','gone') GROUP BY e ORDER BY c DESC LIMIT 12")->fetchAll() as $r) $o['by'][] = ['e' => (string)$r['e'], 'n' => (int)$r['c']];
    $q = $db->query("SELECT h.series_id, h.gid, h.state, h.err, h.tries, h.next_at, h.fetched_at, s.name FROM series_hm h JOIN series s ON s.id=h.series_id WHERE h.state IN ('fail','gone') ORDER BY CASE WHEN h.state='gone' THEN h.fetched_at ELSE h.next_at - MIN(604800, 3600 * (1 << MIN(7, h.tries))) END DESC LIMIT " . max(1, (int)$n));
    foreach ($q->fetchAll() as $r) {
        $t = (int)$r['tries'];
        $at = $r['state'] === 'gone' ? (int)$r['fetched_at'] : (int)$r['next_at'] - min(604800, 3600 * (2 ** min(7, $t))); // 실패한 때 = 다음 시도 - 기다린 시간
        $o['recent'][] = ['sid' => (int)$r['series_id'], 'gid' => (int)$r['gid'], 'name' => (string)$r['name'], 'e' => $r['state'] === 'gone' ? 'HTTP 404' : ((string)$r['err'] !== '' ? (string)$r['err'] : '?'),
            'tries' => $t, 'at' => $at, 'next' => $r['state'] === 'gone' ? 0 : (int)$r['next_at']];
    }
    return $o;
}

/** 자동으로 할 일이 있는지(가볍게 — 없으면 5분 동안 다시 안 봄) */
function mc_hm_due(PDO $db) {
    try {
        $c = mc_hm_cfg($db);
        if (!$c['on']) return false;
        $now = time();
        if ($now - (int)mc_lib_meta_get($db, 'hm_net_fail', '0') < 1800) return false;
        // ★ (2026-12-17 18:11) 끝까지 받기 — 도는 중이면 맡겨 두고, 끊겨 있으면 이어 가게
        $b = mc_hm_bulk_get($db);
        if ($b['on']) return !$b['live'] && $now - (int)substr(mc_lib_meta_get($db, 'hm_lock', ''), 17) >= 90;
        if ((int)mc_lib_meta_get($db, 'hm_idle_until', '0') > $now) return false;
        if ($now - (int)substr(mc_lib_meta_get($db, 'hm_lock', ''), 17) < 90) return false; // 누가 하는 중
        if (!mc_hm_ready($db)) return false;
        $st = $db->prepare("SELECT 1 FROM series_hm WHERE state IN ('wait','fail') AND next_at<=? LIMIT 1");
        $st->execute([$now]);
        $has = (bool)$st->fetchColumn();
        if (!$has && $c['auto']) $has = (bool)$db->query('SELECT 1 FROM series s LEFT JOIN series_hm h ON h.series_id=s.id WHERE h.series_id IS NULL LIMIT 1')->fetchColumn();
        if (!$has && $c['auto']) { $st = $db->prepare("SELECT 1 FROM series_hm WHERE state='noid' AND fetched_at<? LIMIT 1"); $st->execute([$now - 259200]); $has = (bool)$st->fetchColumn(); }
        if (!$has) mc_lib_meta_set($db, 'hm_idle_until', (string)($now + 300));
        return $has;
    } catch (\Throwable $e) { error_log('[hitomi] due: ' . $e->getMessage()); return false; }
}

/** 대기열 채우기 — 새 작품(표에 없는 것)·번호 없던 작품(3일마다 다시 봄) */
function mc_hm_enqueue(PDO $db, $max = 300) {
    $now = time();
    $ids = $db->query('SELECT s.id FROM series s LEFT JOIN series_hm h ON h.series_id=s.id WHERE h.series_id IS NULL ORDER BY s.id DESC LIMIT ' . (int)$max)->fetchAll(PDO::FETCH_COLUMN);
    $st = $db->prepare("SELECT series_id FROM series_hm WHERE state='noid' AND fetched_at<? LIMIT " . (int)$max);
    $st->execute([$now - 259200]);
    $ids = array_merge($ids, $st->fetchAll(PDO::FETCH_COLUMN));
    if (!$ids) return 0;
    $up = $db->prepare("INSERT INTO series_hm(series_id, gid, state, fetched_at, next_at) VALUES(?,?,?,?,0)
        ON CONFLICT(series_id) DO UPDATE SET gid=excluded.gid, state=excluded.state, fetched_at=excluded.fetched_at, next_at=0");
    mc_lib_begin_write($db);
    foreach ($ids as $sid) {
        [$g] = mc_hm_series_gid($db, (int)$sid);
        $up->execute([(int)$sid, $g, $g > 0 ? 'wait' : 'noid', $now]);
    }
    $db->commit();
    return count($ids);
}

/**
 * 자동 한 차례(서버에서) — 동시에 하나만. 연결 안 되면 30분 쉼
 * @return array ['done'=>가져온 수, 'left'=>남은 대기 수(대략)]
 */
function mc_hm_auto_step(PDO $db, $maxN = 20, $budget = 25, $enq = false) { // ★ (2026-12-17 17:23) 8 → 20 · ★ (18:11) $enq = 자동이 꺼져 있어도 대기열 채움(끝까지 받기)
    static $last = 0.0; // ★ (2026-12-17 18:11) 마지막 요청 시각 — 이어 부를 때도 0.5초 간격 유지
    $out = ['done' => 0, 'left' => 0, 'tried' => 0];
    $c = mc_hm_cfg($db);
    if (!$c['on'] || !mc_hm_ready($db)) return $out;
    $now = time();
    if ($now - (int)mc_lib_meta_get($db, 'hm_net_fail', '0') < 1800) return $out;
    // 잠금(90초 안에 갱신된 잠금이 있으면 다른 요청이 하는 중)
    $tok = bin2hex(random_bytes(8));
    $st = $db->prepare("INSERT INTO meta(k, v) VALUES('hm_lock', ?) ON CONFLICT(k) DO UPDATE SET v=excluded.v WHERE CAST(substr(meta.v, 18) AS INTEGER) < ?");
    $st->execute([$tok . '|' . $now, $now - 90]);
    if (mc_lib_meta_get($db, 'hm_lock', '') !== $tok . '|' . $now) { $out['busy'] = true; return $out; } // ★ (2026-12-17 23:29 재점검) 바쁨 — 'left 0' 만 돌려주면 끝까지 받기가 '다 받음'으로 알고 꺼졌음
    $t0 = microtime(true);
    $netSeq = (int)mc_lib_meta_get($db, 'hm_net_seq', '0'); // ★ (2026-12-17 23:18) 연달아 연결 실패한 수
    try {
        if ($c['auto'] || $enq) mc_hm_enqueue($db);
        $q = $db->prepare("SELECT h.series_id, h.gid, h.tries, h.skip FROM series_hm h WHERE h.state IN ('wait','fail') AND h.next_at<=? ORDER BY h.next_at, h.series_id DESC LIMIT " . (int)$maxN);
        $q->execute([$now]);
        $rows = $q->fetchAll();
        foreach ($rows as $i => $r) {
            if (microtime(true) - $t0 > $budget) break;
            // ★ (2026-12-17 18:11) 요청 시작 사이 0.5초(1초에 2개 — 히토미에 몰리지 않게, 전에는 1초)
            $w = 0.5 - (microtime(true) - $last);
            if ($w > 0) usleep((int)($w * 1000000));
            mc_lib_meta_set($db, 'hm_lock', $tok . '|' . time());
            $out['tried']++;
            $sid = (int)$r['series_id'];
            [$g, $pages] = mc_hm_series_gid($db, $sid);
            if ((int)$r['gid'] > 0) $g = (int)$r['gid']; // 대기열에 든 번호(새 작품은 파일 이름 번호, 관리자가 직접 넣어 가져온 작품은 그 번호)를 그대로 — 다시 가져오기 때 번호 없음으로 바뀌지 않게
            if ($g <= 0) { $db->prepare("UPDATE series_hm SET state='noid', gid=0, fetched_at=? WHERE series_id=?")->execute([time(), $sid]); continue; }
            $last = microtime(true);
            $f = mc_hm_fetch($g);
            if (!in_array($f['err'], ['net', 'ssl', 'nocurl'], true) && $netSeq > 0) { $netSeq = 0; mc_lib_meta_set($db, 'hm_net_seq', '0'); } // ★ (2026-12-17 23:18) 닿았으면 연달아 실패 수를 0 으로
            if ($f['ok']) {
                $skip = array_filter(explode(',', (string)$r['skip']));
                $fields = array_values(array_diff(mc_hm_all_fields(), $skip));
                if (!mc_hm_pages_ok($pages, $f['data']['pages'])) {
                    // 쪽수가 크게 다름 → 넣지 않고 '확인 필요'(값만 보관, 관리자가 작품 화면에서 보고 적용)
                    $db->prepare("UPDATE series_hm SET gid=?, state='check', data=?, fetched_at=?, err='pages' WHERE series_id=?")->execute([$g, json_encode($f['data'], JSON_UNESCAPED_UNICODE), time(), $sid]);
                    continue;
                }
                mc_lib_begin_write($db);
                mc_hm_apply($db, $sid, $f['data'], $fields);
                $db->commit();
                mc_lib_meta_set($db, 'hm_last_ok', (string)time());
                $out['done']++;
            } elseif ($f['err'] === 'gone') {
                $db->prepare("UPDATE series_hm SET gid=?, state='gone', fetched_at=?, err='404' WHERE series_id=?")->execute([$g, time(), $sid]);
            } elseif (in_array($f['err'], ['net', 'ssl', 'nocurl'], true)) {
                // 서버가 히토미에 닿지 못함 — 작품 탓이 아니므로 횟수는 그대로
                // ★ (2026-12-17 23:18) 한 번에 전체 30분 쉬기 → FileStation 전체 받기처럼: 이 작품은 10분 뒤로 미루고(쉰 뒤 같은 작품에서 또 멈추지 않게) 10초 쉬고 다음 작품,
                //   3번 연달아 실패할 때만 전체 30분 쉼
                $db->prepare('UPDATE series_hm SET gid=?, next_at=? WHERE series_id=?')->execute([$g, time() + 600, $sid]);
                mc_lib_meta_set($db, 'hm_net_msg', $f['err'] . ($f['msg'] !== '' ? ': ' . mb_substr($f['msg'], 0, 200, 'UTF-8') : ''));
                $netSeq++;
                mc_lib_meta_set($db, 'hm_net_seq', (string)$netSeq);
                if ($netSeq >= 3 || $f['err'] === 'nocurl') { mc_lib_meta_set($db, 'hm_net_fail', (string)time()); mc_lib_meta_set($db, 'hm_net_seq', '0'); break; }
                sleep(10);
                continue;
            } else {
                $tries = (int)$r['tries'] + 1;
                $db->prepare("UPDATE series_hm SET gid=?, state='fail', tries=?, next_at=?, err=? WHERE series_id=?")->execute([$g, $tries, time() + min(604800, 3600 * (2 ** min(7, $tries))), mb_substr($f['msg'], 0, 100, 'UTF-8'), $sid]);
            }
        }
        $st = $db->prepare("SELECT COUNT(*) FROM series_hm WHERE state IN ('wait','fail') AND next_at<=?");
        $st->execute([time()]);
        $out['left'] = (int)$st->fetchColumn();
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('[hitomi] step: ' . $e->getMessage());
    } finally {
        try { $db->prepare("UPDATE meta SET v='' WHERE k='hm_lock' AND v LIKE ?")->execute([$tok . '|%']); } catch (\Throwable $e) {}
    }
    return $out;
}

/**
 * ★ (2026-12-17 18:11, 펜닐 요청 '몇만 개') 끝까지 받기 — 관리자가 켜면 남은 작품을 다 받을 때까지 서버가 이어서
 * meta hm_bulk = {"on":bool,"at":시작,"n":이번에 가져온 수,"end":끝난 시각} · hm_bulk_live = "토큰|마지막 신호"(90초 안이면 도는 중)
 */
function mc_hm_bulk_get(PDO $db) {
    $b = json_decode(mc_lib_meta_get($db, 'hm_bulk', ''), true);
    $b = is_array($b) ? $b : [];
    $o = ['on' => !empty($b['on']), 'at' => (int)($b['at'] ?? 0), 'n' => (int)($b['n'] ?? 0), 'end' => (int)($b['end'] ?? 0), 'stop' => !empty($b['stop'])];
    $o['live'] = time() - (int)substr(mc_lib_meta_get($db, 'hm_bulk_live', ''), 33) < 90;
    return $o;
}
function mc_hm_bulk_set(PDO $db, array $b) {
    mc_lib_meta_set($db, 'hm_bulk', json_encode(['on' => !empty($b['on']), 'at' => (int)($b['at'] ?? 0), 'n' => (int)($b['n'] ?? 0), 'end' => (int)($b['end'] ?? 0), 'stop' => !empty($b['stop'])]));
}
/** 켜기(이미 켜져 있으면 숫자는 그대로) / 끄기 — $manual = 관리자가 누름(멈춤이면 자동이 다시 켜지 않게 stop, 시작이면 stop 풂) */
function mc_hm_bulk_on(PDO $db, $on, $manual = false) {
    $b = mc_hm_bulk_get($db);
    if ($on && !$b['on']) $b = ['on' => true, 'at' => time(), 'n' => 0, 'end' => 0, 'stop' => false];
    elseif (!$on && $b['on']) { $b['on'] = false; $b['end'] = time(); }
    if ($manual) $b['stop'] = !$on;
    mc_hm_bulk_set($db, $b);
    if ($on) { mc_lib_meta_set($db, 'hm_net_fail', '0'); mc_lib_meta_set($db, 'hm_idle_until', '0'); }
}

/**
 * 끝까지 돌기(다 받음·멈춤·연결 안 됨까지) — 동시에 하나만. 응답을 먼저 보낸 뒤 부름
 */
function mc_hm_bulk_run(PDO $db) {
    @set_time_limit(120);
    $now = time();
    if (!mc_hm_bulk_get($db)['on']) return false;
    $tok = bin2hex(random_bytes(16));
    $st = $db->prepare("INSERT INTO meta(k, v) VALUES('hm_bulk_live', ?) ON CONFLICT(k) DO UPDATE SET v=excluded.v WHERE CAST(substr(meta.v, 34) AS INTEGER) < ?");
    $st->execute([$tok . '|' . $now, $now - 90]);
    if (mc_lib_meta_get($db, 'hm_bulk_live', '') !== $tok . '|' . $now) return false; // 다른 요청이 도는 중
    $more = true;
    try {
        while (true) {
            @set_time_limit(120); // 바퀴마다 다시(한 바퀴는 10초 안팎 — 서재 스캔과 같은 방식)
            $b = mc_hm_bulk_get($db);
            $c = mc_hm_cfg($db);
            if (!$b['on'] || !$c['on']) { $more = false; if ($b['on']) mc_hm_bulk_on($db, false); break; }
            if (function_exists('mc_lib_opc_hold') && mc_lib_opc_hold()) break; // ★ (2026-12-22 22:27) OPcache 초기화를 붙잡고 있으면 비켜 줌 — 켜진 채로 끝나 다음 화면 열기에서 남은 것부터 이어 감
            if (time() - (int)mc_lib_meta_get($db, 'hm_net_fail', '0') < 1800) { $more = false; break; } // 연결 안 됨 — 켜진 채로 30분 쉼(그 뒤 화면을 열면 이어 감)
            mc_lib_meta_set($db, 'hm_bulk_live', $tok . '|' . time());
            $r = mc_hm_auto_step($db, 200, 10, true); // 10초씩(진행 숫자·멈춤이 빨리 반영되게)
            if (!empty($r['busy'])) { sleep(3); continue; } // ★ (2026-12-17 23:29 재점검) 다른 요청(일반 자동)이 받는 중 — 기다렸다 다시(재현: 그때 [시작]하면 바로 꺼지고 0개)
            if ($r['done'] > 0) { $b = mc_hm_bulk_get($db); $b['n'] += $r['done']; mc_hm_bulk_set($db, $b); }
            if ($r['left'] === 0 && !$db->query('SELECT 1 FROM series s LEFT JOIN series_hm h ON h.series_id=s.id WHERE h.series_id IS NULL LIMIT 1')->fetchColumn()) {
                mc_hm_bulk_on($db, false); $more = false; break; // 다 받음
            }
            if ($r['tried'] === 0) sleep(3); // 다른 요청이 잠금을 잡고 있음 — 잠깐 기다림
        }
    } catch (\Throwable $e) {
        error_log('[hitomi] bulk: ' . $e->getMessage());
    } finally {
        try { $db->prepare("UPDATE meta SET v='' WHERE k='hm_bulk_live' AND v LIKE ?")->execute([$tok . '|%']); } catch (\Throwable $e) {}
    }
    return $more;
}
