@php
    $t = function ($k, $a = []) { return \App\Plugins\ExmentGroupware\GwText::get('office.' . $k, $a); };
@endphp
<!doctype html>
<html lang="{{ $locale }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>Office - Exment</title>
<style>
html, body { margin: 0; height: 100%; font-family: system-ui, -apple-system, "Segoe UI", "Hiragino Sans", "Yu Gothic UI", sans-serif; background: #f4f5f7; color: #222; }
.gw-bar { height: 44px; display: flex; align-items: center; gap: 10px; padding: 0 12px; background: #fff; border-bottom: 1px solid #dde1e6; box-sizing: border-box; }
.gw-name { font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.gw-state { font-size: 12px; color: #5f6b7a; white-space: nowrap; }
.gw-state.is-warn { color: #a15c00; }
.gw-state.is-error { color: #c62828; }
.gw-spacer { flex: 1; }
.gw-btn { font: inherit; font-size: 13px; padding: 4px 12px; border: 1px solid #c6ccd4; border-radius: 4px; background: #fff; color: inherit; cursor: pointer; text-decoration: none; }
.gw-btn:hover { background: #f0f2f5; }
.gw-btn:disabled, .gw-btn:disabled:hover { opacity: .45; cursor: default; background: transparent; }
.gw-powered { font-size: 11px; color: #5f6b7a; white-space: nowrap; }
.gw-powered a { color: inherit; }
.gw-frame { position: absolute; top: 44px; left: 0; right: 0; bottom: 0; }
.gw-frame iframe { width: 100%; height: 100%; border: 0; display: block; background: #fff; }
.gw-message { max-width: 640px; margin: 80px auto; padding: 24px; background: #fff; border: 1px solid #dde1e6; border-radius: 6px; line-height: 1.7; }
@media (prefers-color-scheme: dark) {
  html, body { background: #1e1f22; color: #e6e6e6; }
  .gw-bar, .gw-message { background: #2b2d31; border-color: #3a3d42; }
  .gw-btn { background: #2b2d31; border-color: #4a4e55; }
  .gw-btn:hover { background: #34373c; }
  .gw-state, .gw-powered { color: #a8b0ba; }
}
</style>
</head>
<body>
<div class="gw-bar">
    @if (!empty($file))
        <a class="gw-btn" href="{{ $file['download'] }}" data-gw="download">{{ $t('download') }}</a>
        @if (!$view)
            <button type="button" class="gw-btn" data-gw="save" disabled hidden>{{ $t('save') }}</button>
        @endif
        @if (!empty($edit_url))
            <a class="gw-btn" href="{{ $edit_url }}" data-gw="edit">{{ $t('edit') }}</a>
        @endif
    @elseif ($view)
        <a class="gw-btn" href="{{ $edit_url }}" target="_blank" rel="noopener" data-gw="edit">{{ $t('open_edit') }}</a>
    @else
        <a class="gw-btn" href="{{ $back_url }}" data-gw="back">{{ $t('back') }}</a>
        <button type="button" class="gw-btn" data-gw="save" disabled hidden>{{ $t('save') }}</button>
    @endif
    <span class="gw-name" data-gw="name"></span>
    <span class="gw-state" data-gw="state">{{ $t('loading') }}</span>
    <span class="gw-spacer"></span>
    {{-- required by the trademark rules of ibisOffice (TRADEMARK.md) --}}
    <span class="gw-powered">Powered by <a href="{{ $project_url }}" target="_blank" rel="noopener">ibisOffice</a> {{ $version }} (AGPL-3.0)</span>
</div>

@if (!$available)
    <div class="gw-message">
        <p><strong>{{ $t('not_ready') }}</strong></p>
        <p>{{ $t('not_ready_1') }}<a href="{{ $settings_url }}">{{ $t('not_ready_link') }}</a>{{ $t('not_ready_2') }}</p>
    </div>
@else
    <div class="gw-frame" data-gw="frame" hidden></div>
    <div class="gw-message" data-gw="message" hidden></div>
    <script type="module">
    const cfg = {!! json_encode([
        'editorBase' => $editor_base,
        'hostModule' => $host_module,
        'officeOrigin' => $office_origin,
        'infoUrl' => $info_url,
        'leaseUrl' => $lease_url ?? null,
        'leaseSeconds' => $lease_seconds ?? 120,
        'backUrl' => $back_url,
        'userName' => $user_name,
        'locale' => $locale,
        'view' => $view,
        'file' => $file ?? null,
        'blankUrl' => $blank_url ?? null,
        'lang' => \App\Plugins\ExmentGroupware\GwText::group('office'),
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!};
    const token = document.querySelector('meta[name="csrf-token"]').content;
    const $ = (k) => document.querySelector('[data-gw="' + k + '"]');
    const L = cfg.lang && typeof cfg.lang === 'object' ? cfg.lang : {};
    const t = (k) => (typeof L[k] === 'string' ? L[k] : k);
    const tf = (k, a) => Object.keys(a).reduce((v, n) => v.split(':' + n).join(String(a[n])), t(k));

    function state(text, level) {
        const el = $('state');
        el.textContent = text;
        el.className = 'gw-state' + (level ? ' is-' + level : '');
    }
    // The message as text: each argument is a paragraph, a string or a list of strings,
    // { strong } and { href, text }. Tags in the words of the language files are dropped.
    const plain = (s) => String(s == null ? '' : s).replace(/<[^>]*>/g, '');
    function stop(...paragraphs) {
        state(t('cannot_open'), 'error');
        const m = $('message');
        m.replaceChildren();
        paragraphs.forEach((para) => {
            const p = document.createElement('p');
            (Array.isArray(para) ? para : [para]).forEach((part) => {
                if (part && typeof part === 'object' && part.href) {
                    const a = document.createElement('a');
                    a.href = String(part.href);
                    a.textContent = plain(part.text);
                    p.appendChild(a);
                } else if (part && typeof part === 'object' && 'strong' in part) {
                    const b = document.createElement('strong');
                    b.textContent = plain(part.strong);
                    p.appendChild(b);
                } else {
                    p.appendChild(document.createTextNode(plain(part)));
                }
            });
            m.appendChild(p);
        });
        m.hidden = false;
        $('frame').hidden = true;
    }
    async function call(url, method, body) {
        const res = await fetch(url, {
            method: method || 'GET',
            body: body,
            credentials: 'same-origin',
            headers: { 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
        });
        let json = {};
        try { json = await res.json(); } catch (e) { json = {}; }
        return { status: res.status, ok: res.ok && json.result !== false, json: json };
    }

    let info = null;
    let checkedOutHere = false;
    let dirty = false;
    let saving = false;
    let editable = false;

    // The 保存 button of the bar: on while there are changes not saved (the editor's dirty event)
    // and no save is running.
    function saveButtonEnabled(s) {
        return !!(s && s.editable && s.dirty && !s.saving);
    }
    function refreshSaveButton() {
        const b = $('save');
        if (!b) { return; }
        b.hidden = !editable;
        b.disabled = !saveButtonEnabled({ editable: editable, dirty: dirty, saving: saving });
    }
    // The editor's own Save key: Ctrl+S, ⌘S where the browser is a Mac's (the editor tells the
    // two apart the same way, from navigator.platform and the user agent).
    function isMacBrowser(nav) {
        return /Mac/.test(String((nav && nav.platform) || '')) || /Mac/.test(String((nav && nav.userAgent) || ''));
    }
    function saveKeyInit(isMac) {
        return { key: 's', code: 'KeyS', ctrlKey: !isMac, metaKey: !!isMac, bubbles: true, cancelable: true, composed: true };
    }
    // The element of the editor that reads the keys: the hidden textarea its window adds to the
    // body of the frame. Null when the frame cannot be reached (an editor served from another address).
    function editorKeyTarget(iframe) {
        let doc = null;
        try { doc = iframe.contentDocument; } catch (e) { return null; }
        if (!doc || !doc.body) { return null; }
        const list = Array.prototype.filter.call(doc.body.children || [], (el) => String(el.tagName).toUpperCase() === 'TEXTAREA');
        return list.length ? list[list.length - 1] : null;
    }
    // Presses Save in the editor, as the user's Ctrl+S would: the editor saves through saveFile
    // as always and keeps its own version and its "changed" mark. True when the editor took the
    // key (it cancels a key it handles).
    function pressEditorSave(iframe, isMac) {
        const el = editorKeyTarget(iframe);
        if (!el) { return false; }
        let Key = null;
        try { Key = iframe.contentWindow && iframe.contentWindow.KeyboardEvent; } catch (e) { Key = null; }
        Key = Key || KeyboardEvent;
        const init = saveKeyInit(isMac);
        const taken = !el.dispatchEvent(new Key('keydown', init));
        // and let the keys go again: the editor keeps the modifiers it saw last
        el.dispatchEvent(new Key('keyup', init));
        el.dispatchEvent(new Key('keyup', { key: isMac ? 'Meta' : 'Control', code: isMac ? 'MetaLeft' : 'ControlLeft', bubbles: true, cancelable: true, composed: true }));
        return taken;
    }

    // The check out is kept as the editor's while this page is open: a page that ends without
    // closing (the browser stops) leaves it, and the plugin releases it after a while.
    let leaseTimer = null;
    function lease(act) {
        if (!cfg.leaseUrl) { return Promise.resolve(null); }
        const fd = new FormData();
        fd.append('act', act);
        return call(cfg.leaseUrl, 'POST', fd).catch(() => null);
    }
    function startLease() {
        if (!cfg.leaseUrl) { return; }
        lease('start');
        leaseTimer = setInterval(async () => {
            if (!checkedOutHere) { return; }
            const r = await lease('beat');
            // released meanwhile (the page was asleep): check it out again when it is free
            if (r && r.ok && r.json.active === false) {
                const c = await call(info.urls.checkout, 'POST', new FormData());
                if (c.ok) { lease('start'); }
            }
        }, Math.max(30, Number(cfg.leaseSeconds) || 120) * 1000);
    }
    function endLease() {
        if (leaseTimer) { clearInterval(leaseTimer); leaseTimer = null; }
    }

    function checkinOnLeave() {
        if (!checkedOutHere) { return; }
        checkedOutHere = false;
        endLease();
        const fd = new FormData();
        fd.append('_token', token);
        navigator.sendBeacon(info.urls.checkin, fd);
        if (cfg.leaseUrl) {
            const lf = new FormData();
            lf.append('_token', token);
            lf.append('act', 'end');
            navigator.sendBeacon(cfg.leaseUrl, lf);
        }
    }

    // Close: check the file in, then leave the editor itself - never load Exment
    // inside a frame. A tab "Office で開く" opened is closed; otherwise the top
    // window goes back to the file page.
    async function closeEditor() {
        if (cfg.view) { return; }   // the preview inside the file page closes nothing
        if (checkedOutHere) {
            checkedOutHere = false;
            endLease();
            await call(info.urls.checkin, 'POST', new FormData());
            await lease('end');
        }
        dirty = false;
        if (window.opener && !window.opener.closed && window.top === window.self) {
            window.close();
            // a browser may refuse to close a tab it did not open by script: go back instead
            setTimeout(() => { location.href = info.urls.page; }, 300);
            return;
        }
        try {
            window.top.location.href = info.urls.page;
        } catch (e) {
            location.href = info.urls.page;
        }
    }

    async function start() {
        if (!('gpu' in navigator)) {
            stop([{ strong: t('no_webgpu') }], [t('no_webgpu_help'), { href: cfg.backUrl, text: cfg.file ? t('here') : t('file_screen') }, t('no_webgpu_tail')]);
            return;
        }

        if (cfg.file) {
            // an attachment of a record: read only, no versions, no lock. The bytes come from the
            // plugin's own address (cfg.file.content): Exment's files/{uuid} may redirect to the
            // storage (S3), which a fetch() from this page may not read (CORS)
            info = { name: cfg.file.name, can_edit: !!cfg.file.edit, version: cfg.file.base || '1', version_no: 1, urls: { download: cfg.file.content || cfg.file.download, version: cfg.file.save_url } };
        } else {
            const r = await call(cfg.infoUrl);
            if (!r.ok) {
                stop(r.json.message || t('file_cannot_open'));
                return;
            }
            info = r.json;
        }
        $('name').textContent = info.name;
        document.title = info.name + ' - Office';

        // the editor has no editing together yet: lock the file while it is open for editing
        let readOnly = !info.can_edit || cfg.view;
        if (cfg.file) { readOnly = !cfg.file.edit; }
        let readOnlyMessage = '';
        if (info.can_edit && !info.checked_out_by_me && !cfg.view && !cfg.file) {
            const c = await call(info.urls.checkout, 'POST', new FormData());
            if (c.ok) {
                checkedOutHere = true;
                startLease();
            } else {
                readOnly = true;
                readOnlyMessage = c.json.message || '';
            }
        }
        if (cfg.file) {
            readOnlyMessage = cfg.file.edit ? '' : t('view_only');
        } else if (cfg.view) {
            readOnlyMessage = t('preview');
        } else if (!info.can_edit) {
            readOnlyMessage = info.checked_out_by
                ? tf('checked_out', { name: info.checked_out_by })
                : t('no_right');
        }

        const frameBox = $('frame');
        const iframe = document.createElement('iframe');
        iframe.title = info.name;
        iframe.allow = 'clipboard-read; clipboard-write; fullscreen';
        let src = cfg.editorBase + 'index.html?host=1';
        if (cfg.officeOrigin) { src += '&origin=' + encodeURIComponent(location.origin); }
        iframe.src = src;
        frameBox.appendChild(iframe);
        frameBox.hidden = false;

        let mod;
        try {
            mod = await import(cfg.hostModule);
        } catch (e) {
            stop(t('load_failed'));
            return;
        }

        let version = String(info.version);
        // Save: the bytes to the plugin as a new version on top of baseVersion (a 409 when somebody
        // saved first). The editor's saveFile and the bar's 保存 (when it saves by itself) both use it.
        async function postSave(bytes, baseVersion) {
            const fd = new FormData();
            fd.append('file', new Blob([bytes]), info.name);
            fd.append('base_version', baseVersion || version);
            fd.append('comment', t('edit_comment'));
            state(t('saving'));
            saving = true;
            refreshSaveButton();
            try {
                const s = await call(info.urls.version, 'POST', fd);
                if (s.ok) {
                    version = String(s.json.version);
                    state(cfg.file ? t('saved') : tf('saved_version', { v: s.json.version_no }));
                    return { ok: true, version: version };
                }
                const reasons = { 409: 'conflict', 423: 'locked', 403: 'noPermission', 404: 'notFound', 413: 'tooLarge', 401: 'unauthorized', 419: 'unauthorized' };
                state(t('save_failed'), 'error');
                return { ok: false, reason: reasons[s.status] || 'other', message: s.json.message || t('save_failed_dot') };
            } finally {
                saving = false;
                refreshSaveButton();
            }
        }
        const attach = {
            options: {
                locale: cfg.locale,
                user: { name: cfg.userName || 'Exment' },
                // no Close in the read-only preview of the file page (it would navigate the frame)
                ui: { closeButton: !cfg.file && !cfg.view, downloadButton: false, startWindow: false },
                features: { localFiles: false },
            },
            host: {
                saveFile({ bytes, baseVersion }) {
                    return postSave(bytes, baseVersion);
                },
                async openUrl({ url }) {
                    if (/^(https?:|mailto:)/i.test(url)) { window.open(url, '_blank', 'noopener'); }
                    return { ok: true };
                },
            },
            onEvent(event) {
                if (event.type === 'dirty') {
                    dirty = !!event.dirty;
                    window.gwDirty = dirty; // the screen around an attachment asks before it closes this
                    if (dirty) { state(t('unsaved'), 'warn'); }
                    refreshSaveButton();
                } else if (event.type === 'closeRequested') {
                    // an attachment shown inside another screen: that screen closes it;
                    // the preview of the file page has nothing to close
                    if (!cfg.file && !cfg.view) { closeEditor(); }
                } else if (event.type === 'error') {
                    state(event.message || t('error'), 'error');
                }
            },
        };
        if (cfg.officeOrigin) { attach.officeOrigin = cfg.officeOrigin; }

        let handle;
        try {
            handle = await mod.attachIframe(iframe, attach);
        } catch (e) {
            stop(tf('open_failed_why', { why: e && e.reason ? e.reason : e }));
            return;
        }

        const d = await fetch(info.urls.download, { credentials: 'same-origin' });
        if (!d.ok) {
            stop(t('file_load_failed'));
            return;
        }
        let bytes = await d.arrayBuffer();
        // An empty file (0 bytes, as Windows makes with New > Word document) has nothing
        // the editor could tell the kind from: open a blank document of the kind its
        // name says; the first save makes the file a real one.
        let blank = false;
        const ext = String(info.name).split('.').pop().toLowerCase();
        // The blank Word document of Groupware 0.4.4-0.4.5 and of Exment's file server
        // "New" (7.2) had no paragraph: the editor had nowhere to put the cursor and took
        // no typing. A file still exactly that one opens as the fixed blank, and is
        // repaired when it is saved.
        const BROKEN_BLANKS = ['f9aae27d4adbe3aba5bfe3f531cc88df255df9320f0e69cca0881bdb9a142415'];
        let broken = false;
        if (ext === 'docx' && bytes.byteLength > 0 && bytes.byteLength < 65536 && window.crypto && crypto.subtle) {
            try {
                const hash = Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256', bytes))).map((x) => x.toString(16).padStart(2, '0')).join('');
                broken = BROKEN_BLANKS.includes(hash);
            } catch (e) { /* not a secure page: open it as it is */ }
        }
        if ((bytes.byteLength === 0 || broken) && cfg.blankUrl && ['docx', 'xlsx', 'pptx'].includes(ext)) {
            const b = await fetch(cfg.blankUrl.replace('__EXT__', ext), { credentials: 'same-origin' });
            if (b.ok) {
                bytes = await b.arrayBuffer();
                blank = true;
            }
        }
        await handle.load({
            name: info.name,
            bytes: bytes,
            version: version,
            readOnly: readOnly,
            readOnlyMessage: readOnlyMessage || undefined,
        });
        state(readOnly ? t('read_only') : (cfg.file ? t('editing_attach') : tf('editing_version', { v: info.version_no })), readOnly ? 'warn' : '');
        if (blank && !readOnly) {
            handle.notify({ level: 'info', message: t('blank_opened'), id: 'gw-blank' });
        }

        // The bar's 保存. It presses the editor's own Save; when the frame cannot be reached (the
        // editor served from another address) or the editor did not take the key, the page saves
        // the current contents itself and opens them as the new version (so the editor's next
        // save starts from it and its "changed" mark is cleared).
        editable = !readOnly && !cfg.view;
        refreshSaveButton();
        async function saveFromPage() {
            saving = true;
            refreshSaveButton();
            handle.setReadOnly(true, t('saving'));
            let reopened = false;
            try {
                const snap = await handle.snapshot();
                const r = await postSave(snap.bytes, version);
                if (r.ok) {
                    await handle.load({ name: info.name, bytes: snap.bytes, version: r.version, readOnly: false });
                    reopened = true;
                    dirty = false;
                    window.gwDirty = false;
                } else {
                    handle.notify({ level: 'error', message: r.message || t('save_failed_dot'), id: 'gw-save' });
                }
            } catch (e) {
                state(t('save_failed'), 'error');
                handle.notify({ level: 'error', message: t('save_failed_dot'), id: 'gw-save' });
            } finally {
                if (!reopened) { handle.setReadOnly(false); }
                saving = false;
                refreshSaveButton();
            }
        }
        if ($('save')) {
            $('save').addEventListener('click', () => {
                if (!saveButtonEnabled({ editable: editable, dirty: dirty, saving: saving })) { return; }
                if (pressEditorSave(iframe, isMacBrowser(navigator))) { return; }
                saveFromPage();
            });
        }

        window.addEventListener('beforeunload', (e) => {
            if (dirty) { e.preventDefault(); e.returnValue = ''; }
        });
        if (cfg.view) {
            return;
        }
        window.addEventListener('pagehide', checkinOnLeave);
        if (!$('back')) { return; }
        $('back').addEventListener('click', (e) => {
            if (dirty && !confirm(t('close_ask'))) { e.preventDefault(); return; }
            e.preventDefault();
            closeEditor();
        });
    }

    start().catch((e) => stop(t('open_failed'), String(e && e.message ? e.message : e)));
    </script>
@endif
</body>
</html>
