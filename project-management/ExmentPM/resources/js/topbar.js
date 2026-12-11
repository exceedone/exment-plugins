// ExmentPM: the script of the top bar (was inline in _topbar.blade.php: sent with every page, never cached).
// Run by the file when it is read, and again by the page for each page pjax swaps in: pjax does
// not run a script file it has read already, so before this a page opened through pjax had a
// top bar that did nothing (1.13.0 to 1.13.1). Once per bar.
(window.PmTopbarBoot = function () {
    var bar = document.getElementById('pp-top');
    if (!bar || bar.getAttribute('data-pp-booted') === '1') { return; }
    bar.setAttribute('data-pp-booted', '1');
    // what differs by person and language comes from the page (#pp-topbar-data); this file is cached
    var TB = {};
    try { TB = JSON.parse(document.getElementById('pp-topbar-data').textContent || '{}'); } catch (e) { TB = {}; }

    // The admin layout declares no icon of its own, so the browser falls
    // back to /favicon.ico - and the file Laravel ships there is empty, so
    // nothing ever caches and every screen switch on these pages (a hash
    // change counts as a navigation) asks the server for it again. One
    // inline icon, declared once, ends the round trips.
    if (!document.querySelector('link[rel~="icon"]')) {
        var icon = document.createElement('link');
        icon.rel = 'icon';
        icon.type = 'image/svg+xml';
        icon.href = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3E"
            + "%3Crect width='16' height='16' rx='3' fill='%234cae93'/%3E"
            + "%3Cpath d='M3.5 4.5h9v2h-9zm0 3h9v2h-9zm0 3h5.5v2h-5.5z' fill='%23ffffff'/%3E%3C/svg%3E";
        document.head.appendChild(icon);
    }

    // Text on the site's accent (保存, 送信, 「← 課題一覧」, 「＋ 課題を追加」): white on the
    // classic green accent is 2.67:1, under the 4.5:1 normal text needs (WCAG AA). When
    // the accent is too light for the text on it, those buttons are filled with a shade
    // of it just dark enough (--bl-accent-fill, and --bl-accent-fill-d under the pointer);
    // an accent that reads well already (Modern blue) is left as it is, and so is
    // everything else drawn in the accent (borders, lines, links).
    function ppRgb(s) {
        var m = String(s || '').match(/^rgba?\(\s*([\d.]+)[,\s]+([\d.]+)[,\s]+([\d.]+)/);
        return m ? [Number(m[1]), Number(m[2]), Number(m[3])] : null;
    }
    function ppLum(c) {
        var ch = c.map(function (v) {
            v = v / 255;
            return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
        });
        return 0.2126 * ch[0] + 0.7152 * ch[1] + 0.0722 * ch[2];
    }
    function ppContrast(a, b) {
        var x = ppLum(a), y = ppLum(b);
        return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
    }
    // null: the accent is fine as it is. Else the fill and its hover, mixed toward
    // black under light text (toward white under dark text) in small steps.
    function ppAccentFill(accent, text) {
        if (ppContrast(accent, text) >= 4.5) { return null; }
        var to = ppLum(text) > 0.4 ? 0 : 255;
        var mix = function (t) { return accent.map(function (v) { return Math.round(v + (to - v) * t); }); };
        for (var i = 1; i <= 50; i++) {
            var c = mix(i / 50);
            if (ppContrast(c, text) >= 4.5) { return { fill: c, hover: mix(Math.min(1, i / 50 + 0.12)) }; }
        }
        return null;
    }
    function ppAccentFit(host) {
        var probe = document.createElement('span');
        probe.style.display = 'none';
        host.appendChild(probe);
        probe.style.color = 'var(--bl-accent,var(--exm-ui-accent,#4caf93))';
        var accent = ppRgb(window.getComputedStyle(probe).color);
        probe.style.color = 'var(--bl-on-accent,var(--exm-ui-on-accent,#fff))';
        var text = ppRgb(window.getComputedStyle(probe).color);
        host.removeChild(probe);
        var f = accent && text ? ppAccentFill(accent, text) : null;
        var html = document.documentElement.style;
        if (f) {
            html.setProperty('--bl-accent-fill', 'rgb(' + f.fill.join(',') + ')');
            html.setProperty('--bl-accent-fill-d', 'rgb(' + f.hover.join(',') + ')');
        } else {
            html.removeProperty('--bl-accent-fill');
            html.removeProperty('--bl-accent-fill-d');
        }
    }
    try {
        ppAccentFit(bar);
        var ppDarkMq = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
        if (ppDarkMq && !window.__ppAccentMq) {
            window.__ppAccentMq = true;
            // once per window: a page swapped in by pjax has its own bar, looked up again
            var refit = function () { var b = document.getElementById('pp-top'); if (b) { ppAccentFit(b); } };
            if (ppDarkMq.addEventListener) { ppDarkMq.addEventListener('change', refit); } else if (ppDarkMq.addListener) { ppDarkMq.addListener(refit); }
        }
    } catch (e) { /* the accent as it is */ }

    // the portal as an installable web app. The manifest and the worker are
    // routes of the plugin, so their scope is the portal only; taken off again when it is off.
    // Not what the page needs first: the manifest, the icon and the worker are each a request
    // to the server, so they are asked a while after the page has loaded and the browser is
    // idle, not at the same time as the page's own data.
    var ppPwa = function (P) {
        if (!P || !('serviceWorker' in navigator)) { return; }
        if (P.off) {
            navigator.serviceWorker.getRegistrations().then(function (list) {
                list.forEach(function (r) { if (r.scope === P.scope) { r.unregister(); } });
            }).catch(function () {});
            return;
        }
        var head = function (rel, href, extra) {
            if (document.querySelector('link[rel="' + rel + '"]')) { return; }
            var l = document.createElement('link');
            l.rel = rel;
            l.href = href;
            if (extra) { Object.keys(extra).forEach(function (k) { l.setAttribute(k, extra[k]); }); }
            document.head.appendChild(l);
        };
        // the manifest is behind the login: the browser fetches it without cookies unless told so
        head('manifest', P.manifest, { crossorigin: 'use-credentials' });
        head('apple-touch-icon', P.icon);
        if (!document.querySelector('meta[name="theme-color"]')) {
            var m = document.createElement('meta');
            m.name = 'theme-color';
            m.content = P.theme;
            document.head.appendChild(m);
        }
        navigator.serviceWorker.register(P.sw, { scope: P.scope }).catch(function () {});
        // 「ホーム画面に追加」: the browser's own prompt when it offered one, else how to on iOS
        var btn = document.querySelector('.pp-pwa-install');
        var standalone = window.matchMedia && window.matchMedia('(display-mode: standalone)').matches || /** @type {any} */ (navigator).standalone === true;
        if (!btn || standalone) { return; }
        var ios = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        if (ios) { btn.hidden = false; }
        window.addEventListener('beforeinstallprompt', function (ev) {
            ev.preventDefault();
            window.__ppInstall = ev;
            btn.hidden = false;
        });
        btn.addEventListener('click', function () {
            var ev = window.__ppInstall;
            if (ev) {
                ev.prompt();
                ev.userChoice.then(function () { window.__ppInstall = null; btn.hidden = true; }).catch(function () {});
            } else {
                window.alert(TB.iosHelp);
            }
        });
    };
    (function (run) {
        var later = function () {
            setTimeout(function () {
                if (window.requestIdleCallback) { window.requestIdleCallback(run, { timeout: 5000 }); } else { run(); }
            }, 3000);
        };
        if (document.readyState === 'complete') { later(); } else { window.addEventListener('load', later); }
    })(function () { ppPwa(TB.pwa); });

    var LANG = TB.lang;

    // Web Push: 「この端末に通知する」 asks the browser's permission and keeps this browser's
    // subscription on the server; again, it stops (removed on the server at once). A
    // subscription made with an older key of the site (「鍵を再生成」) counts as off.
    (function () {
        var item = document.querySelector('.pp-push-toggle');
        if (!item || !('serviceWorker' in navigator)) { return; }
        var standalone = window.matchMedia && window.matchMedia('(display-mode: standalone)').matches || /** @type {any} */ (navigator).standalone === true;
        var ios = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        if (!('PushManager' in window) || !('Notification' in window)) {
            // iPhone / iPad: only the app added to the home screen can take notices
            if (ios && !standalone) {
                item.hidden = false;
                item.addEventListener('click', function () { window.alert(LANG.push_ios); });
            }
            return;
        }
        var key = item.getAttribute('data-key');
        var url = item.getAttribute('data-url');
        function bytes(s) {
            var b = atob(s.replace(/-/g, '+').replace(/_/g, '/') + '==='.slice((s.length + 3) % 4));
            var out = new Uint8Array(b.length);
            for (var i = 0; i < b.length; i++) { out[i] = b.charCodeAt(i); }
            return out;
        }
        // no key yet (the site's first time): the push route makes it when someone turns this on
        var keyBytes = key ? bytes(key) : null;
        function sameKey(sub) {
            var k = sub && sub.options && sub.options.applicationServerKey;
            if (!k || !keyBytes) { return false; }
            var a = new Uint8Array(k);
            if (a.length !== keyBytes.length) { return false; }
            for (var i = 0; i < a.length; i++) { if (a[i] !== keyBytes[i]) { return false; } }
            return true;
        }
        function call(action, sub) {
            var token = document.querySelector('meta[name="csrf-token"]');
            return fetch(url, {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token ? token.getAttribute('content') : '' },
                body: JSON.stringify({ action: action, subscription: sub ? sub.toJSON() : null })
            }).then(function (r) { return r.json().catch(function () { return null; }); });
        }
        function show(on) {
            item.setAttribute('aria-checked', on ? 'true' : 'false');
            item.querySelector('i').className = 'fa ' + (on ? 'fa-check' : 'fa-fw');
            item.hidden = false;
        }
        var busy = false;
        navigator.serviceWorker.ready.then(function (reg) {
            return reg.pushManager.getSubscription().then(function (sub) {
                if (sub && !sameKey(sub)) { return sub.unsubscribe().then(function () { return false; }); }
                if (!sub || Notification.permission !== 'granted') { return false; }
                // The server said "kept" a moment ago (an earlier page of this tab): not asked
                // again on every page - switching projects is a page each time.
                var stateKey = 'pp-push-on:' + url + ':' + sub.endpoint;
                try {
                    var t = Number(sessionStorage.getItem(stateKey) || 0);
                    if (t && Date.now() - t >= 0 && Date.now() - t < 600000) { return true; }
                } catch (e) { /* none */ }
                return call('state', sub).then(function (j) {
                    try {
                        if (j && j.ok && j.on) { sessionStorage.setItem(stateKey, String(Date.now())); } else { sessionStorage.removeItem(stateKey); }
                    } catch (e) { /* full or blocked */ }
                    // kept for someone else (a shared browser, another person signed in before),
                    // or removed on the server: this browser stops taking the notices
                    if (j && j.ok && !j.on) {
                        return sub.unsubscribe().then(function () { return false; }, function () { return false; });
                    }
                    return !!(j && j.on);
                });
            }).then(function (on) {
                show(on);
                item.addEventListener('click', function () {
                    if (busy) { return; }
                    busy = true;
                    // turned on or off here: the next page asks the server again
                    try {
                        Object.keys(sessionStorage).forEach(function (k) {
                            if (k.indexOf('pp-push-on:') === 0) { sessionStorage.removeItem(k); }
                        });
                    } catch (e) { /* none */ }
                    var done = function () { busy = false; };
                    if (item.getAttribute('aria-checked') === 'true') {
                        reg.pushManager.getSubscription().then(function (sub) {
                            return sub ? call('unsubscribe', sub).then(function () { return sub.unsubscribe(); }) : null;
                        }).then(function () { show(false); }).catch(function () { window.alert(LANG.push_failed); }).then(done);
                        return;
                    }
                    Notification.requestPermission().then(function (perm) {
                        if (perm !== 'granted') { window.alert(LANG.push_denied); return; }
                        return reg.pushManager.getSubscription().then(function (old) {
                            return old ? old.unsubscribe() : null;
                        }).then(function () {
                            return keyBytes ? keyBytes : call('key', null).then(function (j) {
                                if (!j || !j.ok || !j.key) { throw new Error('key'); }
                                keyBytes = bytes(j.key);
                                return keyBytes;
                            });
                        }).then(function (k) {
                            return reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: k });
                        }).then(function (sub) {
                            return call('subscribe', sub).then(function (j) {
                                if (j && j.ok) { show(true); return; }
                                sub.unsubscribe();
                                window.alert(j && j.message ? j.message : LANG.push_failed);
                            });
                        });
                    }).catch(function () { window.alert(LANG.push_failed); }).then(done);
                });
            });
        }).catch(function () {});
    })();
    // The issue screen keeps 最近見た per person under this key (recentPush).
    var RECENT_KEY = TB.recentKey;

    function span(cls, text) {
        var s = document.createElement('span');
        s.className = cls;
        s.textContent = String(text == null ? '' : text);
        return s;
    }
    // The subject of an issue in a menu, with its parent issue small above it when there is one
    // (key and a short subject). Text only: the whole line is the link to the issue.
    function subjectWithParent(subject, pk, ps) {
        if (!pk) { return span('nm', subject); }
        var nm = document.createElement('span');
        nm.className = 'nm pp-top-wpa';
        var pa = span('pp-top-pa', '');
        var sr = span('pp-top-sr', String(LANG.parent || '') + ': ');
        var ic = document.createElement('i');
        ic.className = 'fa fa-level-up';
        ic.setAttribute('aria-hidden', 'true');
        pa.appendChild(sr);
        pa.appendChild(ic);
        pa.appendChild(document.createTextNode(' '));
        pa.appendChild(span('k', pk));
        pa.appendChild(document.createTextNode(String(ps == null ? '' : ps)));
        nm.appendChild(pa);
        nm.appendChild(span('t', subject));
        return nm;
    }

    // ---- the notices: mail / Teams ---------------------------
    bar.querySelectorAll('.pp-notify-by').forEach(function (item) {
        item.addEventListener('click', function (ev) {
            ev.preventDefault();
            var menu = item.closest('[data-notify-by]');
            var token = document.querySelector('meta[name="csrf-token"]');
            fetch(menu.getAttribute('data-notify-by'), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': token ? token.getAttribute('content') : '',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ notify_by: item.getAttribute('data-choice') })
            }).then(function (r) {
                if (!r.ok) { throw new Error(/** @type {any} */ (r.status)); }
                menu.querySelectorAll('.pp-notify-by').forEach(function (other) {
                    var on = other === item;
                    other.setAttribute('aria-checked', on ? 'true' : 'false');
                    var icon = other.querySelector('i');
                    if (icon) { icon.className = 'fa ' + (on ? 'fa-check' : 'fa-fw'); }
                });
                if (window.toastr) { window.toastr.success(TB.teamsSaved); }
            }).catch(function () {
                if (window.toastr) { window.toastr.error('Error'); }
            });
        });
    });

    // ---- dropdowns ----------------------------------------------------
    function closeMenus() {
        bar.querySelectorAll('.pp-top-dd').forEach(function (dd) {
            var menu = dd.querySelector('.pp-top-menu');
            var btn = dd.querySelector('button');
            if (menu) { menu.hidden = true; }
            if (btn) { btn.setAttribute('aria-expanded', 'false'); }
        });
    }
    function closeAll() {
        closeMenus();
        hideResults();
    }
    // A chosen menu entry may only change the hash of the page already
    // open, and then nothing reloads - so the menu closes itself.
    bar.addEventListener('click', function (ev) {
        if (ev.target.closest('.pp-top-menu a')) { closeAll(); }
    });
    bar.querySelectorAll('.pp-top-dd > button').forEach(function (btn) {
        // Start fetching the project list as soon as the pointer is on its
        // button, so the answer is usually there by the time of the click.
        if (btn.parentElement.querySelector('.pp-top-menu[data-projects]')) {
            ['pointerenter', 'focus', 'touchstart'].forEach(function (type) {
                btn.addEventListener(type, function () { loadProjects(); }, { passive: true });
            });
        }
        btn.addEventListener('click', function (ev) {
            ev.stopPropagation();
            var menu = btn.parentElement.querySelector('.pp-top-menu');
            var wasOpen = menu && !menu.hidden;
            closeAll();
            if (menu && !wasOpen) {
                if (menu.hasAttribute('data-recent')) { fillRecent(menu); }
                if (menu.hasAttribute('data-notices')) { loadNotices(menu); }
                menu.hidden = false;
                btn.setAttribute('aria-expanded', 'true');
                if (menu.hasAttribute('data-projects')) {
                    fitProjectList();
                    loadProjects();
                    // Backlog opens this menu with the cursor already in the
                    // filter box, which is what makes it a switcher rather
                    // than a list you have to aim at.
                    if (pjQ) { pjQ.focus(); pjQ.select(); }
                }
            }
        });
    });
    // The answer is usually back before the menu is asked for, so opening it
    // shows the panel rather than a spinner.
    var pjMenu = bar.querySelector('[data-projects]');
    if (pjMenu) {
        pjMenu.parentElement.querySelector('button').addEventListener('mouseenter', loadProjects);
    }
    // pjax swaps the bar out but leaves these document listeners behind;
    // each new page binds its own set, so stale ones stand down here
    // instead of piling up one copy per page visited.
    function alive() { return document.getElementById('pp-top') === bar; }
    document.addEventListener('click', function onDocClick(ev) {
        if (!alive()) { document.removeEventListener('click', onDocClick); return; }
        if (!ev.target.closest('#pp-top')) { closeAll(); }
    });
    document.addEventListener('keydown', function onDocKey(ev) {
        if (!alive()) { document.removeEventListener('keydown', onDocKey); return; }
        if ((ev.key === 'Escape' && !ev.isComposing && ev.keyCode !== 229)) { closeAll(); }
    });

    // ---- UX-D: the phone's one-line bar (M2) ---------------------------
    // ☰ shows the entries a phone keeps out of the first line under it; 🔍
    // opens the search box on a line of its own.
    function flip(cls, btn, on) {
        on = on === undefined ? !bar.classList.contains(cls) : !!on;
        bar.classList.toggle(cls, on);
        if (btn) { btn.setAttribute('aria-expanded', on ? 'true' : 'false'); }
        return on;
    }
    var burger = bar.querySelector('.pp-top-burger');
    var stgl = bar.querySelector('.pp-top-stgl');
    if (burger) {
        burger.addEventListener('click', function (ev) {
            ev.stopPropagation();
            closeAll();
            flip('pp-top-sopen', stgl, false);
            flip('pp-top-more', burger);
        });
    }
    if (stgl) {
        stgl.addEventListener('click', function (ev) {
            ev.stopPropagation();
            flip('pp-top-more', burger, false);
            if (flip('pp-top-sopen', stgl) && q) { q.focus(); }
        });
    }
    // M3: the project's name opens this list, from the project page.
    window.ppTopOpenProjects = function () {
        if (!alive()) { return; }
        var btn = pjMenu ? pjMenu.parentElement.querySelector('button') : null;
        if (!btn) { return; }
        if (bar.getBoundingClientRect().top < 0 && bar.scrollIntoView) { bar.scrollIntoView({ block: 'start' }); }
        if (pjMenu.hidden) { btn.click(); }
    };
    // The bell: the person's own newest notices, in a menu (a sheet on a
    // phone). Its count follows Exment's bell while that one is on the page, and the list's
    // own count once the list was opened.
    var pmBell = bar.querySelector('.pp-top-bell');
    function setBellCount(count) {
        var n = pmBell ? pmBell.querySelector('.n') : null;
        count = String(count == null ? '' : count).trim();
        if (n) { n.textContent = count; n.hidden = count === '' || count === '0'; }
    }
    function syncBell() {
        if (!pmBell || !alive()) { return; }
        var ex = document.querySelector('.navbar-notify .container-notify');
        // Exment takes its badge off and puts it back with the new count; none means none unread
        if (ex) {
            var label = ex.querySelector('.label');
            setBellCount(label ? label.textContent : '');
        }
    }
    // The unread count of the bell, kept a minute for the next page of this tab.
    var NTC_COUNT_MS = 60000;
    function ntcCountKey(url) { return 'pp-ntc-count:' + url; }
    function ntcCountRead(url) {
        try {
            var hit = JSON.parse(sessionStorage.getItem(ntcCountKey(url)) || 'null');
            if (hit && typeof hit.t === 'number' && Date.now() - hit.t >= 0 && Date.now() - hit.t < NTC_COUNT_MS) { return hit.n; }
        } catch (e) { /* none */ }
        return null;
    }
    function ntcCountWrite(url, n) {
        try { sessionStorage.setItem(ntcCountKey(url), JSON.stringify({ t: Date.now(), n: n })); } catch (e) { /* full or blocked */ }
    }
    function loadNotices(menu) {
        var list = menu.querySelector('.pp-ntc-list');
        var readAll = menu.querySelector('.pp-ntc-readall');
        fetch(menu.getAttribute('data-notices'), { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (j) {
                if (!j || !j.ok) { throw new Error('notices'); }
                list.textContent = '';
                (j.items || []).forEach(function (it) {
                    var a = document.createElement('a');
                    a.className = 'pp-ntc' + (it.read ? '' : ' unread');
                    a.href = String(it.url || '');
                    // a notice of an issue: a plain click opens it over the page (issue-panel.js)
                    if (it.issue) { a.setAttribute('data-pp-issue-follow', '1'); }
                    var dot = document.createElement('span');
                    dot.className = 'dot';
                    var b = document.createElement('span');
                    b.className = 'b';
                    b.appendChild(span('s', it.subject));
                    b.appendChild(span('at', it.at));
                    a.appendChild(dot);
                    a.appendChild(b);
                    list.appendChild(a);
                });
                if (!(j.items || []).length) {
                    var d = document.createElement('div');
                    d.className = 'pp-top-none';
                    d.textContent = LANG.ntc_none;
                    list.appendChild(d);
                }
                setBellCount(j.unread);
                ntcCountWrite(menu.getAttribute('data-notices'), j.unread);
                if (readAll) { readAll.hidden = !(j.unread > 0); }
            })
            .catch(function () {
                list.textContent = '';
                var d = document.createElement('div');
                d.className = 'pp-top-none';
                d.textContent = LANG.ntc_fail;
                list.appendChild(d);
            });
    }
    (function () {
        var menu = bar.querySelector('.pp-top-notices');
        if (!menu) { return; }
        // the menu's own buttons do not close it (the bar closes menus on a click elsewhere)
        menu.addEventListener('click', function (ev) {
            if (!ev.target.closest('a')) { ev.stopPropagation(); return; }
            // opening a notice marks it read: the next page asks for the count again
            try { sessionStorage.removeItem(ntcCountKey(menu.getAttribute('data-notices'))); } catch (e) { /* none */ }
            // opened over this page (the panel took the click): read here too, one less on the bell
            var ntc = ev.target.closest('a.pp-ntc.unread');
            if (ntc && ev.defaultPrevented) {
                ntc.classList.remove('unread');
                var badge = pmBell ? pmBell.querySelector('.n') : null;
                var left = badge ? parseInt(badge.textContent, 10) : NaN;
                if (!isNaN(left) && left > 0) { setBellCount(left - 1); }
            }
        });
        var close = menu.querySelector('.pp-ntc-close');
        if (close) { close.addEventListener('click', function () { closeAll(); }); }
        var readAll = menu.querySelector('.pp-ntc-readall');
        if (readAll) {
            readAll.addEventListener('click', function () {
                var token = document.querySelector('meta[name="csrf-token"]');
                readAll.disabled = true;
                fetch(menu.getAttribute('data-notices') + '/read-all', {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token ? token.getAttribute('content') : '' }
                }).then(function (r) { return r.ok ? r.json() : null; }).then(function (j) {
                    readAll.disabled = false;
                    if (!j || !j.ok) { return; }
                    menu.querySelectorAll('.pp-ntc.unread').forEach(function (a) { a.classList.remove('unread'); });
                    readAll.hidden = true;
                    setBellCount(0);
                    ntcCountWrite(menu.getAttribute('data-notices'), 0);
                    var exLabel = document.querySelector('.navbar-notify .container-notify .label');
                    if (exLabel) { exLabel.textContent = ''; }
                }).catch(function () { readAll.disabled = false; });
            });
        }
    })();
    syncBell();
    // A Web Push notice opens the portal with ?notices=1: the bell's list, opened
    (function () {
        if (!pmBell || !/[?&]notices=1(&|$)/.test(location.search)) { return; }
        if (window.history && history.replaceState) {
            history.replaceState(history.state, '', location.pathname + location.search.replace(/([?&])notices=1(&|$)/, '$1').replace(/[?&]$/, '') + location.hash);
        }
        setTimeout(function () { if (pmBell.getAttribute('aria-expanded') !== 'true') { pmBell.click(); } }, 0);
    })();
    // The count on the bell when the page opens. Where Exment's own bell is on the page it
    // already asks the server (and shares the answer between tabs): the count is taken from it
    // (syncBell, and the observer below), not asked a second time on every page. Without it,
    // asked once the page is drawn, and an answer younger than a minute is reused, so switching
    // between projects does not ask again each time.
    (function () {
        var menu = bar.querySelector('.pp-top-notices');
        var url = menu ? menu.getAttribute('data-notices') : '';
        if (!url || !pmBell) { return; }
        if (document.querySelector('.navbar-notify .container-notify')) { return; }
        var hit = ntcCountRead(url);
        if (hit !== null) { setBellCount(hit); return; }
        var idle = window.requestIdleCallback
            ? function (fn) { window.requestIdleCallback(fn, { timeout: 1500 }); }
            : function (fn) { setTimeout(fn, 300); };
        idle(function () {
            if (!alive()) { return; }
            fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (j) {
                    if (!j || !j.ok) { return; }
                    ntcCountWrite(url, j.unread);
                    if (alive()) { setBellCount(j.unread); }
                })
                .catch(function () {});
        });
    })();
    window.addEventListener('resize', function onBellResize() {
        if (!alive()) { window.removeEventListener('resize', onBellResize); return; }
        syncBell();
    });
    (function () {
        var li = document.querySelector('.navbar-notify');
        if (!li || !window.MutationObserver || !pmBell) { return; }
        var mo = new MutationObserver(function () { if (!alive()) { mo.disconnect(); return; } syncBell(); });
        mo.observe(li, { childList: true, subtree: true, characterData: true });
    })();

    // ---- recently viewed ----------------------------------------------
    // Same pp_recent record the dashboard tab reads, same rule: strings out
    // of localStorage go through textContent, never through markup.
    function fillRecent(menu) {
        var entries = [];
        try { entries = JSON.parse(localStorage.getItem(RECENT_KEY) || '[]'); } catch (e) { entries = []; }
        if (!Array.isArray(entries)) { entries = []; }
        menu.textContent = '';
        var shown = 0;
        entries.slice(0, 12).forEach(function (e) {
            if (!e || !e.u) { return; }
            var a = document.createElement('a');
            a.className = 'pp-top-mi';
            a.href = String(e.u);
            a.title = String(e.s || '');
            a.appendChild(span('cd', e.k));
            a.appendChild(subjectWithParent(e.s, e.pk, e.ps));
            a.appendChild(span('pj', e.p));
            menu.appendChild(a);
            shown++;
        });
        if (!shown) {
            var d = document.createElement('div');
            d.className = 'pp-top-none';
            d.textContent = LANG.no_recent;
            menu.appendChild(d);
        }
    }

    // ---- project menu -------------------------------------------------
    // The dashboard's project panel, fetched once per page. Until it lands
    // the plain server rendered list stands in, so the menu is never empty
    // and a failed fetch costs nothing.
    var pjQ = document.getElementById('pp-pjm-q');
    var pjList = document.getElementById('pp-pjm-list');
    var pjClear = document.getElementById('pp-pjm-clear');
    var pjState = { done: false, busy: false, table: '' };

    // The menu used to open on the plain server-rendered list and redraw a
    // moment later, once the fetch landed - a flash of an unstyled list. The
    // last answer is kept for this tab (sessionStorage, 10 minutes) and drawn
    // straight away; the fetch still runs and redraws only if it differs.
    var PJ_CACHE_MS = 10 * 60 * 1000;
    var PJ_FRESH_MS = 60 * 1000;
    function pjCacheKey(url) { return 'pp_pjm:' + url; }
    function pjCacheRead(url) {
        try {
            var hit = JSON.parse(sessionStorage.getItem(pjCacheKey(url)) || 'null');
            if (hit && hit.t && Date.now() - hit.t < PJ_CACHE_MS && hit.j && Array.isArray(hit.j.items)) { return hit; }
        } catch (e) { /* ignore */ }
        return null;
    }
    function pjApply(json) {
        pjState.table = String((json && json.table) || '');
        pjState.reorderUrl = String((json && json.reorder_url) || '');
        paintProjects((json && Array.isArray(json.items)) ? json.items : []);
    }
    function loadProjects() {
        if (pjState.done || pjState.busy || !pjList) { return; }
        var url = bar.getAttribute('data-projects-url');
        if (!url) { return; }
        var cached = pjState.painted ? null : pjCacheRead(url);
        if (cached) { pjApply(cached.j); pjState.painted = JSON.stringify(cached.j); }
        // Switching projects is a page each time, and each page used to ask for the list again
        // as soon as the pointer reached the menu. An answer younger than PJ_FRESH_MS is used as it
        // is; an older one is drawn and asked again, as before.
        if (cached && Date.now() - cached.t >= 0 && Date.now() - cached.t < PJ_FRESH_MS) {
            pjState.done = true;
            return;
        }
        pjState.busy = true;
        fetch(url, {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) {
            if (!r.ok) { throw new Error(/** @type {any} */ (r.status)); }
            return r.json();
        }).then(function (json) {
            pjState.done = true;
            var text = JSON.stringify(json || {});
            try { sessionStorage.setItem(pjCacheKey(url), JSON.stringify({ t: Date.now(), j: json })); } catch (e) { /* ignore */ }
            if (pjState.painted !== text) { pjApply(json); }
            pjState.painted = text;
        }).catch(function () {
            // Leave the plain list alone - it links to the same projects.
        }).then(function () {
            pjState.busy = false;
        });
    }

    function el(tag, cls, text) {
        var node = document.createElement(tag);
        if (cls) { node.className = cls; }
        if (text != null) { node.textContent = String(text); }
        return node;
    }
    function ico(cls) {
        var i = document.createElement('i');
        i.className = cls;
        return i;
    }
    function count(template, n) {
        return String(template).replace(':count', String(n));
    }

    function paintProjects(items) {
        var current = bar.getAttribute('data-current') || '';
        pjList.textContent = '';
        if (!items.length) {
            // data-find="" never matches a keyword, so typing hides this and
            // leaves only the "nothing matches" line rather than both.
            var none = el('div', 'pp-top-none', LANG.no_projects);
            none.setAttribute('data-find', '');
            pjList.appendChild(none);
        } else {
            items.forEach(function (p) {
                var r = projectRow(p, current);
                if (pjState.reorderUrl) { makeDraggable(r, p); }
                pjList.appendChild(r);
            });
        }
        addFoldToggles();
        filterProjects();
    }

    // ---- folding the project tree (▼/▶, すべて開く・すべて閉じる) ----
    var PJ_FOLD_KEY = 'pmportal.pjfold';
    var pjFold = {};
    try {
        var pjFoldSaved = JSON.parse(localStorage.getItem(PJ_FOLD_KEY) || '[]');
        if (Array.isArray(pjFoldSaved)) { pjFoldSaved.forEach(function (id) { pjFold[String(id)] = true; }); }
    } catch (e) { /* ignore */ }
    function pjFoldSave() {
        try { localStorage.setItem(PJ_FOLD_KEY, JSON.stringify(Object.keys(pjFold))); } catch (e) { /* ignore */ }
    }
    function pjRows() { return pjList ? pjList.querySelectorAll('.pp-pjm-row[data-id]') : []; }
    // The list runs down to the bottom of the window, less what sits under
    // it in the menu (the add-project line) and a little air.
    function fitProjectList() {
        if (!pjList) { return; }
        var menu = pjList.closest('.pp-top-menu');
        if (!menu || menu.hidden) { return; }
        var below = menu.getBoundingClientRect().bottom - pjList.getBoundingClientRect().bottom;
        var room = window.innerHeight - pjList.getBoundingClientRect().top - below - 12;
        pjList.style.maxHeight = Math.max(160, Math.floor(room)) + 'px';
    }
    window.addEventListener('resize', fitProjectList);
    function paintToggle(b) {
        var shut = !!pjFold[b.getAttribute('data-tgl')];
        b.textContent = (shut ? '▶' : '▼');
        b.setAttribute('aria-expanded', shut ? 'false' : 'true');
        b.title = shut ? LANG.fold_open : LANG.fold_close;
    }
    function addFoldToggles() {
        var kids = {};
        pjRows().forEach(function (r) {
            var pid = r.getAttribute('data-parent');
            if (pid && Number(r.getAttribute('data-depth') || 0) > 0) { kids[pid] = (kids[pid] || 0) + 1; }
        });
        var any = false;
        pjRows().forEach(function (r) {
            var id = r.getAttribute('data-id'), n = kids[id];
            if (!n) { r.removeAttribute('data-kids'); return; }
            any = true;
            r.setAttribute('data-kids', String(n));
            var l1 = r.querySelector('.l1');
            if (!l1 || l1.querySelector('.pp-pjm-tgl')) { return; }
            var b = el('button', 'pp-pjm-tgl');
            b.type = 'button';
            b.setAttribute('data-tgl', id);
            paintToggle(b);
            l1.insertBefore(b, l1.firstChild);
        });
        var ctl = document.getElementById('pp-pjm-fold');
        if (ctl) { ctl.hidden = !any; }
    }
    // rows under a folded parent; ignored while a keyword is typed, so a
    // search still finds a project whose parent is closed
    function foldHidden() {
        var hide = {}, cut = -1;
        pjRows().forEach(function (r) {
            var d = Number(r.getAttribute('data-depth') || 0);
            if (cut >= 0 && d > cut) { hide[r.getAttribute('data-id')] = true; return; }
            cut = (r.getAttribute('data-kids') && pjFold[r.getAttribute('data-id')]) ? d : -1;
        });
        return hide;
    }
    if (pjList) {
        pjList.addEventListener('click', function (ev) {
            var b = ev.target.closest('.pp-pjm-tgl');
            if (!b) { return; }
            ev.preventDefault();
            ev.stopPropagation();
            var id = b.getAttribute('data-tgl');
            if (pjFold[id]) { delete pjFold[id]; } else { pjFold[id] = true; }
            pjFoldSave();
            paintToggle(b);
            filterProjects();
        });
        // double-click a ▼/▶: open all or close all (see the issue list)
        pjList.addEventListener('dblclick', function (ev) {
            var b = ev.target.closest('.pp-pjm-tgl');
            if (!b) { return; }
            ev.preventDefault();
            ev.stopPropagation();
            var a = document.getElementById(pjFold[b.getAttribute('data-tgl')] ? 'pp-pjm-open' : 'pp-pjm-close');
            if (a) { a.click(); }
        });
    }
    // Switching project keeps the screen: on a project's 課題 (list or one
    // issue) the next project opens on its 課題 too, and the same for the
    // other tabs every project has. Only the plain project links are
    // changed - the launch links and the gear name their own screen.
    function keptScreen() {
        if (!document.querySelector('.bl-tab[data-scr]')) { return ''; }
        var path = String(location.hash || '').slice(1).split('?')[0];
        if (path === 'issues' || /^issue-/.test(path)) { return 'issues'; }
        if (/^wiki-/.test(path)) { return 'wiki'; }
        return ['board', 'gantt', 'burndown', 'wiki', 'files'].indexOf(path) >= 0 ? path : '';
    }
    function keepScreenOnLink(ev) {
        var a = ev.target.closest('a[href]');
        if (!a || !pjList || !pjList.contains(a) || a.closest('.lc') || a.classList.contains('pp-pjm-gear')) { return; }
        var base = a.getAttribute('data-base');
        if (base === null) {
            base = a.getAttribute('href') || '';
            if (base === '' || base.indexOf('#') >= 0 || base.indexOf('javascript:') === 0) { return; }
            a.setAttribute('data-base', base);
        }
        var screen = keptScreen();
        a.setAttribute('href', screen ? base + '#' + screen : base);
    }
    if (pjList) {
        // The whole line is the target, not just the name. Going through the
        // name's own click keeps keepScreenOnLink and the menu's close in play.
        pjList.addEventListener('click', function (ev) {
            if (ev.target.closest('a,button,input')) { return; }
            var row = ev.target.closest('.pp-pjm-row');
            var nm = row && row.querySelector('a.nm');
            if (nm) { nm.click(); }
        });
        pjList.addEventListener('click', keepScreenOnLink, true);
        pjList.addEventListener('auxclick', keepScreenOnLink, true);
    }
    ['pp-pjm-open', 'pp-pjm-close'].forEach(function (ctlId) {
        var a = document.getElementById(ctlId);
        if (!a) { return; }
        a.addEventListener('click', function (ev) {
            ev.preventDefault();
            ev.stopPropagation();
            pjFold = {};
            if (ctlId === 'pp-pjm-close') {
                pjRows().forEach(function (r) { if (r.getAttribute('data-kids')) { pjFold[r.getAttribute('data-id')] = true; } });
            }
            pjFoldSave();
            if (pjList) { pjList.querySelectorAll('.pp-pjm-tgl').forEach(paintToggle); }
            filterProjects();
        });
    });

    // administrators drag a project among its siblings (same parent);
    // its whole subtree moves with it. The new sibling order is saved through
    // lightapi/reorder (display_order 10, 20, 30...). On failure the menu is
    // reloaded so it never shows an order that was not saved.
    var drag = null;
    function subtree(row) {
        var rows = [row], d = Number(row.getAttribute('data-depth') || 0), n = row.nextElementSibling;
        while (n && Number(n.getAttribute('data-depth') || 0) > d) { rows.push(n); n = n.nextElementSibling; }
        return rows;
    }
    function makeDraggable(row, p) {
        row.setAttribute('draggable', 'true');
        row.setAttribute('data-id', String(p.id));
        row.setAttribute('data-parent', String(p.parent_id || ''));
        row.setAttribute('data-depth', String(Number(p.depth) || 0));
        row.title = LANG.pj_drag;
        row.addEventListener('dragstart', function (ev) {
            drag = row;
            row.classList.add('dragging');
            try { ev.dataTransfer.effectAllowed = 'move'; ev.dataTransfer.setData('text/plain', String(p.id)); } catch (e) { /* ignore */ }
        });
        row.addEventListener('dragend', function () {
            row.classList.remove('dragging');
            pjList.querySelectorAll('.drop-before,.drop-after').forEach(function (x) { x.classList.remove('drop-before', 'drop-after'); });
            drag = null;
        });
        row.addEventListener('dragover', function (ev) {
            if (!drag || drag === row || drag.getAttribute('data-parent') !== row.getAttribute('data-parent')) { return; }
            ev.preventDefault();
            var box = row.getBoundingClientRect(), after = ev.clientY > box.top + box.height / 2;
            row.classList.toggle('drop-after', after);
            row.classList.toggle('drop-before', !after);
        });
        row.addEventListener('dragleave', function () { row.classList.remove('drop-before', 'drop-after'); });
        row.addEventListener('drop', function (ev) {
            if (!drag || drag === row || drag.getAttribute('data-parent') !== row.getAttribute('data-parent')) { return; }
            ev.preventDefault();
            var after = row.classList.contains('drop-after');
            row.classList.remove('drop-before', 'drop-after');
            var moving = subtree(drag), anchor = after ? subtree(row) : [row];
            var ref = after ? anchor[anchor.length - 1].nextElementSibling : anchor[0];
            moving.forEach(function (m) { pjList.insertBefore(m, ref); });
            saveOrder(drag.getAttribute('data-parent'));
        });
    }
    function saveOrder(parentId) {
        var ids = [];
        pjList.querySelectorAll('.pp-pjm-row[data-id]').forEach(function (r) {
            if (r.getAttribute('data-parent') === parentId) { ids.push(Number(r.getAttribute('data-id'))); }
        });
        var token = document.querySelector('meta[name="csrf-token"]');
        // the kept list has the old order: the next page asks again
        try { sessionStorage.removeItem(pjCacheKey(bar.getAttribute('data-projects-url'))); } catch (e) { /* ignore */ }
        fetch(pjState.reorderUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': token ? token.getAttribute('content') : '',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({ ids: ids })
        }).then(function (r) {
            if (!r.ok) { throw new Error(/** @type {any} */ (r.status)); }
        }).catch(function () {
            pjState.done = false;
            loadProjects();
        });
    }

    function projectRow(p, current) {
        var url = String(p.url || '');
        var row = el('div', 'pp-pjm-row' + (p.archived ? ' arch' : '') + (String(p.id) === current ? ' cur' : '') + (p.depth ? ' kid' : ''));
        // children sit indented under their parent (server sends tree order + depth)
        if (p.depth) { row.style.paddingLeft = (14 + 22 * Math.min(Number(p.depth) || 0, 4)) + 'px'; }
        row.setAttribute('data-id', String(p.id));
        row.setAttribute('data-parent', String(p.parent_id || ''));
        row.setAttribute('data-depth', String(Number(p.depth) || 0));
        row.setAttribute('data-find', String((p.name || '') + ' ' + (p.key || '')).toLowerCase());

        var star = el('button', 'pp-pjm-star');
        star.type = 'button';
        star.setAttribute('data-star', String(p.id));
        star.setAttribute('data-url', String(p.star_url || ''));
        star.setAttribute('aria-pressed', p.starred ? 'true' : 'false');
        star.title = p.starred ? LANG.pj_star_on : LANG.pj_star_off;
        star.appendChild(ico('fa ' + (p.starred ? 'fa-star' : 'fa-star-o')));
        row.appendChild(star);

        var main = el('div', 'mn');

        var l1 = el('div', 'l1');
        var name = el('a', 'nm', p.name);
        name.href = url;
        name.title = String(p.name || '');
        l1.appendChild(name);
        if (p.archived) { l1.appendChild(el('span', 'ar', LANG.archived_tag)); }
        // nested rows already show their parent by position; only a top-level
        // row whose parent is not listed keeps the "↪ parent" hint
        if (p.parent && !p.depth) {
            var up = el('span', 'up');
            up.title = LANG.pj_parent;
            up.appendChild(ico('fa fa-level-up fa-rotate-90'));
            up.appendChild(document.createTextNode(' ' + String(p.parent)));
            l1.appendChild(up);
        }
        main.appendChild(l1);
        // Key and status sit in fixed columns right of the name, so they line
        // up from row to row whatever the name's length or indent.
        // An empty slot keeps the column when one is missing.
        var key = el('span', 'cd' + (p.key ? '' : ' none'), p.key || '');
        if (p.key) { key.title = String(p.key); }
        main.appendChild(key);
        var slot = el('span', 'ps');
        if (p.status && p.status.l) {
            var pill = el('span', 'pill', p.status.l);
            pill.style.background = String(p.status.c || '#8a97a3');
            slot.appendChild(pill);
        }
        main.appendChild(slot);

        var meta = el('div', 'mt');
        var track = el('span', 'bar');
        track.title = String(LANG.pj_progress).replace(':percent', String(p.progress || 0));
        var fill = document.createElement('i');
        fill.style.width = String(Math.max(0, Math.min(100, Number(p.progress) || 0))) + '%';
        track.appendChild(fill);
        meta.appendChild(track);
        meta.appendChild(el('span', 'pc', String(p.progress || 0) + '%'));
        meta.appendChild(el('span', 'op', count(LANG.pj_open, p.open || 0)));
        // Always there, empty at zero, so the columns stay put.
        meta.appendChild(el('span', 'od', p.overdue > 0 ? count(LANG.pj_overdue, p.overdue) : ''));
        meta.appendChild(el('span', 'mi', p.mine > 0 ? count(LANG.pj_mine, p.mine) : ''));
        main.appendChild(meta);

        // No launch line any more: one project per line,
        // and the whole line opens it - see the click handler on pjList.
        row.appendChild(main);

        // Backlog keeps プロジェクト設定 on the right of the row rather than
        // in the launch list, and offers it only to who may open it.
        if (p.can_edit) {
            var gear = el('a', 'pp-pjm-gear');
            gear.href = url + '#settings';
            gear.title = LANG.pj_settings;
            gear.setAttribute('aria-label', LANG.pj_settings);
            gear.appendChild(ico('fa fa-cog'));
            row.appendChild(gear);
        }

        return row;
    }

    // Filtering is done on what is already drawn: every project the user may
    // see is in the menu, so a round trip per keystroke would buy nothing.
    function filterProjects() {
        if (!pjList || !pjQ) { return; }
        var kw = pjQ.value.trim().toLowerCase();
        if (pjClear) { pjClear.hidden = kw === ''; }
        var shown = 0;
        var folded = kw === '' ? foldHidden() : {};
        pjList.querySelectorAll('[data-find]').forEach(function (row) {
            var hit = kw === '' || row.getAttribute('data-find').indexOf(kw) >= 0;
            row.hidden = !hit || !!folded[row.getAttribute('data-id')];
            if (hit) { shown++; }
        });
        var none = pjList.querySelector('.pp-pjm-nohit');
        if (shown === 0 && kw !== '') {
            if (!none) {
                none = el('div', 'pp-top-none pp-pjm-nohit', LANG.pj_no_match);
                pjList.appendChild(none);
            }
            none.hidden = false;
        } else if (none) {
            none.hidden = true;
        }
    }

    if (pjQ) {
        pjQ.addEventListener('input', filterProjects);
        pjQ.addEventListener('keydown', function (ev) {
            if ((ev.key === 'Escape' && !ev.isComposing && ev.keyCode !== 229)) {
                if (pjQ.value !== '') { ev.stopPropagation(); pjQ.value = ''; filterProjects(); }
                return;
            }
            if (ev.key !== 'Enter') { return; }
            var first = pjList.querySelector('.pp-pjm-row:not([hidden]) .nm, .pp-top-mi:not([hidden])');
            if (first) { ev.preventDefault(); first.click(); }
        });
    }
    if (pjClear) {
        pjClear.addEventListener('click', function () {
            pjQ.value = '';
            filterProjects();
            pjQ.focus();
        });
    }
    // "プロジェクト横断： 課題の検索" - the bar's own search box is the
    // portal's cross-project search, so the link hands it the cursor.
    var pjFind = document.getElementById('pp-pjm-find');
    if (pjFind) {
        pjFind.addEventListener('click', function () {
            closeAll();
            var box = document.getElementById('pp-top-q');
            if (box) { box.focus(); box.select(); }
        });
    }
    // Starring from the menu, flipped before the answer comes back the way
    // the dashboard panel flips it. The row does not move: reordering the
    // list under the cursor would make the next click land on a stranger.
    if (pjList) {
        pjList.addEventListener('click', function (ev) {
            var btn = ev.target.closest('.pp-pjm-star');
            if (!btn) { return; }
            ev.preventDefault();
            ev.stopPropagation();
            if (btn.disabled) { return; }
            var on = btn.getAttribute('aria-pressed') === 'true';
            var token = document.querySelector('meta[name="csrf-token"]');
            btn.disabled = true;
            paintStar(btn, !on);
            fetch(btn.getAttribute('data-url'), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-CSRF-TOKEN': token ? token.getAttribute('content') : '',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: 'star_type=star&target_type=' + encodeURIComponent(bar.getAttribute('data-project-table') || pjState.table)
                    + '&target_id=' + encodeURIComponent(btn.getAttribute('data-star'))
            }).then(function (r) {
                if (!r.ok) { throw new Error(/** @type {any} */ (r.status)); }
                return r.json();
            }).then(function (j) {
                paintStar(btn, !!j.on);
            }).catch(function () {
                paintStar(btn, on);
            }).then(function () {
                btn.disabled = false;
            });
        });
    }
    function paintStar(btn, state) {
        btn.setAttribute('aria-pressed', state ? 'true' : 'false');
        btn.title = state ? LANG.pj_star_on : LANG.pj_star_off;
        btn.querySelector('i').className = 'fa ' + (state ? 'fa-star' : 'fa-star-o');
    }

    // ---- search -------------------------------------------------------
    var q = document.getElementById('pp-top-q');
    var res = bar.querySelector('.pp-top-res');
    var timer = null;
    var ctrl = null;
    var seq = 0;

    function hideResults() {
        if (res) { res.hidden = true; }
    }
    function noteRow(text) {
        var d = document.createElement('div');
        d.className = 'pp-top-none';
        d.textContent = text;
        res.appendChild(d);
    }
    function render(json) {
        res.textContent = '';
        var items = (json && Array.isArray(json.items)) ? json.items : [];
        if (!items.length) {
            noteRow(LANG.no_results);
        } else {
            items.forEach(function (it) {
                var a = document.createElement('a');
                a.className = 'pp-top-mi';
                a.href = String(it.u || '#');
                a.title = String(it.s || '');
                a.appendChild(span('cd', it.k));
                a.appendChild(subjectWithParent(it.s, it.pa && it.pa.k, it.pa && it.pa.s));
                a.appendChild(span('pj', it.p));
                res.appendChild(a);
            });
            if (json.more) { noteRow(LANG.more_results); }
        }
        res.hidden = false;
    }
    function run() {
        var kw = q.value.trim();
        if (kw.length < 2) { hideResults(); return; }
        if (ctrl) { ctrl.abort(); }
        ctrl = ('AbortController' in window) ? new AbortController() : null;
        var mine = ++seq;
        res.textContent = '';
        noteRow(LANG.searching);
        res.hidden = false;
        fetch(bar.getAttribute('data-search-url') + '?q=' + encodeURIComponent(kw), {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            signal: ctrl ? ctrl.signal : undefined
        }).then(function (r) {
            if (!r.ok) { throw new Error(/** @type {any} */ (r.status)); }
            return r.json();
        }).then(function (json) {
            if (mine === seq) { render(json); }
        }).catch(function (e) {
            if (mine === seq && (!e || e.name !== 'AbortError')) { hideResults(); }
        });
    }
    if (q && res) {
        q.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(run, 250);
        });
        q.addEventListener('focus', function () {
            closeMenus();
            if (res.children.length && q.value.trim().length >= 2) { res.hidden = false; }
        });
        q.addEventListener('keydown', function (ev) {
            var first = res.hidden ? null : res.querySelector('a');
            if (ev.key === 'ArrowDown' && first) { ev.preventDefault(); first.focus(); }
            if (ev.key === 'Enter' && first) { ev.preventDefault(); first.click(); }
            if ((ev.key === 'Escape' && !ev.isComposing && ev.keyCode !== 229)) { hideResults(); q.blur(); }
        });
        res.addEventListener('keydown', function (/** @type {KeyboardEvent} */ ev) {
            if (ev.key !== 'ArrowDown' && ev.key !== 'ArrowUp') { return; }
            var links = Array.prototype.slice.call(res.querySelectorAll('a'));
            var i = links.indexOf(document.activeElement);
            if (i < 0) { return; }
            ev.preventDefault();
            var next = links[i + (ev.key === 'ArrowDown' ? 1 : -1)];
            if (next) { next.focus(); } else if (ev.key === 'ArrowUp') { q.focus(); }
        });

        // Backlog's muscle memory: "/" anywhere on the page jumps to the
        // search box, unless something with its own keyboard is focused.
        document.addEventListener('keydown', function onSlash(ev) {
            if (!alive()) { document.removeEventListener('keydown', onSlash); return; }
            if (ev.key !== '/' || ev.ctrlKey || ev.metaKey || ev.altKey || ev.defaultPrevented) { return; }
            // a project's issue list on screen: "/" is its keyword filter (src/boot.js)
            var listKw = document.getElementById('pp-f-kw');
            if (listKw && listKw.offsetParent !== null) { return; }
            var t = ev.target;
            if (t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' || t.isContentEditable)) { return; }
            ev.preventDefault();
            q.focus();
            q.select();
        });
    }

    // ---- quick add in plain words (the bar's button, or q) ----
    // What the server read is shown under the line as chips; pressing one takes it off (its
    // words go back to the title). Two names that fit as well are asked, never guessed.
    (function () {
        var qa = document.getElementById('pp-qa');
        var qbtn = bar.querySelector('.pp-top-quick');
        if (!qa) { return; }
        var URLS = {}, QL = {};
        try { URLS = JSON.parse(qa.getAttribute('data-urls') || '{}'); QL = JSON.parse(qa.getAttribute('data-lang') || '{}'); } catch (e) { return; }
        var current = qa.getAttribute('data-current') || '';
        var input = qa.querySelector('.pp-qa-in');
        var chipsEl = qa.querySelector('.pp-qa-chips');
        var asksEl = qa.querySelector('.pp-qa-asks');
        var sumEl = qa.querySelector('.pp-qa-sum');
        var msgEl = qa.querySelector('.pp-qa-msg');
        var saveBtn = qa.querySelector('.pp-qa-save');
        var drop = [], picks = {}, pickProject = '', last = null, timer = null, seq = 0, busy = false, added = false, back = null;
        var ICON = { repeat: 'fa-repeat', due: 'fa-calendar', time: 'fa-clock-o', project: 'fa-folder-o', assignee: 'fa-user', priority: 'fa-flag' };

        function h(s) {
            return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
            });
        }
        function dayLabel(ymd) {
            var m = String(ymd || '').match(/^(\d{4})-(\d{2})-(\d{2})$/);
            if (!m) { return String(ymd || ''); }
            var d = new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]));
            var t = QL.today_date ? QL.today_date.split('-') : null;
            var shown = '';
            try { shown = d.toLocaleDateString(QL.locale || undefined, { month: 'numeric', day: 'numeric', weekday: 'short' }); } catch (e) { shown = m[2] + '/' + m[3]; }
            if (t) {
                var today = new Date(Number(t[0]), Number(t[1]) - 1, Number(t[2]));
                var diff = Math.round((/** @type {any} */ (d) - /** @type {any} */ (today)) / 86400000);
                if (diff === 0) { return QL.today + ' ' + shown; }
                if (diff === 1) { return QL.tomorrow + ' ' + shown; }
            }
            return shown;
        }
        function chipText(c) {
            if (c.kind === 'repeat' && c.state !== 'none') {
                // 毎週 月曜 · 12/7 から
                return (c.label || c.text) + (c.first ? ' · ' + String(QL.rep_from || ':date').replace(':date', dayLabel(c.first)) : '');
            }
            if (c.state === 'none' || c.state === 'wait') { return c.label || c.text; }
            if (c.kind === 'due') { return dayLabel(c.value); }
            if (c.kind === 'time') { return String(c.value); }
            if (c.kind === 'project') { return c.state === 'ok' ? c.label : c.text; }
            if (c.kind === 'assignee') { return c.state === 'ok' ? c.label : c.text; }
            if (c.kind === 'priority') { return c.label || c.text; }
            return c.text;
        }
        function render(j) {
            chipsEl.innerHTML = '';
            asksEl.innerHTML = '';
            sumEl.hidden = true;
            if (!j) { saveBtn.disabled = true; return; }
            (j.chips || []).forEach(function (c) {
                var b = document.createElement('button');
                b.type = 'button';
                b.className = 'pp-qa-chip k-' + c.kind + ' s-' + c.state;
                b.title = (c.note ? c.note + '\n' : '') + QL.chip_drop + ' (' + c.text + ')';
                b.innerHTML = (c.kind === 'priority' && c.color ? '<span class="dot" style="background:' + h(c.color) + '"></span>' : '<i class="fa ' + (ICON[c.kind] || 'fa-tag') + '"></i>') +
                    '<span>' + h(chipText(c)) + '</span>';
                b.addEventListener('click', function () {
                    drop.push(c.id);
                    run(true);
                    input.focus();
                });
                chipsEl.appendChild(b);
                if (c.state === 'ask' && c.choices && c.choices.length) {
                    var box = document.createElement('div');
                    box.className = 'pp-qa-ask';
                    box.innerHTML = '<span>' + h(c.text) + ' — ' + h(QL.choose) + '</span>';
                    c.choices.forEach(function (o) {
                        var ob = document.createElement('button');
                        ob.type = 'button';
                        ob.innerHTML = h(o.label) + (o.sub ? '<small>' + h(o.sub) + '</small>' : '');
                        ob.addEventListener('click', function () {
                            if (c.kind === 'project') { pickProject = String(o.id); } else { picks[c.text] = String(o.id); }
                            run(true);
                            input.focus();
                        });
                        box.appendChild(ob);
                    });
                    asksEl.appendChild(box);
                }
            });
            var parts = [];
            if (j.title) { parts.push(h(QL.title_label) + ': <b>' + h(j.title) + '</b>'); }
            if (j.project) { parts.push(h(QL.to) + ': <b>' + h(j.project.name) + '</b>'); }
            if (parts.length) { sumEl.innerHTML = parts.join('　'); sumEl.hidden = false; }
            msgEl.className = 'pp-qa-msg';
            msgEl.textContent = j.message ? j.message : '';
            saveBtn.disabled = !j.can_save;
        }
        function params() {
            return 'text=' + encodeURIComponent(input.value) + '&drop=' + encodeURIComponent(JSON.stringify(drop)) +
                '&pick_users=' + encodeURIComponent(JSON.stringify(picks)) + '&pick_project=' + encodeURIComponent(pickProject) +
                '&current=' + encodeURIComponent(current);
        }
        function run(now) {
            clearTimeout(timer);
            if (!now) { timer = setTimeout(function () { run(true); }, 180); return null; }
            var my = ++seq;
            if (!input.value.trim()) { last = null; render(null); msgEl.textContent = ''; return null; }
            return fetch(URLS.parse + '?' + params(), {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            }).then(function (r) { return r.json(); }).then(function (j) {
                if (my !== seq) { return; }
                last = j;
                render(j);
            }).catch(function () { /* the next key tries again */ });
        }
        function save() {
            if (busy) { return; }
            if (timer) {
                // the line changed since the last preview: read it first
                var p = run(true);
                if (p) { p.then(function () { if (last && last.can_save) { save(); } }); }
                timer = null;
                return;
            }
            if (!last || !last.can_save) { return; }
            busy = true;
            saveBtn.disabled = true;
            saveBtn.textContent = QL.adding;
            var token = document.querySelector('meta[name="csrf-token"]');
            fetch(URLS.add, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token ? token.getAttribute('content') : '' },
                body: JSON.stringify({ text: input.value, drop: JSON.stringify(drop), pick_users: JSON.stringify(picks), pick_project: pickProject, current: current })
            }).then(function (r) {
                return r.json().then(function (j) { return j; }, function () { return { ok: false }; });
            }, function () { return { ok: false }; }).then(function (j) {
                busy = false;
                saveBtn.textContent = QL.add;
                if (j && j.ok) {
                    added = true;
                    input.value = '';
                    drop = []; picks = {}; pickProject = ''; last = null;
                    render(null);
                    msgEl.className = 'pp-qa-msg ok';
                    msgEl.innerHTML = h(j.message) + (j.key ? ' ' + h(j.key) : '') + (j.url ? '<a href="' + h(j.url) + '">' + h(QL.open) + '</a>' : '') +
                        (j.schedule_url ? '<a href="' + h(j.schedule_url) + '"><i class="fa fa-repeat"></i></a>' : '');
                    input.focus();
                    return;
                }
                saveBtn.disabled = !(last && last.can_save);
                msgEl.className = 'pp-qa-msg';
                msgEl.textContent = (j && j.message) || QL.save_failed;
            });
        }
        function openQa() {
            back = document.activeElement;
            qa.hidden = false;
            msgEl.textContent = '';
            input.focus();
            if (input.value.trim()) { run(true); }
        }
        function closeQa() {
            qa.hidden = true;
            if (added) {
                added = false;
                // the views of 今日 / 近日 / 受信箱 read their list again
                try { document.dispatchEvent(new CustomEvent('pp-quick-added')); } catch (e) { /* old browser */ }
            }
            if (back && back.focus) { try { back.focus(); } catch (e) { /* gone */ } }
        }
        window.ppQuickAdd = openQa;
        if (qbtn) { qbtn.addEventListener('click', function (ev) { ev.stopPropagation(); closeAll(); openQa(); }); }
        input.addEventListener('input', function () { run(false); });
        input.addEventListener('keydown', function (/** @type {KeyboardEvent} */ ev) {
            if (ev.key === 'Enter' && !ev.isComposing && ev.keyCode !== 229) { ev.preventDefault(); save(); }
        });
        saveBtn.addEventListener('click', save);
        qa.querySelector('.pp-qa-cancel').addEventListener('click', closeQa);
        qa.querySelector('.pp-qa-head .x').addEventListener('click', closeQa);
        qa.addEventListener('click', function (ev) { if (ev.target === qa) { closeQa(); } });
        qa.addEventListener('keydown', function (ev) {
            if ((ev.key === 'Escape' && !ev.isComposing && ev.keyCode !== 229)) { ev.preventDefault(); ev.stopPropagation(); closeQa(); }
        });
        // q anywhere, unless something with its own keyboard is focused or another dialog is open
        document.addEventListener('keydown', function onQuickKey(ev) {
            if (!alive()) { document.removeEventListener('keydown', onQuickKey); return; }
            if (ev.key !== 'q' || ev.ctrlKey || ev.metaKey || ev.altKey || ev.defaultPrevented || !qa.hidden) { return; }
            var t = ev.target;
            if (t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' || t.isContentEditable)) { return; }
            var other = Array.prototype.some.call(document.querySelectorAll('[aria-modal="true"], .modal.in, .modal.show'), function (el) {
                return el !== qa && !el.hidden && el.offsetParent !== null;
            });
            if (other) { return; }
            ev.preventDefault();
            openQa();
        });
        // g then t / u / i: 今日, 近日, 受信箱 (within a second). The g itself is left to the page:
        // inside a project it is the Gantt tab, which waits a moment for a second key (boot.js).
        var goAt = 0;
        var GO = { t: URLS.today, u: URLS.upcoming, i: URLS.inbox };
        document.addEventListener('keydown', function onGoKey(ev) {
            if (!alive()) { document.removeEventListener('keydown', onGoKey); return; }
            if (ev.ctrlKey || ev.metaKey || ev.altKey || ev.isComposing) { goAt = 0; return; }
            var t = ev.target;
            if (t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' || t.isContentEditable)) { goAt = 0; return; }
            var other = Array.prototype.some.call(document.querySelectorAll('[aria-modal="true"], .modal.in, .modal.show'), function (el) {
                return !el.hidden && el.offsetParent !== null;
            });
            if (other) { goAt = 0; return; }
            var k = String(ev.key || '');
            if (k === 'g') { goAt = Date.now(); return; }
            if (goAt && Date.now() - goAt < 1000 && GO[k]) {
                goAt = 0;
                ev.preventDefault();
                location.href = GO[k];
                return;
            }
            goAt = 0;
        });
    })();

    // ---- ? : the keys of the portal (inside a project, the project's own list adds its keys) ----
    (function () {
        var data = document.getElementById('pp-tkh-data');
        if (!data) { return; }
        var KH = {};
        try { KH = JSON.parse(data.getAttribute('data-keys') || '{}'); } catch (e) { return; }
        function h(s) {
            return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
            });
        }
        function keys(k) {
            // ["g", "t"]: g, then t. "j k": j or k
            if (Array.isArray(k)) {
                return k.map(function (x) { return '<kbd>' + h(x) + '</kbd>'; }).join(' <small>' + h(KH.then || '') + '</small> ');
            }
            return String(k).split(' ').map(function (x) { return '<kbd>' + h(x) + '</kbd>'; }).join(' ');
        }
        var back = null;
        function close() {
            var box = document.getElementById('pp-tkh');
            if (box) { box.remove(); }
            if (back && back.focus) { try { back.focus(); } catch (e) { /* gone */ } }
        }
        function open() {
            if (document.getElementById('pp-tkh')) { return; }
            back = document.activeElement;
            var box = document.createElement('div');
            box.id = 'pp-tkh';
            box.className = 'pp-tkh';
            box.setAttribute('role', 'dialog');
            box.setAttribute('aria-modal', 'true');
            box.setAttribute('aria-label', KH.title || '');
            box.innerHTML = '<div class="in"><div class="hd"><span>' + h(KH.title) + '</span>' +
                '<button type="button" class="x" aria-label="' + h(KH.close) + '">&times;</button></div>' +
                (KH.groups || []).map(function (g) {
                    return '<div class="grp"><div class="gt">' + h(g.t) + '</div>' + (g.k || []).map(function (r) {
                        return '<div class="kr">' + keys(r[0]) + '<span>' + h(r[1]) + '</span></div>';
                    }).join('') + '</div>';
                }).join('') + '</div>';
            box.addEventListener('click', function (ev) {
                if (ev.target === box || (ev.target.closest && ev.target.closest('.x'))) { close(); }
            });
            box.addEventListener('keydown', function (ev) {
                if ((ev.key === 'Escape' && !ev.isComposing && ev.keyCode !== 229)) { ev.preventDefault(); ev.stopPropagation(); close(); }
            });
            document.body.appendChild(box);
            var x = box.querySelector('.x');
            if (x) { x.focus(); }
        }
        window.ppPortalKeys = open;
        document.addEventListener('keydown', function onHelpKey(ev) {
            if (!alive()) { document.removeEventListener('keydown', onHelpKey); return; }
            if (ev.key !== '?' || ev.ctrlKey || ev.metaKey || ev.altKey || ev.defaultPrevented) { return; }
            // a project's page has its own list (with these keys in it)
            if (document.getElementById('pmportal-data')) { return; }
            var t = ev.target;
            if (t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' || t.isContentEditable)) { return; }
            var other = Array.prototype.some.call(document.querySelectorAll('[aria-modal="true"], .modal.in, .modal.show'), function (el) {
                return el.id !== 'pp-tkh' && !el.hidden && el.offsetParent !== null;
            });
            if (other) { return; }
            ev.preventDefault();
            if (document.getElementById('pp-tkh')) { close(); } else { open(); }
        });
    })();
})();
