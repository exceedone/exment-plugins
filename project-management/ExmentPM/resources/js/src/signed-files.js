    /* ------------------------------------------------ pictures by short-lived addresses --------- */
    // Exment 8.0.0 and later can give the short-lived addresses of many files at once (POST files/urls,
    // data-pp-files-urls of the page): a picture is then read straight from the storage, not through a whole start of
    // Exment each (/files/<uuid>: 4-5 s for 20 pictures queued). The pictures that come into view are asked
    // for together - one request for what is seen, at most SF_MAX files each. Without the entry (7.3, an
    // older 8.0), on any error or after SF_WAIT ms, and for a file missing in the answer: its /files/<uuid>
    // address, as before. Only pictures: a link that is clicked or copied, a download and a preview keep the
    // /files/<uuid> address - a short-lived one is never put where it can be copied or shared.
    // The addresses are kept in the memory of the page that hosts the panel (its frames ask it), for 10
    // minutes at most (or what the answer says, if less): never in localStorage, the kept data of a project
    // or the HTML of the page. A picture whose address has ended (its load fails) goes back once to /files/<uuid>.
    var SF_MAX = 50;
    var SF_WAIT = 3000;
    var SF_KEEP = 600;
    // the memory of the page that hosts the panel (a frame of the panel is of the same site), else this one
    var SF = (function () {
        var host = /** @type {any} */ (window);
        try {
            if (window.parent && window.parent !== window && window.parent.location.origin === window.location.origin) { host = /** @type {any} */ (window.parent); }
        } catch (e) { host = /** @type {any} */ (window); }
        if (!host.__ppSignedFiles) { host.__ppSignedFiles = { map: {} }; }
        return host.__ppSignedFiles;
    })();
    // the entry, unless it failed a moment ago (an error, 419, 422, 429: too many requests a minute, no answer in
    // SF_WAIT ms): then the pictures are read by their own addresses for SF_OFF ms, without asking it again for
    // each part of a page. 404 (a site that has switched the entry off): not asked again by this page at all.
    var SF_OFF = 60000;
    function sfEntry() {
        if (SF.offUntil && SF.offUntil > Date.now()) { return null; }
        // drawn with the page (index.blade.php), not kept with the project's data
        var el = document.getElementById('pmportal');
        return (el && el.getAttribute('data-pp-files-urls')) || null;
    }
    // the "<uuid>" of a /files/<uuid> address of this site, else null (an address of another form keeps its
    // own address: the entry is asked by uuid only)
    function sfId(url) {
        var u;
        try { u = new URL(String(url || ''), window.location.href); } catch (e) { return null; }
        if (u.origin !== window.location.origin || u.search || u.hash) { return null; }
        var m = /\/files\/([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})$/i.exec(u.pathname);
        return m ? m[1] : null;
    }
    // A picture's attributes: its address waiting for the short one (data-pp-fsrc, read when it comes into
    // view), or its own address read lazily (no entry, or not a file of this site).
    function sfImgAttrs(url) {
        var id = sfEntry() ? sfId(url) : null;
        var kept = id ? sfKept(id) : null;
        if (kept && kept.url) { return ' src="' + esc(kept.url) + '" data-pp-fnorm="' + esc(url) + '" decoding="async"'; }
        if (id && !kept) { return ' data-pp-fsrc="' + esc(url) + '" decoding="async"'; }
        return ' src="' + esc(url) + '" loading="lazy" decoding="async"';
    }
    // what is known of a file: {url} its short address, {url: null} by its own address (missing in the answer,
    // or its short address failed) - not asked again while it is kept; null: not known
    function sfKept(id) {
        var e = SF.map[id];
        if (!e) { return null; }
        if (e.until <= Date.now()) { delete SF.map[id]; return null; }
        return e;
    }
    // the picture shown: the short address when there is one (back to its own once if it fails), else its own
    function sfShow(img, url, short) {
        img.removeAttribute('data-pp-fsrc');
        if (short) {
            img.setAttribute('data-pp-fnorm', url);
            img.src = short;
        } else {
            img.src = url;
        }
    }
    document.addEventListener('error', function (ev) {
        var img = /** @type {any} */ (ev.target);
        if (!img || img.tagName !== 'IMG' || !img.getAttribute('data-pp-fnorm')) { return; }
        var norm = img.getAttribute('data-pp-fnorm');
        img.removeAttribute('data-pp-fnorm');
        // (an avatar's own onerror takes it away unless this mark says it is going back to its own address)
        img.setAttribute('data-pp-fback', '1');
        var id = sfId(norm);
        // its short address failed (ended): by its own one from now on, not asked again
        if (id) { SF.map[id] = { url: null, until: Date.now() + SF_KEEP * 1000 }; }
        img.src = norm;
    }, true);
    var SF_ASK = { list: [], timer: null };
    function sfQueue(img) {
        SF_ASK.list.push(img);
        if (!SF_ASK.timer) { SF_ASK.timer = setTimeout(sfFlush, 30); }
    }
    function sfFlush() {
        SF_ASK.timer = null;
        var imgs = SF_ASK.list;
        SF_ASK.list = [];
        var byId = {};
        imgs.forEach(function (img) {
            var url = img.getAttribute('data-pp-fsrc');
            if (!url) { return; }
            var id = sfEntry() ? sfId(url) : null;
            var kept = id ? sfKept(id) : null;
            if (!id || kept) { sfShow(img, url, kept ? kept.url : null); return; }
            (byId[id] = byId[id] || []).push(img);
        });
        var ids = Object.keys(byId);
        if (!ids.length) { return; }
        // the other pictures of the page that wait (below the view) are asked for in the same request, up to
        // SF_MAX: their addresses are kept, and they are read from them when they come into view - scrolling
        // through an issue then asks nothing more (before: one request for each part of it scrolled to)
        if (ids.length < SF_MAX) {
            Array.prototype.some.call(document.querySelectorAll('img[data-pp-fsrc]'), function (img) {
                var id = sfId(img.getAttribute('data-pp-fsrc'));
                if (id && !byId[id] && ids.indexOf(id) < 0 && !sfKept(id)) { ids.push(id); }
                return ids.length >= SF_MAX;
            });
        }
        for (var i = 0; i < ids.length; i += SF_MAX) { sfAsk(ids.slice(i, i + SF_MAX), byId); }
    }
    function sfAsk(ids, byId) {
        var done = false;
        var stop = window.AbortController ? new AbortController() : null;
        var settle = function (urls) {
            if (done) { return; }
            done = true;
            // no usable answer: the entry is let be for a while
            if (!urls && SF.offUntil !== Infinity) { SF.offUntil = Date.now() + SF_OFF; }
            ids.forEach(function (id) {
                var got = urls && urls[id] && typeof urls[id].url === 'string' && /^https?:\/\//i.test(urls[id].url) ? urls[id] : null;
                if (got) {
                    var secs = Math.min(SF_KEEP, Math.max(0, parseInt(got.expires_in, 10) || 0));
                    // a little before its end, so a picture is not shown from an address that ends on its way
                    if (secs > 30) { SF.map[id] = { url: got.url, until: Date.now() + (secs - 30) * 1000 }; }
                } else if (urls) {
                    // missing in the answer (a file the site sends only through PHP): by its own address, not asked again
                    SF.map[id] = { url: null, until: Date.now() + SF_KEEP * 1000 };
                }
                (byId[id] || []).forEach(function (img) { sfShow(img, img.getAttribute('data-pp-fsrc'), got ? got.url : null); });
            });
        };
        var timer = setTimeout(function () { if (stop) { stop.abort(); } settle(null); }, SF_WAIT);
        // (kept to put a short address back to the picture's own: the entry's address names where /files is)
        SF.entry = sfEntry();
        var token = document.querySelector('meta[name="csrf-token"]');
        fetch(sfEntry(), {
            method: 'POST', credentials: 'same-origin', signal: stop ? stop.signal : undefined,
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': token ? token.getAttribute('content') : '' },
            body: JSON.stringify({ files: ids }),
        }).then(function (r) {
            if (r.status === 404) { SF.offUntil = Infinity; }
            if (!r.ok) { throw new Error(String(r.status)); }
            return r.json();
        }).then(function (body) {
            clearTimeout(timer);
            settle(body && body.urls && typeof body.urls === 'object' ? body.urls : null);
        }).catch(function () {
            clearTimeout(timer);
            settle(null);
        });
    }
    // A short address never goes into text that is kept: copied from the page (a selection, a picture dragged),
    // pasted into an editor, or in what an editor of this page saves, an address this page holds is put back to
    // the picture's own /files/<uuid> (it would show for its 15 minutes and then break, found late).
    function sfOwnAddress(id) {
        var entry = sfEntry() || (SF.entry || '');
        var base = String(entry).replace(/\/urls(?:[?#].*)?$/, '/');
        return (/\/files\/$/.test(base) ? base : window.location.origin + '/files/') + id;
    }
    function sfUnsign(text) {
        var s = String(text == null ? '' : text);
        if (s.indexOf('http') < 0) { return s; }
        Object.keys(SF.map).forEach(function (id) {
            var e = SF.map[id];
            if (!e || !e.url) { return; }
            var html = e.url.replace(/&/g, '&amp;');
            if (s.indexOf(e.url) >= 0) { s = s.split(e.url).join(sfOwnAddress(id)); }
            if (s.indexOf(html) >= 0) { s = s.split(html).join(sfOwnAddress(id)); }
        });
        return s;
    }
    // the selection as HTML and text, every picture of it by its own address
    function sfCopy(ev) {
        var sel = window.getSelection ? window.getSelection() : null;
        if (!sel || sel.rangeCount === 0 || sel.isCollapsed || !ev.clipboardData) { return; }
        var box = document.createElement('div');
        for (var i = 0; i < sel.rangeCount; i++) { box.appendChild(sel.getRangeAt(i).cloneContents()); }
        var imgs = box.querySelectorAll('img[data-pp-fnorm], img[data-pp-fsrc]');
        if (!imgs.length && sfUnsign(box.innerHTML) === box.innerHTML) { return; }
        Array.prototype.forEach.call(imgs, function (img) {
            img.setAttribute('src', img.getAttribute('data-pp-fnorm') || img.getAttribute('data-pp-fsrc'));
            img.removeAttribute('data-pp-fnorm');
            img.removeAttribute('data-pp-fsrc');
            img.removeAttribute('loading');
            img.removeAttribute('decoding');
        });
        ev.clipboardData.setData('text/html', sfUnsign(box.innerHTML));
        ev.clipboardData.setData('text/plain', sfUnsign(sel.toString()));
        ev.preventDefault();
    }
    // a picture dragged out of the page: its own address
    function sfDrag(ev) {
        var img = ev.target && ev.target.closest ? ev.target.closest('img[data-pp-fnorm]') : null;
        if (!img || !ev.dataTransfer) { return; }
        var own = img.getAttribute('data-pp-fnorm');
        ev.dataTransfer.setData('text/uri-list', own);
        ev.dataTransfer.setData('text/plain', own);
        ev.dataTransfer.setData('text/html', '<img src="' + esc(own) + '" alt="' + esc(img.getAttribute('alt') || '') + '">');
    }
    // text pasted into a field of this page (an address copied by the browser's own menu): its own address
    function sfPaste(ev) {
        var t = ev.target;
        if (!t || !ev.clipboardData || (t.tagName !== 'TEXTAREA' && t.tagName !== 'INPUT')) { return; }
        var text = ev.clipboardData.getData('text/plain');
        var own = sfUnsign(text);
        if (!text || own === text || typeof t.setRangeText !== 'function') { return; }
        ev.preventDefault();
        t.setRangeText(own, t.selectionStart, t.selectionEnd, 'end');
        t.dispatchEvent(new Event('input', { bubbles: true }));
    }

    // the pictures waiting for their address: asked for when they come into view (and before printing)
    var SF_SEEN = window.IntersectionObserver ? new IntersectionObserver(function (list) {
        list.forEach(function (en) {
            if (!en.isIntersecting) { return; }
            SF_SEEN.unobserve(en.target);
            sfQueue(en.target);
        });
    }, { rootMargin: '200px' }) : null;
    function sfWatch(root) {
        if (!root || !root.querySelectorAll) { return; }
        var imgs = root.matches && root.matches('img[data-pp-fsrc]') ? [root] : root.querySelectorAll('img[data-pp-fsrc]');
        Array.prototype.forEach.call(imgs, function (img) {
            if (img.__ppSf) { return; }
            img.__ppSf = true;
            if (SF_SEEN) { SF_SEEN.observe(img); } else { sfQueue(img); }
        });
    }
    if (window.MutationObserver && !/** @type {any} */ (window).__ppSfObserving) {
        /** @type {any} */ (window).__ppSfObserving = true;
        new MutationObserver(function (records) {
            records.forEach(function (rec) { Array.prototype.forEach.call(rec.addedNodes, function (n) { if (n.nodeType === 1) { sfWatch(n); } }); });
        }).observe(document.documentElement, { childList: true, subtree: true });
        document.addEventListener('copy', sfCopy, true);
        document.addEventListener('cut', sfCopy, true);
        document.addEventListener('dragstart', sfDrag, true);
        document.addEventListener('paste', sfPaste, true);
        window.addEventListener('beforeprint', function () {
            // printing: every picture now, by its own address (no request to wait for)
            Array.prototype.forEach.call(document.querySelectorAll('img[data-pp-fsrc]'), function (img) { sfShow(img, img.getAttribute('data-pp-fsrc'), null); });
        });
    }

