/*
 * ★ (2026-12-18 13:59, 펜닐 요청 "태그를 4개니 8개니 고정했는데 — PC/모바일 가로·세로 해상도별로 조정, 칸을 너무 많이 차지 · 태그 줄은 알아서")
 * 태그를 '개수'가 아니라 '줄 수'로 자름 — 그 칸 폭에 들어가는 만큼만 보이고 뒤는 [+N], 누르면 그 자리에서 다 펼침
 *   쓰는 곳: 작품 상세(series.php) · 서재 목록 보기(browse.php) · 폴더 목록·북마크·즐겨찾기 목록 보기(js/mc-list-info.js)
 *   mcTagClamp.rule('칸 선택자', { item:'칩 선택자', btn:'[+N] 선택자', open:'펼친 표시 class', lines:function(){ return 줄 수; } })
 *   - 지금 있는 칸과 나중에 붙는 칸(목록을 더 불러옴 등) 모두 · 칸 폭이 바뀌면(창 크기·가로세로·보기 바꿈) 다시 잼
 *   - 칸이 안 보이면(그리드 보기 등) 재지 않음 — 보이게 되면 그때
 * ★ (2026-12-18 14:11 재점검 — 태그 칸 600개면 처음 1.8초·창 크기를 바꿀 때마다 1.5초(재현): 칸마다 '보이기 → 재기 → 하나씩 숨기며 다시 재기'로
 *   화면 계산을 칸 수 × 여러 번 했음) → 여러 칸을 한꺼번에: ① 모두 보이기(쓰기) ② 한 번에 재기(읽기) ③ 계산한 대로 숨기기(쓰기) — 화면 계산 1번
 *   창 크기 신호에는 줄 수가 바뀐 칸만(폭이 바뀐 칸은 ResizeObserver 가 알려 줌)
 */
(function () {
    'use strict';
    if (window.mcTagClamp) return;
    var rules = [], all = [], raf = 0;
    var ro = window.ResizeObserver ? new ResizeObserver(function (es) {
        var l = [];
        es.forEach(function (e) { var o = e.target.__mcTc, w = Math.round(e.contentRect.width); if (o && w !== o.w) { o.w = w; l.push(o); } });
        if (l.length) runMany(l);
    }) : null;
    function kids(box, sel) { var r = []; for (var c = box.firstElementChild; c; c = c.nextElementSibling) if (c.matches(sel)) r.push(c); return r; }
    function runMany(list) {
        var jobs = [], i, j;
        // ① 쓰기 — 칩은 모두 보이고 [+N] 은 맨 끝에 보이게(폭을 재려고)
        for (i = 0; i < list.length; i++) {
            var o = list[i], b = o.box, items = kids(b, o.item), btn = kids(b, o.btn)[0];
            if (!btn) continue;
            for (j = 0; j < items.length; j++) items[j].style.display = '';
            o.n = +o.lines() || 0;
            var off = b.classList.contains(o.open) || items.length < 2 || o.n < 1;
            btn.style.display = off ? 'none' : 'inline-block';
            if (!off && btn.textContent === '+') btn.textContent = '+' + items.length; // ★ (2026-12-26 14:41) 처음엔 글자가 '+' 뿐이라 폭을 좁게 재고 숫자를 넣으면 [+N] 이 다음 줄로 밀림(목록 보기 PC 20번 중 4번 재현) → 숫자를 넣고 잼
            if (!off) jobs.push({ o: o, b: b, items: items, btn: btn });
        }
        // ② 읽기 — 한 번에
        for (i = 0; i < jobs.length; i++) {
            var J = jobs[i], br = J.b.getBoundingClientRect();
            if (!J.b.offsetParent || br.width === 0) { J.skip = true; continue; }
            var cs = getComputedStyle(J.b);
            J.right = br.right - (parseFloat(cs.paddingRight) || 0) - (parseFloat(cs.borderRightWidth) || 0);
            J.gx = parseFloat(cs.columnGap) || 0; J.gy = parseFloat(cs.rowGap) || 0;
            J.r = J.items.map(function (e) { return e.getBoundingClientRect(); });
            J.bw = J.btn.getBoundingClientRect().width;
        }
        // ③ 계산하고 쓰기
        for (i = 0; i < jobs.length; i++) {
            J = jobs[i];
            if (J.skip) { J.btn.style.display = 'none'; continue; }
            var r = J.r, n = J.o.n, t0 = r[0].top, h = r[0].height;
            var line = function (x) { return Math.round((x.top - t0) / (h + J.gy)); }; // 0 부터
            var k = r.length;
            for (j = 0; j < r.length; j++) if (line(r[j]) >= n) { k = j; break; }
            if (k === r.length) { J.btn.style.display = 'none'; continue; } // 다 들어감
            while (k > 1 && r[k - 1].right + J.gx + J.bw > J.right + 0.5) k--; // [+N] 이 n 줄 끝에 들어갈 때까지 하나씩 뺌
            for (j = 0; j < J.items.length; j++) J.items[j].style.display = j < k ? '' : 'none';
            J.btn.textContent = '+' + (J.items.length - k);
        }
    }
    function add(box, r) {
        if (box.__mcTc) return;
        var o = { box: box, item: r.item, btn: r.btn, open: r.open, lines: r.lines, w: -1, n: -1 };
        box.__mcTc = o; all.push(o);
        // 펼치기는 각 화면의 클릭 처리(open class 붙임)가 함 — 그 뒤 다시 재서 숨겼던 칩을 보이게
        box.addEventListener('click', function (e) { if (e.target && e.target.closest && e.target.closest(r.btn)) setTimeout(function () { runMany([o]); }, 0); });
        if (ro) ro.observe(box); else runMany([o]);
    }
    function scan(root) {
        rules.forEach(function (r) {
            if (root.nodeType !== 1) return;
            if (root.matches(r.box)) add(root, r);
            var l = root.querySelectorAll(r.box); for (var i = 0; i < l.length; i++) add(l[i], r);
        });
    }
    function live() { all = all.filter(function (o) { return o.box.isConnected; }); return all; }
    function again() { if (raf) return; raf = requestAnimationFrame(function () { raf = 0; runMany(live()); }); }
    // 창 크기 신호 — 폭이 바뀐 칸은 ResizeObserver 가 하므로, 여기서는 줄 수가 바뀐 칸만(폰 가로·세로 전환 등)
    window.addEventListener('resize', function () {
        if (raf) return;
        raf = requestAnimationFrame(function () { raf = 0; runMany(live().filter(function (o) { return (+o.lines() || 0) !== o.n; })); });
    });
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(again);
    if (window.MutationObserver) new MutationObserver(function (ms) {
        ms.forEach(function (m) { for (var i = 0; i < m.addedNodes.length; i++) scan(m.addedNodes[i]); });
    }).observe(document.documentElement, { childList: true, subtree: true });
    window.mcTagClamp = {
        rule: function (box, r) { r.box = box; rules.push(r); scan(document.documentElement); },
        again: again,
        phoneLand: function () { return window.matchMedia && matchMedia('(orientation:landscape) and (max-height:500px) and (pointer:coarse)').matches; }
    };
})();
