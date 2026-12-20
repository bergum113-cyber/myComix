/*
 * ★ (2026-12-18 16:56, 펜닐 제보) 서재·작품 상세·즐겨찾기·북마크 썸네일 — 가끔 못 받으면 자동으로 다시 받기
 *   쪽을 넘기다 보면 가끔 썸네일이 빈칸·'?'(깨진 그림)로 남고 새로고침해야 나왔음. 이 화면들은 썸네일을 thumb.php 로 한 장씩 받는데
 *   못 받으면 숨기기만 하고 다시 받지 않았음(폴더 목록은 그림을 페이지 안에 넣어 보내서 해당 없음)
 *   - 못 받으면(error) 0.8초·2.5초 뒤 두 번까지 다시 받음(주소 끝에 &_rt=번호 — 브라우저가 실패한 것을 그대로 쓰지 않게). 받아지면 숨김을 풂
 *   - 사파리가 실패를 알리지 않고 '?'로 남기는 경우: 화면이 다시 보일 때(뒤로가기로 돌아옴·탭 전환)·다 불러온 뒤·스크롤이 멈춘 뒤·이 스크립트가 불릴 때(그보다 먼저 실패한 그림)
 *     '다 받았는데 크기 0'인 썸네일을 찾아 같은 방식으로 다시 받음
 *   - 정상으로 받은 그림·아직 안 받은 그림(lazy)은 건드리지 않음. 서버(thumb.php)는 그대로
 */
(function () {
    'use strict';
    var MAX = 2, WAIT = [800, 2500];
    function isThumb(im) {
        if (!im || im.tagName !== 'IMG' || im.classList.contains('mc-tf-b')) return false; // mc-thumb-fit.js 의 흐린 배경 그림은 원래 그림을 따라감
        var s = im.getAttribute('src') || '';
        return s.indexOf('thumb.php?') !== -1 && s.indexOf('data:') !== 0;
    }
    function retry(im) {
        var n = +(im.getAttribute('data-mc-rt') || 0);
        if (n >= MAX || im.getAttribute('data-mc-rtw') === '1') return;
        im.setAttribute('data-mc-rt', String(n + 1));
        im.setAttribute('data-mc-rtw', '1');
        setTimeout(function () {
            im.removeAttribute('data-mc-rtw');
            if (!im.isConnected) return;
            var s = (im.getAttribute('src') || '').replace(/&_rt=\d+$/, '');
            im.setAttribute('src', s + '&_rt=' + (n + 1));
        }, WAIT[n] || 2500);
    }
    // 실패하면 원래처럼 숨김(즐겨찾기·북마크는 첫 실패 뒤 onerror 를 지워, 다시 받기도 실패하면 '?'가 보였을 것) → 다시 받기
    document.addEventListener('error', function (e) { var im = e.target; if (!isThumb(im)) return; im.style.visibility = 'hidden'; retry(im); }, true);
    document.addEventListener('load', function (e) {
        var im = e.target;
        if (isThumb(im) && im.hasAttribute('data-mc-rt') && im.style.visibility === 'hidden') im.style.visibility = '';
    }, true);
    function scan() {
        var l = document.querySelectorAll('img[src*="thumb.php?"]');
        for (var i = 0; i < l.length; i++) {
            var im = l[i];
            if (isThumb(im) && im.complete && im.naturalWidth === 0 && (im.style.visibility !== 'hidden' || !im.hasAttribute('data-mc-rt'))) retry(im); // 숨김이어도 다시 받은 적 없으면 — 이 스크립트보다 먼저 실패한 그림(작품 상세 큰 표지 등)
        }
    }
    var st = 0;
    function later() { clearTimeout(st); st = setTimeout(scan, 600); }
    scan(); // 이 스크립트를 불러오기 전에 이미 실패한 그림
    window.addEventListener('load', later);
    window.addEventListener('pageshow', function (e) { if (e.persisted) later(); });
    document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') later(); });
    window.addEventListener('scroll', later, { passive: true });
})();
