/*
 * ★ (2026-11-12 21:19, 펜닐 요청 — fix131) 목록 보기 정보 줄 — 즐겨찾기·북마크·파일 목록의 '목록 보기'에서 제목 아래에
 *   1줄: 작가·그룹(서클)  2줄: 태그 · 쪽수   (서재 작품 정보 — library_info.php 가 읽기만 해서 돌려줌)
 *   - 대상: data-mcli="폴더번호|/경로" 가 붙은 항목(즐겨찾기·북마크는 PHP 가, 파일 목록 카드는 library_index_inject.php 가 붙임)
 *   - 목록 보기일 때만 받아 옴(그리드 보기는 받지도 보이지도 않음 — 그리드 모양 그대로). 보기를 바꾸면 그때 받아 옴
 *   - 서재에 정보가 없는 파일은 줄이 생기지 않음(예전 모양). 글자는 textContent 로만 넣음
 * ★ (2026-11-12 23:14, 펜닐 요청 — fix132) 파일 목록(목록 보기)은 배지 줄 아래에(제목 칸 안이라 배지 위에 끼고 2줄 자르기에 걸렸음), 글자를 조금 크게(제목보다 작게),
 *   회색으로(파일 목록 링크 글자색 규칙이 더 강해 검정·방문색으로 보였음). 쪽수는 배지(12p)에 이미 있어 파일 목록에서는 뺌. 즐겨찾기·북마크는 그대로
 * ★ (2026-11-13 00:15, 펜닐 요청 — fix133) 모양을 '작가 [칩] [칩]'처럼 종류별 줄로(작품 상세 정보 표와 같은 말·같은 칩 색 — 작가 파랑·그룹 초록·장르 빨강·태그 회색).
 *   글자는 제목보다 작게(12px). 파일 목록은 배지 줄과 같은 곳에서 시작(제목 앞 아이콘 폭만큼 들여씀 — index.php 배지 줄과 같은 --mc-ci-w).
 *   칩은 누를 수 없는 표시(카드 전체가 링크라 그 안에 링크를 둘 수 없음). 즐겨찾기·북마크는 쪽수를 마지막 줄 끝에 흐리게
 * ★ (2026-11-18 17:30, 펜닐 요청 — fix212) 그리드 보기에도 작가 이름 한 줄(.mc-li-ga — 제목 아래 회색, 누를 수 없음). 그래서 그리드 보기에서도 받아 옴(예전: 목록 보기일 때만).
 *   목록 줄(.mc-li)과 그리드 줄(.mc-li-ga)을 한 번에 넣어 두고 보기에 따라 CSS 로만 보이고 숨김(보기를 바꿔도 다시 받지 않음). 서재(browse.php)는 이 스크립트를 쓰지 않음(작가 칩이 따로 있음)
 * ★ (2026-12-17 20:35, 펜닐 제보 '북마크 그리드에 작가가 안 나오는 것이 많고 목록은 작가만') 한 번에 300개만 묻는데 301번째부터도 '받음' 표시를 먼저 붙여
 *   다시 묻지 않았음(재현: 항목 301·350·700개 → 300개만 붙음) → 300개를 채우면 나머지는 표시하지 않고 다음 차례에. 목록 줄에 언어(히토미에서 가져온 것) 더함
 * ★ (2026-12-17 20:42, 펜닐 요청 '목록은 작가·그룹·태그·언어 · 태그 줄이 안 맞음 — 세로줄이 맞게') 장르 줄 뺌. 줄들을 한 상자(.mc-li-w — 라벨 칸 | 값 칸 격자)에 넣어
 *   칩이 둘째 줄로 넘어가도 첫 칩과 같은 세로줄에서 시작하고(전: 라벨 밑에서 시작), 라벨 길이가 달라도(영어 Author·Language) 모든 줄의 값이 같은 세로줄에서 시작
 * ★ (2026-12-17 22:12, 펜닐 요청 '태그가 공간을 많이 먹음') 태그 — PC·태블릿·폰 가로 8개, 폰 세로(576px 이하) 4개 + '+N'(칩은 모두 넣고 CSS 로만 숨김)
 * ★ (2026-12-17 22:56, 펜닐 요청 — 시안 확인) 목록 보기에서 작가·그룹·태그 칩을 누르면 서재(browse.php)에서 그 조건으로 거르기, [+N](점선)을 누르면 그 자리에서 나머지 태그 펼침.
 *   칩·[+N] 은 뷰어 링크 안에 있어 누를 때만 링크로 가는 것을 막음(문서 맨 앞 잡기 단계). 언어 칩·그 밖의 곳은 종전처럼 뷰어. 그리드 줄(.mc-li-ga)은 그대로
 */
