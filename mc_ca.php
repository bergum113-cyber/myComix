<?php
/**
 * ★ (2026-12-18 10:41, 펜닐 요청 "연결을 하려면 cacert.pem 이 있어야 하잖아 — 설정 방법·생성, 서버 환경에 따라 자동으로 점검해 알려 주는 게 있어야")
 * HTTPS 인증서(cacert.pem) — 자동 우회 · 점검 · 받기
 *
 * 왜: PHP 를 버전업하면서 php.ini 의 curl.cainfo 가 가리키던 cacert.pem 이 지워지면, 히토미·카카오 책 정보가
 *     'curl 60/77(인증서 확인 실패)' 로 모두 막혔음(서버가 30분씩 쉬기만 함)
 *
 * 1) 자동 우회 — 인증서 오류(60·77)일 때만, 인증서 확인은 그대로 둔 채 다른 인증서 묶음으로 한 번 더
 *    ① myComix 가 받아 둔 src/cacert.pem  ② Windows 인증서 저장소(PHP 8.2+, CURLSSLOPT_NATIVE_CA)
 *    한 번 통하면 이 요청 동안은 처음부터 그 방법으로(매번 실패부터 하지 않게)
 * 2) 점검 — php.ini 위치·curl.cainfo·openssl.cafile(파일이 정말 있는지)·실제 연결 시험(그대로 / 대신 방법)
 * 3) 받기 — curl.se 의 cacert.pem 을 받아 sha256 을 맞춰 본 뒤 src/cacert.pem 으로 저장(관리자만)
 *
 * 인증서 확인을 끄는(VERIFYPEER false) 방법은 쓰지 않음
 */

const MC_CA_URL = 'https://curl.se/ca/cacert.pem';

