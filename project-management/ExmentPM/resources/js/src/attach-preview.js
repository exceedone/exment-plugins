    /* ------------------------------------------------ attachments seen in place ---- */
    // Next to every link to an attachment (the issue's list, a link in a comment, the wiki): small
    // buttons 「ダウンロード」 and 「オンラインで開く」 (and 「オンラインで編集」 for Word, Excel and
    // PowerPoint when Exment Plugin Groupware edits them). 「オンラインで開く」 shows the file here:
    // pictures and PDF as they are, text and CSV as text and a table, Excel as its sheets, Word as its
    // text, Markdown as the comments are drawn (renderCommentText escapes the file first; a picture
    // of another site in it is a link, not fetched by opening the issue). The rest is
    // drawn as text (textContent), never as the file's own HTML. Works without the
    // versions of #152 (an Exment without DocumentVersionService).
    // the screen of the page now (Exment swaps pages through pjax and boots again); the
    // listeners below are added once and read it
    window.__ppPv = { D: D, L: L, esc: esc, md: function (text) { return renderCommentText(text, true); } };
    if (!window.__ppPvBound) {
        window.__ppPvBound = true;
        (function () {
        var P = function () { return window.__ppPv; };
        var PV_MAX = 10 * 1024 * 1024;
        var PV_ROWS = 2000;
        var PV_COLS = 100;
        var PV_MD_CARD = 20000;
        var PV_EXT = {
            image: ['png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp'],
            pdf: ['pdf'],
            text: ['txt', 'md', 'markdown', 'csv', 'tsv', 'log', 'json', 'xml', 'yml', 'yaml', 'ini', 'conf', 'sql'],
            sheet: ['xlsx', 'xlsm', 'xls', 'ods'],
            word: ['docx'],
            office: ['docx', 'xlsx', 'pptx']
        };
        function pvExt(name) { var m = /\.([a-z0-9]{1,8})$/i.exec(String(name || '')); return m ? m[1].toLowerCase() : ''; }
        function pvKind(name) {
            var e = pvExt(name);
            var k = ['image', 'pdf', 'text', 'sheet', 'word'];
            for (var i = 0; i < k.length; i++) { if (PV_EXT[k[i]].indexOf(e) >= 0) { return k[i]; } }
            return null;
        }
        function pvUuid(href) { var m = /\/files\/([0-9a-f][0-9a-f-]{7,63})(?:[\/?#]|$)/i.exec(String(href || '')); return m ? m[1] : null; }
        function pvName(a) {
            var t = (a.getAttribute('download') || a.textContent || '').trim();
            return t || (a.getAttribute('title') || '').trim();
        }

        // the buttons after a link
        function pvButtons(href, name) {
            var uuid = pvUuid(href);
            if (!uuid) { return null; }
            var box = document.createElement('span');
            box.className = 'pp-pvb';
            var dl = document.createElement('a');
            dl.href = href;
            dl.setAttribute('download', name || '');
            // a real download: not taken by the admin's page loading (pjax would put the file in the page)
            dl.setAttribute('data-nopjax', '');
            dl.setAttribute('target', '_blank');
            dl.setAttribute('rel', 'noopener');
            dl.className = 'pp-pvbtn';
            dl.innerHTML = '<i class="fa fa-download"></i>';
            dl.appendChild(document.createTextNode(' ' + P().L.pv_download));
            box.appendChild(dl);
            if (pvKind(name)) {
                var op = document.createElement('a');
                op.href = 'javascript:void(0);';
                op.setAttribute('data-nopjax', '');
                op.className = 'pp-pvbtn pp-pvopen';
                op.setAttribute('data-pv-url', href);
                op.setAttribute('data-pv-name', name || '');
                op.innerHTML = '<i class="fa fa-eye"></i>';
                op.appendChild(document.createTextNode(' ' + P().L.pv_open));
                box.appendChild(op);
            }
            if (PV_EXT.office.indexOf(pvExt(name)) >= 0 && P().D.urls && P().D.urls.pv_office) {
                var ed = document.createElement('a');
                ed.href = P().D.urls.pv_office + '/' + uuid;
                ed.target = '_blank';
                ed.rel = 'noopener';
                ed.className = 'pp-pvbtn';
                ed.innerHTML = '<i class="fa fa-pencil"></i>';
                ed.appendChild(document.createTextNode(' ' + P().L.pv_edit));
                box.appendChild(ed);
            }
            return box;
        }
        // every link to an attachment under a node, once
        function pvDecorate(root) {
            if (!root || !root.querySelectorAll) { return; }
            var links = root.querySelectorAll('a[href*="/files/"]');
            for (var i = 0; i < links.length; i++) {
                var a = links[i];
                if (!a.hasAttribute('data-nopjax')) { a.setAttribute('data-nopjax', ''); }
                if (a.hasAttribute('data-pv') || a.closest('.pp-pvb, .pp-pv, .pp-aed, .pp-pvskip')) { continue; }
                a.setAttribute('data-pv', '1');
                // a picture or an icon only (the list's thumbnail): its name link next to it gets them
                if ((a.textContent || '').trim() === '') { continue; }
                // the same file linked twice in one row: once
                var row = a.parentNode, dup = false;
                if (row) {
                    var same = row.querySelectorAll('a[data-pvdone]');
                    for (var j = 0; j < same.length; j++) { if (same[j].getAttribute('href') === a.getAttribute('href')) { dup = true; } }
                }
                if (dup) { continue; }
                a.setAttribute('data-pvdone', '1');
                var b = pvButtons(a.getAttribute('href'), pvName(a));
                if (b) { a.parentNode.insertBefore(b, a.nextSibling); }
            }
        }
        function pvAll(root) { pvDecorate(root); pvCards(root); }
        var PV_TICK = null;
        function pvSoon() {
            if (PV_TICK) { return; }
            PV_TICK = (window.requestAnimationFrame || setTimeout)(function () { PV_TICK = null; pvAll(document.body); });
        }
        if (window.MutationObserver) {
            new MutationObserver(function () { pvSoon(); }).observe(document.body, { childList: true, subtree: true });
        }
        pvSoon();

        // the window
        function pvClose() { var w = document.getElementById('pp-pv'); if (w) { w.parentNode.removeChild(w); } (PV_URLS || []).forEach(function (u) { URL.revokeObjectURL(u); }); PV_URLS = []; }
        var PV_URLS = [];
        function pvBox(name, href) {
            pvClose();
            var wrap = document.createElement('div');
            // off <body> there is no .pmportal ancestor: the class carries the styles of .bl-md, links and mentions
            wrap.className = 'pmportal pp-aed pp-pv';
            wrap.id = 'pp-pv';
            wrap.innerHTML = '<div class="box" role="dialog" aria-modal="true"><div class="hd"><span class="t"></span><span class="sp"></span>' +
                '<a class="pp-pvbtn dl"><i class="fa fa-download"></i> </a>' +
                '<a href="javascript:void(0);" class="x" aria-label="' + P().esc(P().L.attach_close) + '"><i class="fa fa-times"></i></a></div>' +
                '<div class="bd"><i class="fa fa-spinner fa-spin"></i></div></div>';
            wrap.querySelector('.t').textContent = name;
            var dl = wrap.querySelector('.dl');
            dl.href = href;
            dl.setAttribute('download', name);
            // a real download: not taken by the admin's page loading (pjax would put the file in the page)
            dl.setAttribute('data-nopjax', '');
            dl.setAttribute('target', '_blank');
            dl.setAttribute('rel', 'noopener');
            dl.appendChild(document.createTextNode(P().L.pv_download));
            document.body.appendChild(wrap);
            wrap.querySelector('.x').addEventListener('click', pvClose);
            wrap.addEventListener('mousedown', function (ev) { if (ev.target === wrap) { pvClose(); } });
            return wrap.querySelector('.bd');
        }
        function pvMsg(bd, text) { bd.textContent = ''; var p = document.createElement('p'); p.textContent = text; bd.appendChild(p); }
        function pvScript(url, ready) {
            if (!url) { ready(false); return; }
            var s = document.createElement('script');
            s.src = url;
            s.onload = function () { ready(true); };
            s.onerror = function () { ready(false); };
            document.head.appendChild(s);
        }
        function pvText(buf) {
            var bytes = new Uint8Array(buf);
            if (bytes.length >= 3 && bytes[0] === 0xEF && bytes[1] === 0xBB && bytes[2] === 0xBF) { bytes = bytes.subarray(3); }
            try { return new TextDecoder('utf-8', { fatal: true }).decode(bytes); } catch (e) { /* not UTF-8 */ }
            try { return new TextDecoder('shift_jis').decode(bytes); } catch (e2) { return new TextDecoder('utf-8').decode(bytes); }
        }
        function pvCsv(text, sep) {
            var rows = [], row = [], cell = '', q = false;
            for (var i = 0; i < text.length; i++) {
                var c = text[i];
                if (q) {
                    if (c === '"') { if (text[i + 1] === '"') { cell += '"'; i++; } else { q = false; } } else { cell += c; }
                } else if (c === '"') { q = true; } else if (c === sep) { row.push(cell); cell = ''; } else if (c === '\n' || c === '\r') {
                    if (c === '\r' && text[i + 1] === '\n') { i++; }
                    row.push(cell); rows.push(row); row = []; cell = '';
                    if (rows.length >= PV_ROWS) { break; }
                } else { cell += c; }
            }
            if (cell !== '' || row.length) { row.push(cell); rows.push(row); }
            return rows;
        }
        function pvTable(rows, cap) {
            cap = cap || PV_ROWS;
            var t = document.createElement('table');
            t.className = 'pp-pvtable';
            rows.slice(0, cap).forEach(function (r) {
                var tr = document.createElement('tr');
                (r || []).slice(0, PV_COLS).forEach(function (v) { var td = document.createElement('td'); td.textContent = v == null ? '' : String(v); tr.appendChild(td); });
                t.appendChild(tr);
            });
            var wrap = document.createElement('div');
            wrap.className = 'pp-pvscroll';
            wrap.appendChild(t);
            if (cap === PV_ROWS && rows.length >= PV_ROWS) { var more = document.createElement('p'); more.className = 'pp-pvmore'; more.textContent = P().L.pv_more; wrap.appendChild(more); }
            return wrap;
        }
        function pvMd(text) { var d = document.createElement('div'); d.className = 'bl-md'; d.innerHTML = P().md(text); return d; }
        // The start of a long Markdown file, for the card: it is drawn without a click, and a file of
        // 1 MB holds the page for a second or more. Cut at the end of a line (one line only: not
        // inside a character of two units); a code block that ends after the cut is closed here, so
        // that its start stays code.
        function pvMdStart(text) {
            if (text.length <= PV_MD_CARD) { return text; }
            var s = text.slice(0, PV_MD_CARD);
            var end = s.lastIndexOf('\n');
            s = end > 0 ? s.slice(0, end) : s.replace(/[\uD800-\uDBFF]$/, '');
            var open = s.split('```').length % 2 === 0 && text.indexOf('```', s.length) >= 0;
            return s + (open ? '\n```' : '') + '\n\n…';
        }
        // A file that would hang the page. The renderer looks from each [ and <http to the end of the
        // line, and from each character of a run of spaces or full stops to the end of the run: a
        // line of 100,000 brackets takes seconds, ten times as many take minutes. Counted here in
        // steps (the limit is about half a second); a real document, however long, stays far below.
        function pvMdSlow(text) {
            var steps = 0;
            text.split('\n').forEach(function (line) { steps += line.length * (line.split(/\[|<http/).length - 1); });
            (text.match(/\s{20,}|[.,;:)\]}]{20,}/g) || []).forEach(function (run) { steps += run.length * run.length; });
            return steps > 500000000;
        }
        function pvPre(text) { var pre = document.createElement('pre'); pre.className = 'pp-pvpre'; pre.textContent = text; return pre; }

        // the file's bytes, once per page (the card and the window share them). One request a file: its
        // size from the answer's Content-Length (no HEAD before it), and a card's file over PV_FOLD_BYTES
        // let go after the headers (limit) - read whole only when its card is opened. What failed is not
        // asked again by every drawing of the issue (it is asked again by a click: retry).
        var PV_BUF = {};
        var PV_FAILED = {};
        function pvLoad(href, limit, retry) {
            if (PV_BUF[href]) { return PV_BUF[href]; }
            if (PV_FAILED[href] && !retry) { return Promise.reject(PV_FAILED[href]); }
            var stop = window.AbortController ? new AbortController() : null;
            // ?stream=1: a file of a cloud storage (S3) is sent through the server; the storage
            // does not let this page read it (CORS), so the redirect to it failed (an older Exment ignores the parameter)
            var asked = fetch(href + (href.indexOf('?') >= 0 ? '&' : '?') + 'stream=1', { credentials: 'same-origin', signal: stop ? stop.signal : undefined }).then(function (r) {
                if (!r.ok) { throw new Error(String(r.status)); }
                var len = parseInt(r.headers.get('Content-Length') || '0', 10);
                if (len > PV_MAX) { if (stop) { stop.abort(); } throw new Error('big'); }
                if (limit && len > limit) { if (stop) { stop.abort(); } throw new Error('fold'); }
                return r.arrayBuffer();
            }).then(function (buf) {
                if (buf.byteLength > PV_MAX) { throw new Error('big'); }
                return buf;
            });
            PV_BUF[href] = asked;
            asked.catch(function (e) {
                delete PV_BUF[href];
                // a card folded for its size is read whole when it is opened: not a failure
                if (!(e && e.message === 'fold')) { PV_FAILED[href] = e; }
            });
            return asked;
        }
        // draw a file into a box: everything (rows 0) or its start (rows n: lines, rows of the first sheet)
        function pvRender(bd, buf, kind, name, rows) {
            bd.textContent = '';
            var cap = rows || PV_ROWS;
            if (kind === 'image' || kind === 'pdf') {
                if (kind === 'pdf' && rows) { pvMsg(bd, 'PDF'); return; }
                var type = kind === 'pdf' ? 'application/pdf' : 'image/' + (pvExt(name) === 'jpg' ? 'jpeg' : pvExt(name));
                var u = URL.createObjectURL(new Blob([buf], { type: type }));
                // the window's own are let go when it closes; a card's stay with the page
                if (bd.closest && bd.closest('#pp-pv')) { PV_URLS.push(u); }
                var el = document.createElement(kind === 'pdf' ? 'iframe' : 'img');
                el.className = kind === 'pdf' ? 'pp-pvpdf' : 'pp-pvimg';
                el.src = u;
                el.setAttribute(kind === 'pdf' ? 'title' : 'alt', name);
                bd.appendChild(el);
            } else if (kind === 'text') {
                var text = pvText(buf);
                var e = pvExt(name);
                // the card: not the 10 lines of the others, which end inside a table or a code block
                if (e === 'md' || e === 'markdown') {
                    text = text.replace(/\r\n?/g, '\n');
                    if (rows) { text = pvMdStart(text); }
                    bd.appendChild(pvMdSlow(text) ? pvPre(text) : pvMd(text));
                    return;
                }
                bd.appendChild(e === 'csv' || e === 'tsv' ? pvTable(pvCsv(text, e === 'tsv' ? '\t' : ','), cap) : pvPre(pvLines(text, rows)));
            } else if (kind === 'sheet') {
                pvScript(window.XLSX ? null : P().D.urls.pv_xlsx, function () {
                    if (!window.XLSX) { pvMsg(bd, P().L.pv_fail); return; }
                    var wb = window.XLSX.read(new Uint8Array(buf), { type: 'array', cellHTML: false, cellFormula: false, sheetRows: cap });
                    var tabs = document.createElement('div');
                    tabs.className = 'pp-pvtabs';
                    var body = document.createElement('div');
                    var show = function (n) {
                        body.textContent = '';
                        body.appendChild(pvTable(window.XLSX.utils.sheet_to_json(wb.Sheets[n], { header: 1, raw: false, defval: '' }), cap));
                        Array.prototype.forEach.call(tabs.children, function (b) { b.classList.toggle('on', b.getAttribute('data-n') === n); });
                    };
                    wb.SheetNames.forEach(function (n) {
                        var b = document.createElement('button');
                        b.type = 'button';
                        b.setAttribute('data-n', n);
                        b.textContent = n;
                        b.addEventListener('click', function () { show(n); });
                        tabs.appendChild(b);
                    });
                    if (!rows) { bd.appendChild(tabs); }
                    bd.appendChild(body);
                    if (wb.SheetNames.length) { show(wb.SheetNames[0]); }
                });
            } else if (kind === 'word') {
                pvScript(window.mammoth ? null : P().D.urls.pv_mammoth, function () {
                    if (!window.mammoth) { pvMsg(bd, P().L.pv_fail); return; }
                    window.mammoth.extractRawText({ arrayBuffer: buf }).then(function (res) { bd.appendChild(pvPre(pvLines(res.value || '', rows))); })
                        .catch(function () { pvMsg(bd, P().L.pv_fail); });
                });
            }
        }
        function pvLines(text, rows) {
            if (!rows) { return text; }
            var lines = String(text).split(/\r\n|\r|\n/);
            return lines.slice(0, rows).join('\n') + (lines.length > rows ? '\n…' : '');
        }
        function pvFail(bd, e) { pvMsg(bd, e && e.message === 'big' ? P().L.pv_big : P().L.pv_fail); }
        // A picture is shown from its own address (/files/<uuid>), as the issue's list and the comments show it:
        // one request for the browser whatever shows it - not a second one through the server (?stream=1),
        // which only a file whose bytes this page reads (text, a sheet, a document, a PDF) needs.
        function pvPicture(bd, href, name, lazy) {
            bd.textContent = '';
            var el = document.createElement('img');
            el.className = 'pp-pvimg';
            if (lazy) { el.loading = 'lazy'; }
            el.decoding = 'async';
            el.alt = name;
            el.onerror = function () { if (!el.getAttribute('data-pp-fback')) { pvMsg(bd, P().L.pv_fail); } else { el.removeAttribute('data-pp-fback'); } };
            // by the short-lived address the other pictures of the page use, when Exment gives one (signed-files.js)
            if (sfEntry() && sfId(href)) {
                el.setAttribute('data-pp-fsrc', href);
                bd.appendChild(el);
                sfWatch(el);
                return;
            }
            el.src = href;
            bd.appendChild(el);
        }
        function pvOpen(href, name) {
            var bd = pvBox(name, href);
            if (pvKind(name) === 'image') { pvPicture(bd, href, name, false); return; }
            pvLoad(href, 0, true).then(function (buf) { pvRender(bd, buf, pvKind(name), name, 0); }).catch(function (e) { pvFail(bd, e); });
        }

        // the card under a link: its start, 「▼ 開く」 for all of it here, 「⤢ 大きく見る」 for the window.
        // Folded (nothing read) when the file is over 1 MB or the place has more than 3 files; read
        // only when it comes into view.
        var PV_FOLD_BYTES = 1024 * 1024;
        var PV_FOLD_COUNT = 3;
        var PV_SEEN = window.IntersectionObserver ? new IntersectionObserver(function (list) {
            list.forEach(function (en) {
                if (!en.isIntersecting) { return; }
                PV_SEEN.unobserve(en.target);
                pvCardFill(en.target, false);
            });
        // read when the card itself is on the screen (no margin ahead: it is a whole file through the server)
        }, { rootMargin: '0px' }) : null;
        function pvCard(href, name, folded) {
            var card = document.createElement('div');
            card.className = 'pp-pvcard pp-pvskip' + (folded ? ' folded' : '');
            card.setAttribute('data-pv-url', href);
            card.setAttribute('data-pv-name', name);
            card.innerHTML = '<div class="pp-pvc-bd"></div><div class="pp-pvc-ft">' +
                '<a href="javascript:void(0);" class="pp-pvc-more"></a> <a href="javascript:void(0);" class="pp-pvopen pp-pvc-big"></a></div>';
            card.querySelector('.pp-pvc-more').textContent = folded ? P().L.pv_unfold : P().L.pv_expand;
            var big = card.querySelector('.pp-pvc-big');
            big.setAttribute('data-pv-url', href);
            big.setAttribute('data-pv-name', name);
            big.textContent = P().L.pv_big_view;
            return card;
        }
        function pvCardFill(card, all) {
            var bd = card.querySelector('.pp-pvc-bd');
            var href = card.getAttribute('data-pv-url'), name = card.getAttribute('data-pv-name');
            bd.innerHTML = '<i class="fa fa-spinner fa-spin"></i>';
            if (pvKind(name) === 'image') { pvPicture(bd, href, name, true); return; }
            var fold = function () { card.classList.add('folded'); bd.textContent = ''; card.querySelector('.pp-pvc-more').textContent = P().L.pv_unfold; };
            // one request: a big file is let go after its headers and the card folded (before, a HEAD first)
            pvLoad(href, all ? 0 : PV_FOLD_BYTES, all).then(function (buf) {
                if (!all && buf.byteLength > PV_FOLD_BYTES) { fold(); return; }
                pvRender(bd, buf, pvKind(name), name, all ? 0 : 10);
            }).catch(function (e) {
                if (e && e.message === 'fold') { fold(); return; }
                pvFail(bd, e);
            });
        }
        // a picture of the same file already drawn beside the link (the issue's list: a.th next to a.n)
        function pvHasPicture(a) {
            if (a.querySelector('img')) { return true; }
            var href = a.getAttribute('href');
            var row = a.closest('.row, li, tr') || a.parentNode;
            var imgs = row ? row.querySelectorAll('img') : [];
            for (var i = 0; i < imgs.length; i++) {
                var holder = imgs[i].closest('a[href]');
                if ((holder && holder.getAttribute('href') === href) || imgs[i].getAttribute('src') === href) { return true; }
            }
            return false;
        }
        function pvCards(root) {
            if (!root || !root.querySelectorAll) { return; }
            var links = root.querySelectorAll('a[data-pvdone]:not([data-pvc])');
            for (var i = 0; i < links.length; i++) {
                var a = links[i];
                a.setAttribute('data-pvc', '1');
                var name = pvName(a);
                var kind = pvKind(name);
                // the issue's list draws pictures itself; a card for what can be shown as text, a sheet, a picture in a comment
                if (!kind || (kind === 'image' && pvHasPicture(a))) { continue; }
                var place = a.closest('.pp-cmt-body, .bl-cmt-body, li, p, td, div') || a.parentNode;
                var many = place.querySelectorAll('a[data-pvdone]').length > PV_FOLD_COUNT;
                var card = pvCard(a.getAttribute('href'), name, many);
                var after = a.nextSibling && a.nextSibling.classList && a.nextSibling.classList.contains('pp-pvb') ? a.nextSibling : a;
                after.parentNode.insertBefore(card, after.nextSibling);
                if (!many) {
                    if (PV_SEEN) { PV_SEEN.observe(card); } else { pvCardFill(card, false); }
                }
            }
        }
        document.addEventListener('click', function (ev) {
            var m = ev.target && ev.target.closest ? ev.target.closest('.pp-pvc-more') : null;
            if (!m) { return; }
            ev.preventDefault();
            var card = m.closest('.pp-pvcard');
            var open = card.classList.contains('open');
            if (open) {
                card.classList.remove('open');
                m.textContent = P().L.pv_expand;
                pvCardFill(card, false);
                return;
            }
            card.classList.remove('folded');
            card.classList.add('open');
            m.textContent = P().L.pv_collapse;
            pvCardFill(card, true);
        });

        document.addEventListener('click', function (ev) {
            var t = ev.target && ev.target.closest ? ev.target.closest('.pp-pvopen') : null;
            if (!t) { return; }
            ev.preventDefault();
            pvOpen(t.getAttribute('data-pv-url'), t.getAttribute('data-pv-name'));
        });
        document.addEventListener('keydown', function (ev) {
            if (ppEscKey(ev) && document.getElementById('pp-pv')) { pvClose(); }
        });
        // a link to an issue in a Markdown file moves the page behind the window: the window makes way
        window.addEventListener('hashchange', pvClose);
        })();
    }