(function () {
    'use strict';
    if (window.mcListInfo) return;
    var T = window.mcLiT || { pages: '%d' };
    try {
        var st = document.createElement('style');
        st.textContent =
            // ★ (2026-12-18 16:04) 태그 ♀·♂ 그림 — library.php mc_lib_tag_sx_css 와 같음
            '.mc-sx{display:inline-block;width:.8em;height:.8em;margin-left:.22em;vertical-align:-.06em;background-color:currentColor;opacity:.75;-webkit-mask:var(--mc-sx) center/contain no-repeat;mask:var(--mc-sx) center/contain no-repeat}' +
            '.mc-sx-f{--mc-sx:url("data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 16 16%27 fill=%27none%27 stroke=%27%23000%27 stroke-width=%271.9%27 stroke-linecap=%27round%27%3E%3Ccircle cx=%278%27 cy=%275.6%27 r=%274.1%27/%3E%3Cpath d=%27M8 9.7V15.2M5.3 12.6h5.4%27/%3E%3C/svg%3E")}' +
            '.mc-sx-m{--mc-sx:url("data:image/svg+xml,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 viewBox=%270 0 16 16%27 fill=%27none%27 stroke=%27%23000%27 stroke-width=%271.9%27 stroke-linecap=%27round%27 stroke-linejoin=%27round%27%3E%3Ccircle cx=%276.3%27 cy=%279.7%27 r=%274.1%27/%3E%3Cpath d=%27M9.3 6.7L14.5 1.5M10.2 1.5h4.3v4.3%27/%3E%3C/svg%3E")}' +
            '.mc-li-w{display:none}' +
            '.fav-list .mc-li-w,.bm-list .mc-li-w,html.mc-list-view .grid .mc-li-w{display:grid;grid-template-columns:max-content minmax(0,1fr);align-items:start;gap:3px 6px;margin-top:3px;text-align:left;font-weight:400;line-height:1.3;white-space:normal;min-width:0}' +
            '.mc-li{display:contents}' + // 줄 = 라벨 칸 + 값 칸(상자 격자의 한 줄)
            '.mc-li-v{display:flex;flex-wrap:wrap;align-items:center;gap:3px 4px;min-width:0}' +
            // 칩 모양 규칙(.mc-li×3 .mc-li-c×3 — display:inline-block)보다 강하게
            '.mc-li-vt>.mc-li-more{display:none}' + // ★ (2026-12-18 13:59, 펜닐 요청) 개수(8개·폰 세로 4개) → 한 줄에 들어가는 만큼 + [+N] — 보이고 숨김·숫자는 js/mc-tagclamp.js
            // ★ (2026-12-17 22:56) 누르는 칩(서재 거르기) · [+N] 펼치기 단추(점선)
            '.mc-li.mc-li.mc-li .mc-li-c.mc-li-c.mc-li-c[data-href]{cursor:pointer}.mc-li.mc-li.mc-li .mc-li-c.mc-li-c.mc-li-c[data-href]:hover{filter:brightness(.93);text-decoration:none !important}' + // ★ (2026-12-17 23:03, 펜닐 요청) 밑줄 없음 — 서재·작품 상세 칩처럼 살짝 어두워지기만
            '.mc-li.mc-li.mc-li .mc-li-more.mc-li-more.mc-li-more{cursor:pointer;line-height:1.4;padding:0 6px;border:1px dashed #b9bec6;border-radius:4px;margin:0;color:#666 !important}' +
            'html.dark-mode .mc-li.mc-li.mc-li .mc-li-more.mc-li-more.mc-li-more,[data-theme="dark"] .mc-li.mc-li.mc-li .mc-li-more.mc-li-more.mc-li-more{border-color:#555;color:#bbb !important}' +
            // ★ (2026-12-17 23:37) 어두운 화면 — 어둡게(.93)는 어두운 칩에서 거의 차이가 없었음(밝기 차 5.0~5.6, 밝은 화면 14.5) → 밝게 + 테두리 밝게(작품 상세와 같게)
            'html.dark-mode .mc-li.mc-li.mc-li .mc-li-c.mc-li-c.mc-li-c[data-href]:hover,[data-theme="dark"] .mc-li.mc-li.mc-li .mc-li-c.mc-li-c.mc-li-c[data-href]:hover,html.dark-mode .mc-li.mc-li.mc-li .mc-li-more.mc-li-more.mc-li-more:hover,[data-theme="dark"] .mc-li.mc-li.mc-li .mc-li-more.mc-li-more.mc-li-more:hover{filter:brightness(1.45);box-shadow:0 0 0 1px rgba(255,255,255,.5)}' +
            // 글자색은 파일 목록 링크 규칙(index.php a[href*=viewer] … :not(.badge) — !important)보다 강하게(클래스를 겹쳐 씀)
            '.mc-li.mc-li.mc-li .mc-li-l.mc-li-l.mc-li-l{font-size:12px;line-height:18.8px;color:#6c757d !important;margin-right:2px;white-space:nowrap;text-shadow:none}' + // 줄 높이 = 칩 높이(12px × 1.4 + 테두리 2px) — 라벨이 첫 칩 줄 가운데에
            '.mc-li.mc-li.mc-li .mc-li-c.mc-li-c.mc-li-c{display:inline-block;font-size:12px;line-height:1.4;padding:0 6px;border-radius:4px;border:1px solid #d3d6db;background:#f1f2f4;color:#444 !important;max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;text-shadow:none}' +
            '.mc-li.mc-li.mc-li .mc-li-a.mc-li-a.mc-li-a{background:#eef4ff;border-color:#bcd0f5;color:#1a56c4 !important}' +
            '.mc-li.mc-li.mc-li .mc-li-g.mc-li-g.mc-li-g{background:#eefaf1;border-color:#b5e0c2;color:#1e7a3c !important}' +
            '.mc-li.mc-li.mc-li .mc-li-n.mc-li-n.mc-li-n{background:#fdf0ee;border-color:#efc3bc;color:#b23121 !important}' +
            'html.dark-mode .mc-li.mc-li.mc-li .mc-li-l.mc-li-l.mc-li-l,[data-theme="dark"] .mc-li.mc-li.mc-li .mc-li-l.mc-li-l.mc-li-l{color:#adb5bd !important}' +
            'html.dark-mode .mc-li.mc-li.mc-li .mc-li-c.mc-li-c.mc-li-c,[data-theme="dark"] .mc-li.mc-li.mc-li .mc-li-c.mc-li-c.mc-li-c{background:#26292d;border-color:#454a50;color:#ddd !important}' +
            'html.dark-mode .mc-li.mc-li.mc-li .mc-li-a.mc-li-a.mc-li-a,[data-theme="dark"] .mc-li.mc-li.mc-li .mc-li-a.mc-li-a.mc-li-a{background:#1a2a45;border-color:#34507f;color:#9ec1ff !important}' +
            'html.dark-mode .mc-li.mc-li.mc-li .mc-li-g.mc-li-g.mc-li-g,[data-theme="dark"] .mc-li.mc-li.mc-li .mc-li-g.mc-li-g.mc-li-g{background:#17331f;border-color:#2f6b40;color:#9be3b0 !important}' +
            'html.dark-mode .mc-li.mc-li.mc-li .mc-li-n.mc-li-n.mc-li-n,[data-theme="dark"] .mc-li.mc-li.mc-li .mc-li-n.mc-li-n.mc-li-n{background:#3c1f1c;border-color:#6e3a33;color:#ffb4a8 !important}' +
            // ★ (2026-12-17 20:35) 언어 — 작품 상세(series.php .chip-lang)와 같은 색
            '.mc-li.mc-li.mc-li .mc-li-lg.mc-li-lg.mc-li-lg{background:#eef2ff;border-color:#c5cae9;color:#3949ab !important}' +
            'html.dark-mode .mc-li.mc-li.mc-li .mc-li-lg.mc-li-lg.mc-li-lg,[data-theme="dark"] .mc-li.mc-li.mc-li .mc-li-lg.mc-li-lg.mc-li-lg{background:#1f2547;border-color:#3a4380;color:#b3bcff !important}' +
            '.fav-list .mc-li.mc-li.mc-li .mc-li-l.mc-li-l.mc-li-l{color:#d9c2a3 !important;text-shadow:0 1px 2px rgba(0,0,0,.8)}' + // 즐겨찾기 책장(어두운 나무) 위
            '.mc-li-p{margin-left:2px}' +
            // 파일 목록: 카드 격자의 셋째 줄(제목·배지 아래), 시작은 배지 줄과 같게
            '.mc-li-box{display:none}html.mc-list-view .grid .card>.mc-li-box{display:block;grid-column:2;grid-row:3;min-width:0;margin-top:1px}' +
            'html.mc-list-view .grid .card:has(> .card-body > .mc-ci:first-child)>.mc-li-box{padding-left:var(--mc-ci-w,0px)}' +
            // fix212 그리드: 제목 아래 작가 이름 한 줄(넘치면 …)
            '.mc-li-ga{display:none}' +
            // ★ (2026-11-18 23:27, 펜닐 요청 — fix220) 그리드 작가도 서재 그리드(browse.php .sc-t-author)와 같은 파란 칩으로(예전: 회색 글자 한 줄). 폴더 위치 줄은 넣지 않음
            //   클래스를 겹쳐 쓴 것은 파일 목록 링크 글자색 규칙(index.php — 검정 !important)보다 강하게(그 규칙 때문에 예전 회색 글자도 검정으로 나왔음)
            '.fav-grid .mc-li-ga,.bm-grid .mc-li-ga,html:not(.mc-list-view) .grid .card .mc-li-ga{display:flex;flex-wrap:wrap;gap:3px 4px;margin-top:3px;min-width:0;text-align:left;font-weight:400;white-space:normal}' +
            '.mc-li-ga.mc-li-ga.mc-li-ga .mc-li-gc.mc-li-gc.mc-li-gc.mc-li-gc{display:inline-block;max-width:100%;font-size:.72rem;line-height:1.4;padding:1px 6px;border-radius:4px;border:1px solid #bcd0f5;background:#eef4ff;color:#1a56c4 !important;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;text-shadow:none}' +
            // ★ (2026-11-19 00:01, 펜닐 요청 — fix225) 폴더 목록(파일 목록 카드) 그리드: 칩 글자 = 제목과 같은 크기(예전 .72rem 고정이라 제목보다 훨씬 작았음) · 제목처럼 가운데
            'html:not(.mc-list-view) .grid .card .mc-li-ga.mc-li-ga.mc-li-ga{justify-content:center}' +
            'html:not(.mc-list-view) .grid .card .mc-li-ga.mc-li-ga.mc-li-ga .mc-li-gc.mc-li-gc.mc-li-gc.mc-li-gc{font-size:.88em;line-height:1.3;padding:0 .4em}' + // ★ (2026-11-19 00:33, 펜닐 요청 — fix227) 1em·줄 높이 1.4 는 칸이 너무 큼 → 즐겨찾기·북마크처럼 제목의 약 0.88배·줄 높이 1.3·위아래 여백 0
            'html.dark-mode .mc-li-ga.mc-li-ga.mc-li-ga .mc-li-gc.mc-li-gc.mc-li-gc.mc-li-gc,[data-theme="dark"] .mc-li-ga.mc-li-ga.mc-li-ga .mc-li-gc.mc-li-gc.mc-li-gc.mc-li-gc{background:#1a2a45;border-color:#34507f;color:#9ec1ff !important}';
        (document.head || document.documentElement).appendChild(st);
    } catch (e) {}

    function listMode(el) {
        if (el.closest('.fav-list, .bm-list')) return true;
        return document.documentElement.classList.contains('mc-list-view') && !!el.closest('.grid');
    }
    // fix212 그리드 보기(즐겨찾기·북마크 격자, 파일 목록 격자)도 받을 대상
    function gridMode(el) { return !!el.closest('.fav-grid, .bm-grid') || (!document.documentElement.classList.contains('mc-list-view') && !!el.closest('.grid')); }
    function span(cls, text) { var s = document.createElement('span'); s.className = cls; s.textContent = text; return s; }
    // 한 줄 = 종류 이름(라벨 칸) + 칩들(값 칸 .mc-li-v) — 값 칸을 돌려줌(쪽수를 끝에 붙일 곳)
    var KQ = { a: 'author', g: 'group', t: 'tag' }; // ★ (2026-12-17 22:56) 칩 종류 → 서재 거르기 이름
    function row(to, label, kind, list, ids, sq) {
        var d = document.createElement('div');
        d.className = 'mc-li';
        d.appendChild(span('mc-li-l', label));
        var v = document.createElement('span'); v.className = 'mc-li-v';
        for (var i = 0; i < list.length; i++) {
            var c = span('mc-li-c mc-li-' + kind, String(list[i])); c.title = String(list[i]);
            // ★ (2026-12-18 16:04, 펜닐 제보 — 태그 끝 ♀·♂ 가 글자와 줄이 안 맞음) 글꼴과 상관없는 그림(.mc-sx)으로 — library.php mc_lib_tag_h 와 같음
            var sx = kind === 't' ? /\s*([\u2640\u2642])$/.exec(c.textContent) : null;
            if (sx) { c.textContent = c.textContent.slice(0, sx.index); var g = span('mc-sx mc-sx-' + (sx[1] === '\u2640' ? 'f' : 'm'), ''); g.setAttribute('role', 'img'); g.setAttribute('aria-label', sx[1]); c.appendChild(g); }
            var id = ids && +ids[i] > 0 ? +ids[i] : 0;
            if (id && KQ[kind]) { c.setAttribute('data-href', 'browse.php?' + KQ[kind] + '=' + id + String(sq || '')); c.setAttribute('role', 'link'); } // 누르면 서재에서 거르기
            v.appendChild(c);
        }
        d.appendChild(v);
        to.appendChild(d);
        return v;
    }
    function apply(el, inf) {
        // fix212 그리드 줄(작가 이름) — 제목 칸(파일 목록 카드는 .card-body) 끝에 한 번
        try {
            var ga = Array.isArray(inf.a) ? inf.a : [], gto = el.querySelector('.fav-text, .bm-text, .card-body');
            if (ga.length && gto && !gto.querySelector('.mc-li-ga')) { var gd = document.createElement('div'); gd.className = 'mc-li-ga'; for (var gi = 0; gi < ga.length; gi++) { var gc = span('mc-li-gc', String(ga[gi])); gc.title = String(ga[gi]); gd.appendChild(gc); } gto.appendChild(gd); } // fix220 작가마다 칩
        } catch (e) {}
        var card = !el.closest('.fav-list, .bm-list, .fav-grid, .bm-grid') && el.classList.contains('card'); // ★ fix132 파일 목록 카드 → 카드 바로 아래 상자(배지 줄 아래) · fix212 즐겨찾기·북마크 격자는 카드 아님
        var to = card ? null : (el.querySelector('.fav-text, .bm-text, .card-body') || el);
        if (card) {
            if (el.querySelector(':scope > .mc-li-box')) return;
            to = document.createElement('div'); to.className = 'mc-li-box';
        } else if (to.querySelector('.mc-li')) return;
        var last = null, w = document.createElement('div'); // ★ (2026-12-17 20:42) 줄들을 담는 상자(라벨 칸 | 값 칸)
        w.className = 'mc-li-w';
        [['a', T.a], ['g', T.g], ['t', T.t], ['lg', T.lg]].forEach(function (k) { // ★ (2026-12-17 20:35) 언어(lg) 끝에 · ★ (20:42) 장르 뺌(펜닐 요청 — 작가·그룹·태그·언어)
            var l = Array.isArray(inf[k[0]]) ? inf[k[0]] : [];
            if (l.length) last = row(w, String(k[1] || ''), k[0], l, Array.isArray(inf[k[0] + 'i']) ? inf[k[0] + 'i'] : null, typeof inf.sq === 'string' && /^&bidx=\d+(&scope=all)?$/.test(inf.sq) ? inf.sq : '');
        });
        // ★ (2026-12-17 22:12) 태그 줄 '+N'(8개 넘으면 · 폰 세로는 4개 넘으면) — 칩 뒤에
        try {
            var tv = w.querySelector('.mc-li-v .mc-li-t') ? w.querySelector('.mc-li-t').parentNode : null, nt = tv ? tv.querySelectorAll('.mc-li-c').length : 0;
            if (tv) { tv.classList.add('mc-li-vt');
                var mk = function (cls, n) { var b = span('mc-li-l mc-li-more ' + cls, '+' + n); b.setAttribute('role', 'button'); b.setAttribute('aria-expanded', 'false'); tv.appendChild(b); }; // ★ (2026-12-17 22:56) 펼치기 단추
                if (nt > 1) { mk('', 0); tv.lastChild.textContent = '+'; } } // ★ (2026-12-18 13:59) 단추 하나 — 숫자·보이기는 js/mc-tagclamp.js
        } catch (e) {}
        if (+inf.pages > 0 && !card) { // 즐겨찾기·북마크: 쪽수는 마지막 줄 끝에 흐리게(파일 목록은 배지에 있음)
            var p = span('mc-li-l mc-li-p', String(T.pages).replace('%d', String(+inf.pages)));
            if (last) last.appendChild(p); else row(w, '', 'p', []).appendChild(p);
        }
        if (w.firstChild) to.appendChild(w);
        if (card && to.firstChild) el.appendChild(to);
    }
    var busy = false, again = false, hold = !!window.mcLiHold; window.mcLiHold = 0;
    function scan() {
        if (hold) return; // ★ (2026-12-26 15:02) 화면에 담긴 정보를 기다리는 중
        if (busy) { again = true; return; }
        var els = document.querySelectorAll('[data-mcli]:not([data-mcli-done])');
        var map = {}, want = [];
        for (var i = 0; i < els.length; i++) {
            var el = els[i];
            if (!listMode(el) && !gridMode(el)) continue; // fix212 그리드도
            var v = el.getAttribute('data-mcli') || '', k = v.indexOf('|');
            if (k < 1) continue;
            if (!map[v] && want.length >= 300) { again = true; continue; } // ★ (2026-12-17 20:35) 300개 다음은 표시하지 않고 다음 차례에(전에는 표시만 붙고 묻지 않아 끝내 안 나왔음)
            el.setAttribute('data-mcli-done', '1');
            if (!map[v]) { map[v] = []; want.push([parseInt(v.slice(0, k), 10) || 0, v.slice(k + 1)]); }
            map[v].push(el);
        }
        if (!want.length) return;
        busy = true;
        fetch('library_info.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ items: want.slice(0, 300) }) })
            .then(function (r) { return r.ok ? r.json() : {}; })
            .then(function (j) {
                for (var key in map) {
                    if (!Object.prototype.hasOwnProperty.call(map, key)) continue;
                    if (j && j[key]) map[key].forEach(function (el) { apply(el, j[key]); });
                }
            })
            .catch(function () { for (var key in map) map[key].forEach(function (el) { el.removeAttribute('data-mcli-done'); }); })
            .then(function () { busy = false; if (again) { again = false; setTimeout(scan, 50); } });
    }
    // ★ (2026-12-18 13:59, 펜닐 요청 '태그 줄 알아서') 폴더 목록·북마크·즐겨찾기 목록 보기 태그 — 한 줄(칸 폭에 들어가는 만큼) + [+N]
    try { if (window.mcTagClamp) mcTagClamp.rule('.mc-li-vt', { item: '.mc-li-c', btn: '.mc-li-more', open: 'mc-li-open', lines: function () { return 1; } }); } catch (e) {}
    // ★ (2026-12-17 22:56) 목록 보기의 칩·[+N] 을 누를 때만 — 뷰어 링크로 가지 않고 칩은 서재 거르기, [+N] 은 펼침(잡기 단계라 카드의 다른 click 처리보다 먼저)
    try {
        document.addEventListener('click', function (e) {
            var x = e.target && e.target.closest ? e.target.closest('.mc-li .mc-li-c[data-href], .mc-li .mc-li-more') : null;
            if (!x) return;
            e.preventDefault(); e.stopPropagation(); if (e.stopImmediatePropagation) e.stopImmediatePropagation();
            if (x.classList.contains('mc-li-more')) {
                var v = x.parentNode; v.classList.add('mc-li-open');
                var bs = v.querySelectorAll('.mc-li-more'); for (var i = 0; i < bs.length; i++) bs[i].setAttribute('aria-expanded', 'true');
                if (window.mcTagClamp) mcTagClamp.again(); // ★ (2026-12-18 13:59) 숨겼던 칩 보이게(여기서 클릭을 멈춰 칸의 처리까지 안 감)
                return;
            }
            var h = x.getAttribute('data-href') || '';
            if (/^browse\.php\?(author|group|tag)=\d+&bidx=\d+(&scope=all)?$/.test(h)) location.href = h;
        }, true);
    } catch (e) {}
    var t = 0;
    function later() { clearTimeout(t); t = setTimeout(scan, 150); }
    // ★ (2026-12-26 15:02) 즐겨찾기·북마크: 화면에 같이 담겨 온 정보(function.php mc_list_info_data)를 그 자리에서 — 목록이 처음 그려질 때부터 줄이 있어 밀리지 않음. 없으면(null) 종전처럼 따로 받아 옴
    function now(d) {
        hold = false;
        if (d && d.q && d.i) {
            var has = {}; d.q.forEach(function (k) { has[k] = 1; });
            var els = document.querySelectorAll('[data-mcli]:not([data-mcli-done])');
            for (var i = 0; i < els.length; i++) { var k = els[i].getAttribute('data-mcli') || ''; if (!has[k]) continue; els[i].setAttribute('data-mcli-done', '1'); if (d.i[k]) apply(els[i], d.i[k]); }
        }
        later();
    }
    window.mcListInfo = { scan: later, now: now };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { hold = false; later(); }); else { hold = false; later(); }
    try {
        // 보기 바꾸기(목록 ↔ 그리드: html·목록 상자의 class)와 나중에 붙는 항목에만 반응
        new MutationObserver(function (ms) {
            for (var i = 0; i < ms.length; i++) {
                var m = ms[i];
                if (m.type === 'childList' || m.target === document.documentElement || (m.target.classList && (m.target.classList.contains('fav-list') || m.target.classList.contains('bm-list') || m.target.classList.contains('fav-grid') || m.target.classList.contains('bm-grid') || m.target.classList.contains('bm-items')))) { later(); return; }
            }
        }).observe(document.documentElement, { attributes: true, attributeFilter: ['class'], subtree: true, childList: true });
    } catch (e) {}
})();