/** myComix 가 받아 두는 인증서 묶음 */
function mc_ca_own() { return __DIR__ . '/src/cacert.pem'; }
function mc_ca_own_ok() { $f = mc_ca_own(); clearstatcache(true, $f); return is_file($f) && filesize($f) > 10000; }
/** Windows 인증서 저장소를 쓸 수 있는지(Windows + PHP 8.2 이상 curl 상수) */
function mc_ca_win_ok() { return PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA') && defined('CURLOPT_SSL_OPTIONS'); }

/** 대신 쓸 방법들(앞에서부터) — 'own'(src/cacert.pem) · 'win'(Windows 저장소) */
function mc_ca_alts() {
    $a = [];
    if (mc_ca_own_ok()) $a[] = 'own';
    if (mc_ca_win_ok()) $a[] = 'win';
    return $a;
}
function mc_ca_alt_opts($kind) {
    if ($kind === 'own') return [CURLOPT_CAINFO => mc_ca_own()];
    if ($kind === 'win' && mc_ca_win_ok()) return [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA];
    return [];
}
/** 이 요청에서 쓰는 대신 방법('' = php.ini 그대로) */
function mc_ca_mode($set = null) {
    static $m = '';
    if ($set !== null) $m = (string)$set;
    return $m;
}
/** 인증서 오류면 다음 대신 방법으로 — 바꿨으면 true */
function mc_ca_next($eno) {
    if (!in_array((int)$eno, [60, 77], true)) return false; // 60 = 상대 인증서를 못 믿음, 77 = 인증서 묶음 파일 문제
    $alts = mc_ca_alts();
    $cur = mc_ca_mode();
    $i = $cur === '' ? 0 : array_search($cur, $alts, true);
    if ($i === false) return false;
    if ($cur !== '') $i++;
    if (!isset($alts[$i])) return false;
    mc_ca_mode($alts[$i]);
    return true;
}
/**
 * curl_exec 대신 — 인증서 오류면 대신 방법으로 다시. $reset = 다시 하기 전에 받은 내용을 비우는 함수
 * curl_errno·curl_getinfo 는 마지막 실행 결과
 */
function mc_ca_exec($ch, $reset = null) {
    $m = mc_ca_mode();
    // ★ (2026-12-18 10:58 재점검 — 오래 도는 요청(지킴이 등)에서 쓰던 대신 방법이 없어지면(예: src/cacert.pem 이 지워짐) 그 방법에 붙어
    //   php.ini 쪽이 다시 되어도 계속 77 로 실패했음(재현)) → 쓸 수 없게 된 방법이면 처음(php.ini 그대로)부터 다시
    if ($m !== '' && !in_array($m, mc_ca_alts(), true)) { $m = ''; mc_ca_mode(''); }
    if ($m !== '') curl_setopt_array($ch, mc_ca_alt_opts($m));
    $ok = curl_exec($ch);
    while ($ok === false && mc_ca_next(curl_errno($ch))) {
        if (is_callable($reset)) $reset();
        curl_setopt_array($ch, mc_ca_alt_opts(mc_ca_mode()));
        $ok = curl_exec($ch);
    }
    return $ok;
}

/** 시험·받기에 쓸 주소(시험 서버만 환경 변수로 127.0.0.1 https 로 바꿈 — 운영에는 없음) */
function mc_ca_test_base() {
    $t = getenv('MC_CA_TEST_BASE');
    return is_string($t) && preg_match('~^https://127\.0\.0\.1:\d+$~', $t) ? $t : '';
}

/** 한 번 연결해 보기 — $kind: '' 그대로 / 'own' / 'win' → ['ok'=>bool, 'eno'=>int, 'msg'=>string, 'ms'=>int] */
function mc_ca_probe($url, $kind = '') {
    if (!function_exists('curl_init')) return ['ok' => false, 'eno' => -1, 'msg' => 'curl 없음', 'ms' => 0];
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => 10, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_USERAGENT => 'myComix',
    ]);
    if ($kind !== '') curl_setopt_array($ch, mc_ca_alt_opts($kind));
    $t = microtime(true);
    $ok = curl_exec($ch);
    $eno = curl_errno($ch); $msg = curl_error($ch);
    curl_close($ch);
    return ['ok' => $ok !== false, 'eno' => $eno, 'msg' => mb_substr((string)$msg, 0, 200, 'UTF-8'), 'ms' => (int)round((microtime(true) - $t) * 1000)];
}

/** 파일 경로 정보 — ['path'=>, 'exists'=>bool] (빈 값이면 path '') */
function mc_ca_path_info($p) {
    $p = trim((string)$p, " \t\"'");
    if ($p === '') return ['path' => '', 'exists' => false];
    clearstatcache(true, $p);
    return ['path' => $p, 'exists' => is_file($p) && is_readable($p)];
}

/** 인증서 묶음 안의 인증서 수 */
function mc_ca_count($file) {
    $s = @file_get_contents($file, false, null, 0, 4194304);
    return is_string($s) ? substr_count($s, '-----BEGIN CERTIFICATE-----') : 0;
}

/** 점검 — 서버마다 실제로 읽은 값 */
function mc_ca_check($url) {
    $cv = function_exists('curl_version') ? curl_version() : [];
    $own = mc_ca_own();
    $o = [
        'os' => PHP_OS_FAMILY,
        'php' => PHP_VERSION,
        'sapi' => PHP_SAPI,
        'ini' => (string)(php_ini_loaded_file() ?: ''),
        'curl' => function_exists('curl_init'),
        'curl_ver' => (string)($cv['version'] ?? ''),
        'ssl_ver' => (string)($cv['ssl_version'] ?? ''),
        'cainfo' => mc_ca_path_info(ini_get('curl.cainfo')),
        'cafile' => mc_ca_path_info(ini_get('openssl.cafile')),
        'own' => ['path' => str_replace('\\', '/', $own), 'exists' => mc_ca_own_ok(), 'at' => mc_ca_own_ok() ? (int)filemtime($own) : 0, 'n' => mc_ca_own_ok() ? mc_ca_count($own) : 0],
        'win' => mc_ca_win_ok(),
        'url' => $url,
        'test' => [],
        'state' => 'bad', 'via' => '',
    ];
    if (!$o['curl']) { $o['state'] = 'nocurl'; return $o; }
    $r = mc_ca_probe($url);
    $o['test'][] = ['kind' => '', 'r' => $r];
    if ($r['ok']) { $o['state'] = 'ok'; return $o; }
    if (!in_array($r['eno'], [60, 77], true)) { $o['state'] = 'net'; return $o; } // 인증서 문제가 아님(연결 자체가 안 됨)
    foreach (mc_ca_alts() as $k) {
        $r2 = mc_ca_probe($url, $k);
        $o['test'][] = ['kind' => $k, 'r' => $r2];
        if ($r2['ok']) { $o['state'] = 'alt'; $o['via'] = $k; break; }
    }
    return $o;
}

/**
 * 받기 — curl.se 의 cacert.pem 과 .sha256 을 받아 맞춰 본 뒤 src/cacert.pem 으로(원자적으로 바꿈)
 * @return ['ok'=>bool, 'err'=>string, 'n'=>인증서 수, 'via'=>쓴 방법]
 */
function mc_ca_download() {
    if (!function_exists('curl_init')) return ['ok' => false, 'err' => 'nocurl'];
    $base = mc_ca_test_base();
    $url = $base !== '' ? $base . '/cacert.pem' : MC_CA_URL;
    $get = function ($u, $max) {
        $ch = curl_init($u);
        $buf = ''; $big = false;
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => false, CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 30,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_USERAGENT => 'myComix',
            CURLOPT_WRITEFUNCTION => function ($c, $d) use (&$buf, &$big, $max) { $buf .= $d; if (strlen($buf) > $max) { $big = true; return 0; } return strlen($d); },
        ]);
        $ok = mc_ca_exec($ch, function () use (&$buf, &$big) { $buf = ''; $big = false; });
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $eno = curl_errno($ch); $msg = curl_error($ch);
        curl_close($ch);
        if ($ok === false || $big || $code !== 200) return [null, $big ? 'too big' : ($code ? 'HTTP ' . $code : ('curl ' . $eno . ' ' . $msg))];
        return [$buf, ''];
    };
    [$pem, $e1] = $get($url, 2097152);
    if ($pem === null) return ['ok' => false, 'err' => $e1, 'via' => mc_ca_mode()];
    [$sum, $e2] = $get($url . '.sha256', 4096);
    if ($sum === null) return ['ok' => false, 'err' => 'sha256: ' . $e2, 'via' => mc_ca_mode()];
    if (!preg_match('/^([0-9a-f]{64})\b/i', trim($sum), $m) || !hash_equals(strtolower($m[1]), hash('sha256', $pem))) return ['ok' => false, 'err' => 'sha256 불일치', 'via' => mc_ca_mode()];
    $n = substr_count($pem, '-----BEGIN CERTIFICATE-----');
    if ($n < 50 || strpos($pem, '-----END CERTIFICATE-----') === false) return ['ok' => false, 'err' => 'bad file (' . $n . ')', 'via' => mc_ca_mode()];
    $dst = mc_ca_own();
    if (!is_dir(dirname($dst))) @mkdir(dirname($dst), 0755, true);
    $tmp = $dst . '.tmp' . bin2hex(random_bytes(4));
    if (@file_put_contents($tmp, $pem, LOCK_EX) !== strlen($pem)) { @unlink($tmp); return ['ok' => false, 'err' => 'write', 'via' => mc_ca_mode()]; }
    if (!@rename($tmp, $dst)) { @unlink($dst); if (!@rename($tmp, $dst)) { @unlink($tmp); return ['ok' => false, 'err' => 'write', 'via' => mc_ca_mode()]; } } // Windows: 있으면 rename 이 실패할 수 있어 지우고 다시
    return ['ok' => true, 'err' => '', 'n' => $n, 'via' => mc_ca_mode()];
}
