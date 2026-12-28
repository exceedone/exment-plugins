/*
 * Expense claims: the screens. Plain JavaScript, no library.
 * ExmentExpense.mount(root, data) draws the screen named by data-page of the root. Its texts are data.words, the
 * groups "js" and "field" of resources/lang/<locale>/expense.php.
 */
(function () {
    'use strict';

    // the files a receipt can be (Claims::FILE_TYPES, fileMax: a server may take less, see mount)
    var TYPES = ['application/pdf', 'image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    var ACCEPT = '.pdf,.jpg,.jpeg,.png,.gif,.webp';
    var MAX = 20 * 1024 * 1024;

    var words = {};
    // t('copied', { n: 3 }): the text with :n replaced
    function t(key, replace) {
        var text = words[key] === undefined ? key : words[key];
        return replace ? text.replace(/:([a-z_]+)/g, function (all, name) { return name in replace ? replace[name] : all; }) : text;
    }

    // ---- small helpers ---------------------------------------------------------------------

    // text always goes in as text nodes: nothing a person wrote is read as HTML
    function h(tag, attrs) {
        var el = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (key) {
            var value = attrs[key];
            if (value === null || value === undefined || value === false) { return; }
            if (key.slice(0, 2) === 'on') { el.addEventListener(key.slice(2), value); }
            else if (key === 'value') { el.value = value; }
            else if (key === 'checked' || key === 'disabled' || key === 'multiple' || key === 'selected') { el[key] = true; }
            else { el.setAttribute(key, value); }
        });
        // the pages of the plugin load whole: pjax would show an old one again on 「戻る」
        if (tag === 'a') { el.setAttribute('data-nopjax', ''); }
        add(el, Array.prototype.slice.call(arguments, 2));
        return el;
    }
    function add(el, children) {
        children.forEach(function (child) {
            if (Array.isArray(child)) { add(el, child); }
            else if (child !== null && child !== undefined && child !== false && child !== '') {
                el.appendChild(child instanceof Node ? child : document.createTextNode(String(child)));
            }
        });
        return el;
    }
    function draw(el) {
        el.textContent = '';
        return add(el, Array.prototype.slice.call(arguments, 1));
    }
    function none(v) { return v === null || v === undefined || v === ''; }
    // what is no amount is shown as it was typed
    function yen(n) { var amount = typeof n === 'string' ? toAmount(n) : n; return none(n) ? '' : amount === null ? n : Number(amount).toLocaleString('ja-JP'); }
    function md(date) { return date ? date.slice(5).replace('-', '/') : ''; }
    function monthName(month, key) { return /^\d{4}-\d{2}$/.test(month || '') ? t(key || 'month_name', { y: Number(month.slice(0, 4)), m: Number(month.slice(5, 7)) }) : month || ''; }
    function badge(status) { return h('span', { 'class': 'ep-badge ep-' + status.kind }, status.name); }
    // what is being typed counts before anything else happens. A field tells of its value when the person leaves it: a finger on a
    // button need not make them leave it, and Safari and Firefox say nothing of a field that goes away with the old screen
    function leave() {
        var at = document.activeElement;
        if (at && /^(INPUT|TEXTAREA)$/.test(at.tagName)) { at.blur(); }
    }
    function button(label, kind, onclick, attrs) {
        return h('button', Object.assign({ type: 'button', 'class': 'ep-btn ' + (kind || ''), onclick: function () { leave(); onclick(); } }, attrs || {}), label);
    }
    function select(options, value, onchange, attrs) {
        var el = h('select', Object.assign({ onchange: onchange }, attrs || {}), options.map(function (o) { return h('option', { value: o[0] }, o[1]); }));
        el.value = value === null || value === undefined ? '' : String(value);
        return el;
    }

    function api(data, method, path, body) {
        // whose screen this is: when somebody else has logged in meanwhile, in another tab, the server refuses it (PluginPage::samePerson)
        var headers = { 'Accept': 'application/json', 'X-CSRF-TOKEN': data.token, 'X-Requested-With': 'XMLHttpRequest', 'X-Expense-User': String(data.me) };
        var isForm = body instanceof FormData;
        // what is sent says which screen it comes from: when the answer is lost on its way, the server knows it again
        if (isForm) { body.append('screen', data.screen); } else if (body) { body = Object.assign({ screen: data.screen }, body); headers['Content-Type'] = 'application/json'; }
        // no-store: Firefox without a network would give an old answer out of its cache
        var send = function () {
            return fetch(data.base + path, {
                method: method, headers: headers, credentials: 'same-origin', cache: 'no-store',
                body: body ? (isForm ? body : JSON.stringify(body)) : undefined
            });
        };
        return send().then(function (response) {
            // the person has logged in again in another tab: the token of this page is an old one, the one of now is in a cookie
            var now = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
            if (response.status !== 419 || !now) { return response; }
            delete headers['X-CSRF-TOKEN'];
            headers['X-XSRF-TOKEN'] = decodeURIComponent(now[1]);
            return send();
        }).then(function (response) {
            return response.json().catch(function () { return null; }).then(function (json) {
                if (response.ok && json) { return json; }
                // a question without a login: Exment sends it on to the page of the login, and that one is no error (200)
                var out = response.status === 419 || response.status === 401 || (response.ok && response.redirected);
                var error = new Error(response.status === 413 ? notTaken() : out ? t('session') : (json && json.message) || t('error', { status: response.status }));
                error.fields = (json && json.errors) || {};
                error.old = response.status === 409;
                error.status = response.status;
                throw error;
            });
        }, function () { throw new Error(t('offline')); });
    }

    // The screens and the dialogs are forms without autocomplete, for one reason: after 「戻る」 the browser puts what was typed
    // before into the fields again, and the screen would show one thing and save another. Enter does not send them
    function stay(e) { e.preventDefault(); }

    // a dialog of the plugin (not the alert / confirm of the browser). asks: what is in it is not thrown away by Escape without a question,
    // neither what is typed nor what it holds without having been typed (the values the AI has read). waiting: an answer is on its way.
    // locked: it waits for one that counts, and stays until it is there
    function dialog(title, kind) {
        var body = h('div'), changed = false, jq = window.jQuery;
        var before = document.activeElement;
        var d = {
            body: body, close: function () { close(); }, title: function (text) { box.firstChild.textContent = text; }, onclose: null, asks: false,
            holds: false, waiting: false, locked: false,
            // for the page that is left: whether something would be gone with the dialog
            typed: function () { return (changed || d.holds || d.waiting) && document.contains(overlay); },
            leave: function () { if (d.asks && (changed || d.holds)) { ask(t('leave_title'), t('leave_dialog'), t('leave_dialog_yes'), close); } else { close(); } },
            clean: function () { changed = d.holds = d.waiting = false; }
        };
        var close = function () {
            if (d.onclose) { d.onclose(); }
            overlay.remove();
            document.removeEventListener('keydown', key);
            if (jq) { jq(document).off('pjax:start', close); }
            if (before && before.focus) { before.focus(); }
        };
        var key = function (e) {
            var all = document.querySelectorAll('.ep-modal');
            if (all[all.length - 1] !== overlay) { return; }
            // the field the person was in has gone with what was drawn there before: on from where it was
            if (e.key === 'Tab' && !overlay.contains(document.activeElement)) { e.preventDefault(); (stops()[at + (e.shiftKey ? -1 : 1)] || end(e.shiftKey)).focus(); }
            // the Escape of a conversion to kanji is not one for the dialog
            if (e.key === 'Escape' && !e.isComposing && e.keyCode !== 229 && !d.locked) { d.leave(); }
        };
        // the keyboard stays in the dialog: before its first field and after its last one it goes round, never to the page behind
        var at = -1;
        var stops = function () { return Array.prototype.filter.call(box.querySelectorAll('a[href], button, input, select, textarea, iframe'), function (e) { return !e.disabled && e.getClientRects().length > 0; }); };
        var end = function (last) { var all = stops(); return all[last ? all.length - 1 : 0] || box; };
        var edge = function (last) { return h('span', { tabindex: '0', 'class': 'ep-edge', onfocus: function () { end(last).focus(); } }); };
        var box = h('div', { 'class': 'ep-dialog ' + (kind || ''), role: 'dialog', 'aria-modal': 'true', 'aria-label': title, tabindex: '-1' }, h('h3', {}, title), body);
        var overlay = h('form', { 'class': 'ep-modal', autocomplete: 'off', onsubmit: stay }, edge(true), box, edge(false));
        document.addEventListener('keydown', key);
        overlay.addEventListener('input', function (e) { changed = changed || e.target.type !== 'file'; });
        overlay.addEventListener('focusin', function (e) { var i = stops().indexOf(e.target); if (i >= 0) { at = i; } });
        // another page of Exment comes in the place of this one (「戻る」): the dialog goes with its page, and the camera with it
        if (jq) { jq(document).on('pjax:start', close); }
        document.body.appendChild(overlay);
        box.focus();
        return d;
    }
    // the address of the page changes without loading it (pjax keeps the address in the state too). An answer may come late: when the
    // person has gone on to another page of Exment meanwhile, its address is left alone
    function address(root, url) {
        if (document.contains(root)) { history.replaceState(history.state ? Object.assign({}, history.state, { url: url }) : null, '', url); }
    }
    // leaving with something not saved: asked first, for a link of the page or of the menu as for closing the window. What is being typed
    // counts too (leave). 「戻る」 asks as the closing does, for such a page is loaded whole (mount)
    function guard(root, dirty) {
        var jq = window.jQuery;
        var before = function (e) {
            if (!document.contains(root)) { off(); return; }
            leave();
            if (dirty()) { e.preventDefault(); e.returnValue = ''; }
        };
        var question = function (url) { ask(t('leave_title'), t('leave_page'), t('leave_yes'), function () { off(); location.href = url; }); };
        var click = function (e) {
            if (!document.contains(root)) { off(); return; }
            var a = e.target.closest ? e.target.closest('a[href]') : null;
            if (!a || e.defaultPrevented || e.ctrlKey || e.metaKey || e.shiftKey || a.target === '_blank' || a.hasAttribute('download')) { return; }
            if (/^(#|javascript:|$)/i.test(a.getAttribute('href'))) { return; }
            leave();
            if (!dirty()) { return; }
            e.preventDefault();
            e.stopImmediatePropagation();
            question(a.href);
        };
        // what Exment opens without a link: 更新 beside the bell, the search at the top
        var opens = function (e, xhr, settings) {
            if (!document.contains(root)) { off(); return; }
            leave();
            if (!dirty() || !/^get$/i.test(settings.type)) { return; }
            e.preventDefault();
            var url = new URL(settings.url, location.href);
            url.searchParams.delete('_pjax');
            question(url.href);
        };
        var off = function () {
            window.removeEventListener('beforeunload', before);
            document.removeEventListener('click', click, true);
            if (jq) { jq(document).off('pjax:beforeSend', opens); }
        };
        if (jq) { jq(document).on('pjax:beforeSend', opens); }
        window.addEventListener('beforeunload', before);
        document.addEventListener('click', click, true);
    }
    // what the last action said, at the top of the page. Saved from another tab meanwhile: the way to go on is there
    function reopenButton() { return [' ', h('button', { type: 'button', 'class': 'ep-btn ep-small', onclick: function () { window.ExmentExpense.reload(); } }, t('reopen'))]; }
    function notice(message) {
        return message && h('div', { 'class': 'ep-note ep-field ' + (message.error ? 'ep-error' : message.warn ? 'ep-yellow' : ''), role: 'status' }, message.text,
            message.old && reopenButton(),
            message.list && [' ', h('a', { 'class': 'ep-btn ep-small', href: message.list }, t('list'))]);
    }
    // while it is being saved nothing can be typed: the answer draws the values again
    function lock(place, on) { place.querySelectorAll('input, select, textarea, button').forEach(function (e) { e.disabled = on; }); }
    function ask(title, text, label, yes) {
        var d = dialog(title, 'ep-narrow');
        draw(d.body, h('p', {}, text), h('div', { 'class': 'ep-foot ep-ask' },
            button(t('cancel'), '', d.close), button(label, 'ep-red', function () { d.close(); yes(); })));
    }

    // what a person types: １，２３０円, ¥1,230-, 1230.00, 1,230円(税込) → 1230, −500 → -500, t123 → T123
    function half(text) { return String(text === null || text === undefined ? '' : text).replace(/[！-～]/g, function (c) { return String.fromCharCode(c.charCodeAt(0) - 0xFEE0); }); }
    function toAmount(text) {
        var n = half(text).replace(/\(?税込み?\)?/, '').replace(/[,、\s¥￥円]/g, '').replace(/^[−▲△]/, '-').replace(/[．.]0{0,2}$/, '').replace(/^(\d+)-$/, '$1');
        return /^-?\d+$/.test(n) ? Number(n) : null;
    }
    // what is no amount stays as it was typed: it is said, and the server does not save it
    function amountOf(text) { var n = toAmount(text); return n === null ? text.trim() || null : n; }
    function noAmount(value) { return !none(value) && toAmount(value) === null; }
    // the amount of a line in a total. One with a fraction, which the API takes, counts as it is, as on the server
    function counted(row) { return typeof row.amount === 'number' ? row.amount : toAmount(row.amount) || 0; }
    function isInvoice(text) { return /^T\d{13}$/.test(text || ''); }
    function toInvoice(text) { return half(text).replace(/[\s-]/g, '').toUpperCase(); }
    // 2026/12, 2026年12月, 202612 → 2026-12: Safari and Firefox on a PC have no box for a month, it is typed there
    function toMonth(text) { var m = half(text).match(/^\s*(\d{4})\D*(\d{1,2})\D*$/); return m ? m[1] + '-' + m[2].padStart(2, '0') : text.trim(); }

    function itemOptions(data) { return [['', '']].concat(data.items.map(function (item) { return [item.no, item.no + ' ' + item.name]; })); }
    // both: with 「10% と 8%」, where one line can become two
    function taxOptions(data, both) {
        return [['', '']].concat(['10', '8', 'exempt'].map(function (key) { return [key, data.tax[key]]; }), both ? [['both', t('tax_both')]] : []);
    }
    // 税率 goes with the item: an empty one, and one the item before has given, becomes the one of the item that is chosen now. One that
    // was chosen by hand or read from the receipt stays. was: the number of before. tax_note: what the person has to look at
    function followItem(items, line, was) {
        var of = function (no) { return (items[no] || {}).tax || ''; };
        var had = line.tax_rate, saved = !line.tax_by, same = line.tax_rate === of(was);
        var given = line.tax_by === 'item' || (saved && line.source !== 'ocr' && same);
        if (!line.tax_rate || given) { line.tax_rate = of(line.account_no); line.tax_by = 'item'; }
        // of a line that is saved nobody knows any more whether the AI has read its rate or the item has given it
        line.tax_note = had && !line.tax_rate ? 'tax_emptied' : saved && !given && had && same && of(line.account_no) && of(line.account_no) !== had ? 'tax_check' : '';
    }
    function taxNote(line) { return line.tax_note ? t(line.tax_note) : ''; }
    function reasonOptions(data) { return [['', t('field.no_receipt_reason')]].concat(Object.keys(data.reasons).map(function (key) { return [key, data.reasons[key]]; })); }

    // ---- 10% と 8% が 1 枚にある領収書 (スーパー, コンビニ). amounts: { 10: , 8: }, null: not entered
    // how far the two are from the total of the receipt (null: not known). It is said, and never in the way
    function splitDiffers(amounts, total) {
        var sum = amounts[10] + amounts[8];
        return total === null || amounts[10] === null || amounts[8] === null || sum === total ? '' : t('split_differs', { total: yen(total), diff: yen(Math.abs(total - sum)) });
    }
    // what the two still need: ''  when there is nothing
    function splitLack(amounts) { return amounts[10] && amounts[8] ? '' : t(amounts.wrong && (amounts.wrong[10] || amounts.wrong[8]) ? 'amount_whole' : 'split_need'); }
    // the fields of the two amounts, which change amounts. amounts.wrong: what is no amount, as it was typed. notes(): the total has changed
    function splitFields(amounts, total) {
        var say = h('div', { role: 'status' }), inputs = {}, wrong = amounts.wrong = amounts.wrong || { 10: '', 8: '' };
        var notes = function () {
            var differs = splitDiffers(amounts, total());
            draw(say, h('div', { 'class': 'ep-muted' }, t('split_sum', { sum: yen(amounts[10] + amounts[8]) })), differs && h('div', { 'class': 'ep-warn' }, differs),
                (wrong[10] || wrong[8]) && h('div', { 'class': 'ep-warn' }, t('amount_whole')));
        };
        var field = function (rate, other, name) {
            inputs[rate] = h('input', {
                type: 'text', inputmode: 'numeric', 'class': 'ep-num', value: wrong[rate] || yen(amounts[rate]),
                // the rest of the total is there already: what is typed takes its place (after the click has put the cursor)
                onfocus: function () { var input = this; setTimeout(function () { input.select(); }, 0); },
                onchange: function () {
                    amounts[rate] = toAmount(this.value);
                    wrong[rate] = amounts[rate] === null ? this.value.trim() : '';
                    // the rest of the total is the other rate
                    if (amounts[rate] !== null && amounts[other] === null && !wrong[other] && total() > amounts[rate]) { amounts[other] = total() - amounts[rate]; }
                    inputs[rate].value = wrong[rate] || yen(amounts[rate]);
                    inputs[other].value = wrong[other] || yen(amounts[other]);
                    notes();
                }
            });
            return h('label', { 'class': 'ep-split' }, h('span', {}, name), inputs[rate]);
        };
        var place = h('div', {}, field('10', '8', t('split_10')), field('8', '10', t('split_8')), say);
        notes();
        return { place: place, notes: notes };
    }

    // ---- 並べ替え: a click on a heading. order: { key, down }; empty values stay at the end
    function sorted(list, order, columns) {
        return list.map(function (item, i) { return [item, i, columns[order.key](item)]; }).sort(function (a, b) {
            var x = a[2], y = b[2];
            if (none(x) || none(y)) { return (none(x) - none(y)) || a[1] - b[1]; }
            var c = typeof x === 'number' && typeof y === 'number' ? x - y : String(x).localeCompare(String(y), 'ja');
            return (order.down ? -c : c) || a[1] - b[1];
        }).map(function (a) { return a[0]; });
    }
    function sortHead(name, key, order, redraw, attrs) {
        var on = order.key === key;
        return h('th', Object.assign({ 'data-name': name, 'aria-sort': on ? (order.down ? 'descending' : 'ascending') : 'none' }, attrs || {}),
            h('button', {
                type: 'button', 'class': 'ep-sort' + (on ? ' ep-on' : ''), title: t('sort'),
                onclick: function () { order.down = on && !order.down; order.key = key; redraw(); }
            }, name, h('span', { 'aria-hidden': 'true' }, on ? (order.down ? '▼' : '▲') : '↕')));
    }
    // the lines come in the order 日付の古い順: that is the first order, and lines not saved yet stay where they are
    function sortedLines(rows, order, check) {
        return order.key === 'date' && !order.down ? rows.slice() : sorted(rows, order, {
            claim: function (row) { return row.claim.id; },
            date: function (row) { return row.use_date; },
            no: function (row) { return row.account_no ? Number(row.account_no) : null; },
            account: function (row) { return (check.items[row.account_no] || {}).name; },
            project: function (row) { return row.project; },
            content: function (row) { return row.content; },
            amount: function (row) { return toAmount(row.amount); },
            tax: function (row) { return row.tax_rate; },
            invoice: function (row) { return row.invoice_no; },
            receipt: function (row) { return row.file ? row.file.name : (row.receipt && !row.dropReceipt ? row.receipt.name : ''); }
        });
    }

    // on a phone each line is a card: the name of the column goes with each value
    function labels(table) {
        var names = Array.prototype.map.call(table.querySelectorAll('thead th'), function (th) { return th.getAttribute('data-name') || th.textContent; });
        table.querySelectorAll('tbody tr').forEach(function (tr) {
            if (tr.children.length === names.length) { Array.prototype.forEach.call(tr.children, function (td, i) { td.setAttribute('data-label', names[i]); }); }
        });
        return table;
    }

    // ---- 入力のチェック: the notices of a line; they never stop the saving
    // a text to look for words in: ﾀｸｼｰ, ＴＡＸＩ and Taxi are タクシー and taxi (Items::plain)
    function plain(text) { return text.normalize('NFKC').toLowerCase(); }
    function checks(data) {
        var check = { items: {} };
        data.items.forEach(function (item) { check.items[item.no] = item; });
        check.free = function (row) {
            var item = check.items[row.account_no];
            return !!item && item.no_invoice && Number(row.amount) < data.free_under && !data.needs_invoice.some(function (word) { return plain((row.content || '') + ' ' + (row.payee || '')).indexOf(word) >= 0; });
        };
        check.hasReceipt = function (row) { return !!row.file || (!!row.receipt && !row.dropReceipt); };
        // 領収書なし: neither a receipt nor an invoice number. It needs a reason before the claim is applied
        check.noReceipt = function (row) { return !check.hasReceipt(row) && !isInvoice(row.invoice_no) && !!row.account_no && !!row.amount && !check.free(row); };
        check.invoice = function (row) { return row.invoice_no && !isInvoice(row.invoice_no) ? t('invoice_form') : ''; };
        // what the claim cannot be applied without: said on the line once it is saved, never in the way of the saving
        check.lack = function (row, key) { return row.id && none(row[key]) ? data.needs[key] : ''; };
        check.lacks = function (row) { return Object.keys(data.needs).map(function (key) { return check.lack(row, key); }).filter(Boolean); };
        // 「No.2：番号を選んでください　No.3：日付を入れてください」, three lines at most
        check.lackText = function (rows, name) {
            var list = rows.map(function (row, index) { return check.lacks(row).length ? name(row, index) + t('colon') + check.lacks(row).join(t('and')) : ''; }).filter(Boolean);
            return list.slice(0, 3).concat(list.length > 3 ? [t('more_lines', { n: list.length - 3 })] : []).join(t('gap'));
        };
        // 税率 that is empty: said where a person looks before 申請 and 承認, and never in the way
        check.noTax = function (row) { return !row.tax_rate && !none(row.amount); };
        check.tax = function (row) { return row.id && check.noTax(row) ? t('tax_empty') : ''; };
        check.taxText = function (rows, name) {
            var list = rows.map(function (row, index) { return check.noTax(row) ? name(row, index) : ''; }).filter(Boolean);
            return list.length ? t('tax_empty_lines', { lines: list.slice(0, 5).concat(list.length > 5 ? [t('more_lines', { n: list.length - 5 })] : []).join(t('comma')) }) : '';
        };
        // after the saving: what the lines need before 申請, and what is only worth a look
        check.saved = function (rows, name) {
            var lacks = check.lackText(rows, name), tax = check.taxText(rows, name);
            return [lacks && t('before_apply') + t('gap') + lacks, tax && tax + t('tax_may_apply')].filter(Boolean).join(t('gap'));
        };
        check.account = function (row) { return row.account_by === 'receipt' && data.check_items.indexOf(Number(row.account_no)) >= 0 ? t('check_account') : ''; };
        return check;
    }
    function reasonText(data, row) { return t('no_receipt') + (row.no_receipt_reason ? t('paren', { text: data.reasons[row.no_receipt_reason] }) : ''); }
    function evidenceLink(row) { return h('a', { href: row.evidence.url, target: '_blank', rel: 'noopener' }, '📎 ' + row.evidence.name); }
    // what the approver sees of a line without a receipt
    function noReceiptInfo(data, row) {
        return [h('div', { 'class': 'ep-none' }, reasonText(data, row)), row.no_receipt_note && h('div', { 'class': 'ep-muted' }, row.no_receipt_note),
            evidenceInfo(row)];
    }
    // 代わりの証跡 is shown whatever the line has besides: it was put there for the approver
    function evidenceInfo(row) { return row.evidence && h('div', {}, h('span', { 'class': 'ep-muted' }, t('evidence') + t('colon')), evidenceLink(row)); }

    // the key of a screen and of a line it adds: 20 figures as the ones Exment gives its records. A saving may arrive and its
    // answer not (a phone out of reach): sent again, it is the same claim with the same lines, and not the work of another
    // tab. Kept in the memory of the screen only: another tab, or the page opened again, is another screen
    function newKey() { return Array.prototype.map.call(crypto.getRandomValues(new Uint8Array(10)), function (n) { return ('0' + n.toString(16)).slice(-2); }).join(''); }
    // the record of the item a number is of on this screen: the numbers may be other ones by now, and the server says so
    function itemId(data, no) { return (data.items.filter(function (item) { return no && item.no === Number(no); })[0] || {}).id || null; }
    // the values of a claim, as the server takes them
    function bodyOf(data, claim, rows) {
        return {
            version: claim.version, month: claim.month, apply_date: claim.apply_date, department: claim.department || null, note: claim.note,
            rows: rows.map(function (row) {
                var out = {};
                ['id', 'use_date', 'account_no', 'account', 'account_by', 'account_reason', 'project', 'content', 'payee', 'amount', 'tax_rate', 'invoice_no', 'source', 'no_receipt_reason', 'no_receipt_note']
                    .forEach(function (key) { out[key] = row[key] === '' ? null : row[key]; });
                out.item = itemId(data, row.account_no);
                // a number that is none: the server says so, and nothing is saved
                if (row.no_such) { out.account_no = row.no_such; out.item = null; }
                if (!row.id) { out.key = keyOf(row); }
                return out;
            })
        };
    }
    function keyOf(row) { row.key = row.key || newKey(); return row.key; }
    // a file for a line. The version is the one of the values: the answer has the next one
    function fileForm(claim, file, row) {
        var form = new FormData();
        form.append('file', file);
        form.append('version', claim.version);
        form.append('seen', claim.seen || '');
        if (row && !row.id) { form.append('key', keyOf(row)); }
        return form;
    }
    function saveError(e) {
        var line = (Object.keys(e.fields || {})[0] || '').match(/^rows\.(\d+)\./);
        return { old: e.old, text: t('not_saved') + (line ? t('no', { n: Number(line[1]) + 1 }) + t('colon') : '') + e.message, error: true };
    }

    // ---- カメラで撮る ------------------------------------------------------------

    // 撮る → the picture at once → 「使う」 gives it to done, 「撮り直す」 throws it away and goes back to the camera.
    // Browsers give a camera in the page only on https or localhost. Without it a phone opens its own camera app,
    // and a PC chooses a file: the same question after both.
    function takePhoto(title, question, done) {
        var heading = t('take') + t('gap') + title;
        var d = dialog(heading, 'ep-camera');
        var stream = null, open = true;
        var live = !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia), why = '';
        var phone = window.matchMedia('(pointer: coarse)').matches;
        var choose = h('input', { type: 'file', accept: ACCEPT, style: 'display:none', onchange: function () { var file = this.files[0]; this.value = ''; if (file) { chosen(file); } } });
        var own = h('input', {
            type: 'file', accept: 'image/*', capture: 'environment', style: 'display:none',
            onchange: function () { var file = this.files[0]; this.value = ''; if (file) { preview(file); } }
        });
        add(d.body.parentNode, [choose, own, h('button', { type: 'button', 'class': 'ep-close', 'aria-label': t('close'), onclick: d.close }, '×')]);
        d.onclose = function () { open = false; stop(); };
        start();

        function start() {
            if (why) { without(why); return; }
            if (live) { camera(); return; }
            if (phone) { without(t('camera_phone')); own.click(); return; }
            without(t('camera_https', { now: location.protocol.replace(':', '') }));
        }
        function stop() { if (stream) { stream.getTracks().forEach(function (track) { track.stop(); }); stream = null; } }
        function without(text) {
            d.title(heading);
            draw(d.body, h('p', { 'class': 'ep-say', role: 'alert' }, text), h('div', { 'class': 'ep-use' },
                phone && button(t('camera_open'), 'ep-orange', function () { own.click(); }), button(t('file_choose'), '', function () { choose.click(); })));
        }
        function camera() {
            d.title(heading);
            draw(d.body, h('p', { 'class': 'ep-say' }, t('camera_opening')));
            navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 } } }).then(function (got) {
                stream = got;
                if (!open) { stop(); return; }
                var video = h('video', { autoplay: '', playsinline: '', muted: '' });
                video.muted = true;
                video.srcObject = stream;
                var shutter = h('button', {
                    type: 'button', 'class': 'ep-shutter', 'aria-label': t('shutter'), title: t('shutter'), disabled: true,
                    onclick: function () {
                        var canvas = h('canvas', { width: video.videoWidth, height: video.videoHeight });
                        canvas.getContext('2d').drawImage(video, 0, 0);
                        canvas.toBlob(function (blob) { stop(); preview(blob); }, 'image/jpeg', 0.92);
                    }
                });
                video.addEventListener('loadeddata', function () { shutter.disabled = false; shutter.focus(); });
                draw(d.body,
                    h('div', { 'class': 'ep-photo' }, video, h('div', { 'class': 'ep-frame', 'aria-hidden': 'true' }), h('p', { 'class': 'ep-guide' }, t('frame'))),
                    h('div', { 'class': 'ep-shoot' }, h('div', {}, button(t('file_choose'), 'ep-dark', function () { choose.click(); })), shutter, h('div', {}, light(stream.getVideoTracks()[0]))));
            }).catch(function (e) {
                why = e.name === 'NotAllowedError' ? t('camera_denied') : e.name === 'NotFoundError' ? t('camera_missing') : t('camera_failed');
                without(why);
            });
        }
        // the light of a phone, where the browser lets a page use it
        function light(track) {
            var can = track && track.getCapabilities ? track.getCapabilities() : {};
            if (!can.torch) { return null; }
            var on = false;
            var b = button(t('light'), 'ep-dark', function () {
                on = !on;
                track.applyConstraints({ advanced: [{ torch: on }] }).catch(function () { return null; });
                b.setAttribute('aria-pressed', String(on));
            }, { 'aria-pressed': 'false' });
            return b;
        }
        function preview(source) {
            d.title(question);
            draw(d.body, h('p', { 'class': 'ep-say' }, t('photo_preparing')));
            photo(source).then(function (file) {
                if (open) { look(file, t('photo_again')); }
            });
        }
        // a file is kept as it is, with its name
        function chosen(file) {
            stop();
            if (!fits(file)) { without(notTaken()); return; }
            look(file, t('file_again'));
        }
        function look(file, again) {
            d.title(question);
            var url = URL.createObjectURL(file);
            draw(d.body, h('div', { 'class': 'ep-photo' }, paper(url, file.type)), h('div', { 'class': 'ep-use' },
                button(again, 'ep-red', function () { URL.revokeObjectURL(url); start(); }),
                button(t('use'), 'ep-green', function () { URL.revokeObjectURL(url); d.close(); done(file); })));
        }
    }

    // the button beside it opens this one. A file the server does not take is refused at once, with the reason in warn
    function fileField(warn, take) {
        return h('input', {
            type: 'file', accept: ACCEPT, style: 'display:none',
            onchange: function () {
                var file = this.files[0];
                this.value = '';
                if (!file) { return; }
                warn.textContent = fits(file) ? '' : notTaken();
                if (fits(file)) { take(file); }
            }
        });
    }
    function notTaken() { return t('file_types', { size: sizeMax() }); }
    function sizeMax() { return Math.floor(MAX / 1024 / 1024 * 10) / 10; }

    // a file a receipt can be: the server asks the same again when it takes it
    function fits(file) { return file.size <= MAX && (!file.type || TYPES.indexOf(file.type) >= 0) && /\.(pdf|jpe?g|png|gif|webp)$/i.test(file.name); }

    // a photo as JPEG, 2400 px at most (A4 at 200 dpi) and the right way up: a phone gives 10 MB and more
    function photo(source) {
        var at = new Date(), two = function (n) { return String(n).padStart(2, '0'); };
        var name = t('field.receipt') + '_' + at.getFullYear() + two(at.getMonth() + 1) + two(at.getDate()) + '_' + two(at.getHours()) + two(at.getMinutes()) + two(at.getSeconds()) + '.jpg';
        return createImageBitmap(source).then(function (image) {
            var scale = Math.min(1, 2400 / Math.max(image.width, image.height));
            var canvas = h('canvas', { width: Math.round(image.width * scale), height: Math.round(image.height * scale) });
            canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);
            return new Promise(function (resolve) { canvas.toBlob(resolve, 'image/jpeg', 0.88); });
        }).then(function (blob) { return new File([blob], name, { type: 'image/jpeg' }); })
            // a picture this browser cannot open: as it is, the server says if it cannot take it
            .catch(function () { return source; });
    }
    // what the AI gets. It takes 5 MB as it is sent, a third more than the file has, and 8000 px: a larger picture goes in the size of
    // a photo. So does one with Exif, as a phone writes it: the place it was taken at is in there. The receipt of the line stays the
    // file that was chosen
    function forAi(file) {
        if (file.type.indexOf('image/') !== 0) { return Promise.resolve(file); }
        return Promise.all([createImageBitmap(file), file.slice(0, 131072).text()]).then(function (got) {
            return file.size > 3.5 * 1024 * 1024 || Math.max(got[0].width, got[0].height) > 8000 || got[1].indexOf('Exif\u0000') >= 0 ? photo(file) : file;
        }, function () { return file; });
    }

    // ---- 申請・承認・差し戻し ----------------------------------------------------------------

    function actionDialog(data, action, claim, about, done) {
        var d = dialog(action.name, 'ep-narrow');
        var users = select([['', t('loading')]], '', null, { id: 'ep-users', disabled: true });
        var comment = h('textarea', { rows: 3, id: 'ep-comment' });
        var error = h('div', { 'class': 'ep-warn', role: 'alert' });
        var run = button(action.name, action.back ? 'ep-red' : 'ep-blue', function () {
            // it cannot be called back: the dialog stays until it is known how it went
            d.locked = true;
            lock(d.body, true);
            api(data, 'POST', '/claim/' + claim.id + '/action', { seen: claim.seen, action: action.id, comment: comment.value, users: users.value ? [users.value] : [] }).then(function (json) {
                d.close();
                if (!json.claim) { location.href = data.base; return; }
                done(json.claim);
            }).catch(function (e) {
                d.locked = false;
                lock(d.body, false);
                draw(error, e.message, e.old && reopenButton());
                run.disabled = !!e.old;
            });
        });
        draw(d.body, about,
            action.select_users && h('div', { 'class': 'ep-field' }, h('label', { 'for': 'ep-users' }, t('field.approver')), users),
            h('div', { 'class': 'ep-field' }, h('label', { 'for': 'ep-comment' }, t('comment') + (action.comment === 'required' ? t('comment_must') : '')), comment),
            error, h('div', { 'class': 'ep-foot' }, h('span'), button(t('cancel'), '', d.close), run));
        if (!action.select_users) { return; }
        // the people to choose from are read now, not with every screen
        run.disabled = true;
        api(data, 'GET', '/claim/' + claim.id + '/approvers').then(function (json) {
            draw(users, [['', t('choose')]].concat(Object.keys(json.approvers).map(function (key) { return [key, json.approvers[key]]; })).map(function (o) { return h('option', { value: o[0] }, o[1]); }));
            users.disabled = run.disabled = false;
        }).catch(function (e) { draw(error, e.message); });
    }
    // a file to look at: a picture or a PDF
    function paper(url, type) {
        return type === 'application/pdf'
            ? h('iframe', { src: url + '#toolbar=0&view=FitH', title: t('field.receipt') })
            : h('img', { src: url, alt: t('field.receipt') });
    }

    // ---- 一覧 -------------------------------------------------------------------------------

    function indexPage(root, data) {
        // sorted and cut into pages by the server: a company has thousands of claims after some years
        var list = data.list, totals = data.totals;
        // shown: which page, order and month is on the screen; want: the one that was asked for
        var shown = { page: list.page, sort: list.sort, down: list.down, mine: list.mine, month: totals.month }, want = shown;
        var names = itemNames(data);
        var message = null, busy = false, asked = 0;
        show();

        // where a receipt goes: a claim of this month not applied yet, or a new one (one receipt applied alone)
        function readTo() {
            var go = function (path) { location.href = data.base + path + '?read=1'; };
            if (data.open.length === 0) { go('/new'); return; }
            var d = dialog(t('which_claim'), 'ep-narrow');
            draw(d.body,
                data.open.map(function (c) { return button(t('claim_choice', { title: c.title, status: c.status.name, n: c.lines }), 'ep-choice', function () { go('/claim/' + c.id); }); }),
                button(t('new_choice'), 'ep-blue ep-choice', function () { go('/new'); }),
                h('div', { 'class': 'ep-foot' }, h('span'), button(t('cancel'), '', d.close)));
        }

        // Only the answer to the last question is shown. The address keeps what is shown, for 「戻る」
        function load(change) {
            var turn = ++asked;
            want = Object.assign({}, want, change);
            var query = '?' + Object.keys(want).map(function (key) { return key + '=' + encodeURIComponent(want[key]); }).join('&');
            busy = true;
            message = null;
            show();
            api(data, 'GET', '/list' + query).then(function (json) {
                if (turn !== asked) { return; }
                list = json.list;
                totals = json.totals;
                want.page = list.page;
                shown = want;
                address(root, data.base + query);
            }, function (e) {
                if (turn === asked) { want = shown; message = { text: e.message, error: true }; }
            }).then(function () {
                if (turn !== asked) { return; }
                busy = false;
                show();
                // the buttons of the pages are below fifty claims: the next page is read from its top, a message is seen
                if ((message || change.page) && root.getBoundingClientRect().top < 0) { root.scrollIntoView(); }
            });
        }

        function show() {
            var order = { key: want.sort, down: want.down };
            var sort = function () { load({ page: 1, sort: order.key, down: order.down }); };
            var heads = [['field.month', 'month'], ['field.user', 'user'], ['field.rows', 'lines'], ['field.receipt', 'receipts'], ['total', 'total'], ['field.status', 'status'], ['updated', 'updated']];
            draw(root,
                h('div', { 'class': 'ep-head' }, h('h2', {}, t('claims')),
                    data.setup && h('a', { 'class': 'ep-btn', href: data.setup }, t('setup')),
                    h('a', { 'class': 'ep-btn', href: data.base + '/summary' }, t('summary')),
                    data.can_create && button(data.ocr ? t('read_first') : t('take_first'), 'ep-orange', readTo),
                    data.can_create && h('a', { 'class': 'ep-btn ep-blue', href: data.base + '/new' }, t('new_claim'))),
                notice(message),
                h('div', { 'class': 'ep-overview' },
                    h('div', { 'class': 'ep-card', 'aria-busy': String(busy) },
                        data.can_create && h('label', { 'class': 'ep-check' }, h('input', { type: 'checkbox', checked: want.mine, onchange: function () { load({ page: 1, mine: this.checked }); } }), ' ' + t('mine')),
                        list.count === 0 ? h('p', { 'class': 'ep-muted' }, t('no_claims') + (data.can_create ? t('start_here') : ''))
                            : h('div', { 'class': 'ep-scroll' }, labels(h('table', { 'class': 'ep-table ep-claims' },
                                h('thead', {}, h('tr', {}, heads.map(function (c) { return sortHead(t(c[0]), c[1], order, sort); }))),
                                h('tbody', {}, list.claims.map(claimRow))))),
                        list.pages > 1 && h('div', { 'class': 'ep-pager' },
                            button(t('prev'), 'ep-small', function () { load({ page: list.page - 1 }); }, { disabled: busy || list.page <= 1 }),
                            h('span', { 'class': 'ep-muted', role: 'status' }, t('page', { page: list.page, pages: list.pages, count: yen(list.count) })),
                            button(t('next'), 'ep-small', function () { load({ page: list.page + 1 }); }, { disabled: busy || list.page >= list.pages })),
                        data.can_create && h('div', { 'class': 'ep-note' }, t('any_number'))),
                    h('div', { 'class': 'ep-card', 'aria-busy': String(busy) }, h('h3', {}, t('by_item')),
                        data.months.length > 0 && h('div', { 'class': 'ep-field' }, select(data.months.map(function (m) { return [m, monthName(m)]; }), want.month,
                            function () { load({ month: this.value }); }, { 'aria-label': t('field.month') })),
                        h('table', { 'class': 'ep-table' },
                            numbers(totals.accounts).map(function (no) { return h('tr', {}, h('td', {}, itemName(names, no, totals.names)), h('td', { 'class': 'ep-num' }, yen(totals.accounts[no]))); }),
                            h('tr', {}, h('th', {}, t('total_count', { n: yen(totals.count) })), h('th', { 'class': 'ep-num' }, yen(totals.total)))))));
        }
        function claimRow(c) {
            var url = data.base + '/claim/' + c.id;
            return h('tr', { 'class': 'ep-link', onclick: function (e) { if (e.target.tagName !== 'A') { location.href = url; } } },
                h('td', {}, h('a', { href: url }, c.title || monthName(c.month))), h('td', {}, c.user),
                h('td', { 'class': 'ep-num' }, t('n_lines', { n: c.lines })), h('td', { 'class': 'ep-num' }, t('n_receipts', { n: c.receipts })),
                h('td', { 'class': 'ep-num' }, yen(c.total)),
                h('td', { 'class': 'ep-center' }, badge(c.status), c.todo && h('div', { 'class': 'ep-auto' }, t('your_turn'))),
                h('td', { 'class': 'ep-muted' }, c.updated));
        }
    }

    function itemNames(data) {
        var names = {};
        data.items.forEach(function (item) { names[item.no] = item.name; });
        return names;
    }
    // 0: the lines without a number. gone: the names of the items that are taken away; below 0: one whose number another item has now
    function itemName(names, no, gone) { return no < 0 ? gone[no] : no ? no + ' ' + (names[no] || (gone || {})[no] || '') : t('no_item'); }
    function numbers(object) { return Object.keys(object).map(Number).sort(function (a, b) { return (a < 0) - (b < 0) || a - b; }); }
    // why a person cannot change a claim they see
    function lockedText(claim) { return ({ done: t('locked_done'), waiting: t('locked_waiting') })[claim.status.kind] || t('locked_other'); }

    // ---- 集計: by month, item and department, of the claims the person may see ----------

    function summaryPage(root, data) {
        var kinds = { all: ['draft', 'back', 'waiting', 'done'], applied: ['waiting', 'done'], done: ['done'] };
        var state = { year: data.sums.year, kind: 'all' };
        // the sums of each year, as the server gave them: by month and state, so that 状態 is chosen here
        var years = {}, message = null;
        var names = itemNames(data);
        years[data.sums.year] = data.sums;
        show();

        function choose(year) {
            state.year = year;
            message = null;
            show();
            if (years[year]) { return; }
            api(data, 'GET', '/sums?year=' + year).then(function (json) { years[year] = json.sums; }, function (e) { if (state.year === year) { message = { text: e.message, error: true }; } })
                .then(function () { if (state.year === year) { show(); } });
        }

        function show() {
            var sums = years[state.year];
            var chosen = function (all) { return all.filter(function (x) { return kinds[state.kind].indexOf(x.kind) >= 0; }); };
            var claims = sums ? chosen(sums.claims) : [];
            var months = claims.map(function (c) { return c.month; }).filter(function (m, i, all) { return all.indexOf(m) === i; }).sort();
            var items = {}, departments = {}, totals = {}, counts = {};
            var put = function (to, name, month, amount) { to[name] = to[name] || {}; to[name][month] = (to[name][month] || 0) + amount; };
            claims.forEach(function (c) {
                put(departments, c.department, c.month, c.total);
                totals[c.month] = (totals[c.month] || 0) + c.total;
                counts[c.month] = (counts[c.month] || 0) + c.count;
            });
            (sums ? chosen(sums.items) : []).forEach(function (i) { put(items, i.no, i.month, i.amount); });
            // by the id of 部署 (0: none): two may have one name
            var place = function (id) { return Number(id) ? sums.departments[id] : ''; };
            var row = function (tag, name, by, text) {
                var all = months.reduce(function (n, m) { return n + (by[m] || 0); }, 0);
                return h('tr', {}, h(tag, {}, name), months.map(function (m) { return h(tag, { 'class': 'ep-num' }, by[m] ? text(by[m]) : ''); }), h(tag, { 'class': 'ep-num' }, h('strong', {}, text(all))));
            };
            var card = function (title, first, rows, last) {
                return h('div', { 'class': 'ep-card' }, h('h3', {}, title), h('div', { 'class': 'ep-scroll' }, h('table', { 'class': 'ep-table ep-summary' },
                    h('thead', {}, h('tr', {}, h('th', {}, first), months.map(function (m) { return h('th', {}, t('month_head', { m: Number(m.slice(5, 7)) })); }), h('th', {}, t('total')))),
                    h('tbody', {}, rows, row('th', t('total'), totals, yen), last))));
            };
            draw(root,
                h('div', { 'class': 'ep-head' }, h('h2', {}, t('summary')), h('a', { 'class': 'ep-btn', href: data.base }, t('list'))),
                notice(message),
                data.years.length === 0 ? h('div', { 'class': 'ep-card' }, t('summary_none')) : [
                    h('div', { 'class': 'ep-card ep-filter' },
                        h('label', {}, t('year') + ' ', select(data.years.map(function (y) { return [y, t('year_name', { y: y })]; }), state.year, function () { choose(this.value); }, { 'aria-label': t('year') })),
                        h('label', {}, t('field.status') + ' ', select([['all', t('state_all')], ['applied', t('state_applied')], ['done', t('state_done')]], state.kind, function () { state.kind = this.value; show(); }, { 'aria-label': t('field.status') })),
                        h('span', { 'class': 'ep-muted' }, t('summary_note'))),
                    !sums ? !message && h('div', { 'class': 'ep-card ep-muted' }, t('loading')) : claims.length === 0 ? h('div', { 'class': 'ep-card' }, t('summary_empty')) : [
                        card(t('by_account'), t('field.account'), numbers(items).map(function (no) { return row('td', itemName(names, no, sums.names), items[no], yen); })),
                        card(t('by_department'), t('field.department'), [
                            Object.keys(departments).sort(function (a, b) { return !place(a) - !place(b) || place(a).localeCompare(place(b), 'ja'); }).map(function (id) { return row('td', place(id) || t('no_department'), departments[id], yen); })
                        ], row('td', t('claims_count'), counts, function (n) { return t('n_claims', { n: yen(n) }); }))
                    ]
                ]);
        }
    }

    // ---- 経費精算の入力 ---------------------------------------------------------------------

    function editPage(root, data) {
        var check = checks(data), items = check.items;
        var claim, rows, month, dirty, busy = false, message = null, errors = {};
        var order = { key: 'date', down: false };
        var heading, reading = null;
        take(data.claim);
        show();
        guard(root, function () { return dirty || busy || (!!reading && reading.typed()); });
        // from 領収書を撮る・読み取る of the list
        if (claim.can_edit && /[?&]read=1/.test(location.search)) {
            address(root, location.href.split('?')[0]);
            ocrDialog();
        }

        function take(next) {
            claim = next;
            month = next.month;
            rows = next.rows.map(function (row) { return Object.assign({}, row); });
            dirty = false;
            errors = {};
        }
        function touch() { dirty = true; }
        // 「2026年11月分（2）」: the name it was saved with, as long as its month is not changed
        function title() { return claim.id && claim.month === month ? claim.title : monthName(claim.month); }
        function total() { return rows.reduce(function (n, row) { return n + counted(row); }, 0); }
        // more lines than the Excel form has: it can be saved, not applied nor exported
        function tooMany() { return rows.length > data.rows_max ? t('too_many', { max: data.rows_max, over: rows.length - data.rows_max }) : ''; }

        function why(row) {
            // (older lines may have から in their words)
            if (row.account_by === 'word') { return t('auto', { text: t('from_words', { words: row.account_reason.replace(/から$/, '') }) }); }
            if (row.account_by === 'receipt') { return t('auto', { text: t('from_receipt') }) + (row.account_reason ? t('paren', { text: row.account_reason }) : '') + (claim.can_edit ? t('may_change') : ''); }
            if (row.account_no || !claim.can_edit) { return ''; }
            // a line made before the plugin has a 科目 and no number
            return row.old_account ? t('old_account', { name: row.old_account }) : row.id ? '' : t('auto_later');
        }

        // ---- the page
        function show() {
            leave();
            var edit = claim.can_edit;
            draw(root,
                h('div', { 'class': 'ep-head' },
                    heading = h('h2', {}, t('claim_head', { title: title() })),
                    h('a', { 'class': 'ep-btn', href: data.base }, t('list')),
                    edit && button(t('copy_before'), '', copyDialog),
                    edit && rows.length > 0 && button(t('edit_all'), '', function () {
                        (dirty || !claim.id ? save() : Promise.resolve(true)).then(function (ok) { if (ok) { location.href = data.base + '/claim/' + claim.id + '/bulk'; } });
                    }, { disabled: busy }),
                    edit && button(data.ocr ? t('read_ai') : t('read_off'), 'ep-orange', ocrDialog)),
                notice(message),
                claim.comment && h('div', { 'class': 'ep-note ep-field ep-yellow ep-text' }, claim.comment.user + t('colon') + claim.comment.text),
                tooMany() && h('div', { 'class': 'ep-note ep-field ep-yellow' }, tooMany()),
                headCard(edit),
                h('div', { 'class': 'ep-card' }, h('h3', {}, t('field.rows')), h('div', { 'class': 'ep-scroll' }, labels(linesTable(edit))),
                    h('div', { 'class': 'ep-note' }, t('lines_note') + (edit ? t('copy_line_note') : ''))),
                foot(edit));
            if (busy) { lock(root, true); }
        }

        function headCard(edit) {
            var approver = claim.approver.name ? claim.approver.name + (claim.approver.date ? t('paren', { text: claim.approver.date.replace(/-/g, '/') }) : '') : t('by_workflow');
            var departments = [['', '']].concat(data.departments.map(function (d) { return [d.id, d.name]; }));
            // the one the claim is of may be deleted since
            if (claim.department && !data.departments.some(function (d) { return String(d.id) === String(claim.department); })) { departments.push([claim.department, claim.department_name]); }
            var field = function (key, type) {
                return h('input', { type: type, id: 'ep-' + key, value: claim[key], placeholder: type === 'month' ? '2026-12' : null,
                    // the page is not drawn again: the person goes on typing in the parts of the date
                    onchange: function () {
                        claim[key] = key === 'month' ? toMonth(this.value) : this.value;
                        if (this.value !== claim[key]) { this.value = claim[key]; }
                        touch();
                        heading.textContent = t('claim_head', { title: title() });
                    }
                });
            };
            return h('div', { 'class': 'ep-card' }, h('div', { 'class': 'ep-form' },
                h('label', { 'for': 'ep-month' }, t('field.month')), edit ? field('month', 'month') : value(monthName(claim.month)),
                h('label', { 'for': 'ep-apply_date' }, t('field.apply_date')), edit ? field('apply_date', 'date') : value((claim.apply_date || '').replace(/-/g, '/')),
                h('span', { 'class': 'ep-label' }, t('field.user')), value(claim.user),
                h('label', { 'for': 'ep-department' }, t('field.department')), edit ? select(departments, claim.department, function () { claim.department = this.value; touch(); }, { id: 'ep-department' }) : value(claim.department_name),
                h('span', { 'class': 'ep-label' }, t('field.approver')), value(approver),
                h('span', { 'class': 'ep-label' }, t('field.status')), h('div', {}, badge(claim.status)),
                h('label', { 'for': 'ep-note' }, t('field.note')),
                edit ? h('textarea', { id: 'ep-note', rows: 1, 'class': 'ep-wide', value: claim.note, oninput: function () { claim.note = this.value; touch(); } })
                    : h('div', { 'class': 'ep-value ep-wide' }, claim.note)));
        }
        function value(text) { return h('div', { 'class': 'ep-value' }, text); }

        function linesTable(edit) {
            var sum = h('td', { 'class': 'ep-num' }, h('strong', {}, yen(total())));
            var heads = [['No', 34], [t('field.use_date'), 128, 'date'], [t('field.account_no'), 56, 'no'], [t('field.account'), 170, 'account'], [data.project_label, 124, 'project'], [t('field.content'), 210, 'content'], [t('field.amount'), 128, 'amount'], [t('field.invoice_no'), 140, 'invoice'], [t('field.receipt'), 158, 'receipt']];
            if (edit) { heads.push(['', 74]); }
            return h('table', { 'class': 'ep-table ep-lines' },
                h('thead', {}, h('tr', {}, heads.map(function (c) { var width = { style: 'width:' + c[1] + 'px' }; return c[2] ? sortHead(c[0], c[2], order, show, width) : h('th', width, c[0]); }))),
                h('tbody', {},
                    sortedLines(rows, order, check).map(function (row) { return edit ? editLine(row, rows.indexOf(row), sum) : readLine(row, rows.indexOf(row)); }),
                    rows.length === 0 && h('tr', {}, h('td', { colspan: heads.length, 'class': 'ep-center ep-muted' }, t('no_lines'))),
                    edit && h('tr', {}, h('td', { colspan: heads.length },
                        button(t('add_line'), 'ep-small', function () { message = null; insert(rows.length, blank()); }),
                        h('span', { 'class': 'ep-muted' }, t('gap') + t('add_line_note') + (data.ocr || rows.some(function (row) { return row.source === 'ocr'; }) ? t('yellow_lines') : '')))),
                    h('tr', {}, h('td', { colspan: 6, 'class': 'ep-num' }, h('strong', {}, t('total'))), sum, h('td', { colspan: heads.length - 7 }))));
        }

        function readLine(row, index) {
            var free = !row.invoice_no && check.free(row);
            return h('tr', { 'class': row.source === 'ocr' ? 'ep-ai' : '' },
                h('td', { 'class': 'ep-center' }, index + 1), h('td', { 'class': 'ep-center' }, md(row.use_date)), h('td', { 'class': 'ep-center' }, row.account_no),
                h('td', {}, (items[row.account_no] || {}).name || row.old_account, h('div', { 'class': 'ep-auto' }, why(row))),
                h('td', {}, row.project), h('td', {}, h('div', { 'class': 'ep-text' }, row.content), row.payee && h('div', { 'class': 'ep-muted' }, t('field.payee') + t('colon') + row.payee)),
                h('td', { 'class': 'ep-num' }, yen(row.amount), row.tax_rate ? h('div', { 'class': 'ep-muted' }, data.tax[row.tax_rate]) : claim.status.kind !== 'done' && h('div', { 'class': 'ep-warn' }, check.tax(row))),
                h('td', { 'class': 'ep-center' }, row.invoice_no || (free && h('span', { 'class': 'ep-muted' }, t('free'))), h('div', { 'class': 'ep-warn' }, check.invoice(row))),
                h('td', { 'class': 'ep-center' }, row.no_receipt ? noReceiptInfo(data, row) : [receiptLink(row), evidenceInfo(row)]));
        }
        function copyButton(row, index) {
            return button(t('copy_line'), 'ep-small', function () {
                // 明細のコピー: only the files (and why there is none) are not copied, the number and the date stay
                message = null;
                insert(index + 1, asNew(row));
            });
        }
        // a line with the values of another one: a line of its own. 科目 of a line without a number goes along
        function asNew(row, more) { return Object.assign({}, row, { id: null, key: null, source: 'copy', tax_note: '' }, noFiles(), more); }
        function noFiles() { return { receipt: null, file: null, dropReceipt: false, evidence: null, evidenceFile: null, dropEvidence: false, no_receipt_reason: '', no_receipt_note: '' }; }

        function editLine(row, index, sum) {
            var bad = Object.keys(errors).filter(function (key) { return key.indexOf('rows.' + index + '.') === 0; });
            var error = function (name) { return (errors['rows.' + index + '.' + name] || [])[0]; };
            // what is wrong, or still missing on a saved line
            var say = function (key) { return (key === 'account_no' && row.no_such ? t('no_such_item', { no: row.no_such }) : '') || error(key) || (key === 'amount' && noAmount(row.amount) ? t('amount_whole') : check.lack(row, key)); };
            // what the server has said of a value is no longer true when it is changed
            var fixed = function (key) { delete errors['rows.' + index + '.' + key]; touch(); };
            var auto = h('div', { 'class': 'ep-auto' });
            var dateWarn = h('div', { 'class': 'ep-warn' }), accountWarn = h('div', { 'class': 'ep-warn' }), amountWarn = h('div', { 'class': 'ep-warn' }), taxWarn = h('div', { 'class': 'ep-warn' });
            var invoiceNote = h('div');
            var reason = h('div'), asked = null;
            var no = h('input', { type: 'text', inputmode: 'numeric', 'aria-label': t('field.account_no'), value: row.no_such || row.account_no || '', onchange: function () {
                var typed = half(this.value).trim();
                if (typed && !items[Number(typed)]) {
                    // no such number: it stays as it was typed, and is not saved. No item is shown beside it, so the one of before can be
                    // chosen again too
                    row.no_such = typed;
                    name.value = '';
                    fixed('account_no');
                    notes();
                    return;
                }
                pick(typed && Number(typed));
            } });
            var name = select([['', '']].concat(data.items.map(function (item) { return [item.no, item.name]; })), row.no_such ? null : row.account_no, function () { pick(this.value); }, { 'aria-label': t('field.account') });
            var tax = select(taxOptions(data, true), row.tax_rate, function () {
                // the line keeps its rate until the two amounts are entered
                if (this.value === 'both') { this.value = row.tax_rate || ''; splitDialog(row); return; }
                row.tax_rate = this.value;
                row.tax_by = 'hand';
                row.tax_note = '';
                fixed('tax_rate');
                notes();
            }, { 'aria-label': t('field.tax_rate') });

            // the number and the name are one value; what a person chose is never overwritten by the words
            function pick(value) {
                var was = row.account_no;
                row.no_such = '';
                row.account_no = items[value] ? Number(value) : null;
                row.account_by = row.account_no ? 'manual' : '';
                row.account_reason = '';
                no.value = row.account_no || '';
                name.value = row.account_no || '';
                followItem(items, row, was);
                tax.value = row.tax_rate;
                fixed('account_no');
                notes();
            }
            function notes() {
                auto.textContent = why(row);
                dateWarn.textContent = say('use_date');
                accountWarn.textContent = say('account_no') || check.account(row);
                amountWarn.textContent = say('amount');
                taxWarn.textContent = error('tax_rate') || taxNote(row) || check.tax(row);
                draw(invoiceNote, check.invoice(row) ? h('div', { 'class': 'ep-warn' }, check.invoice(row))
                    : !row.invoice_no && check.free(row) && h('div', { 'class': 'ep-muted ep-center' }, t('free')));
                // drawn again only when it comes or goes: the person may be typing in it
                if (check.noReceipt(row) !== asked) {
                    asked = check.noReceipt(row);
                    draw(reason, asked ? reasonEdit(row) : (row.evidence || row.evidenceFile) && evidenceEdit(row));
                }
                draw(sum, h('strong', {}, yen(total())));
            }
            var text = function (key, label) {
                return h('input', { type: 'text', 'aria-label': label, value: row[key] || '', oninput: function () { row[key] = this.value; fixed(key); }, onchange: notes });
            };
            notes();
            return h('tr', { 'class': (row.source === 'ocr' ? 'ep-ai' : '') + (bad.length ? ' ep-bad' : '') },
                h('td', { 'class': 'ep-center' }, index + 1),
                h('td', {}, h('input', { type: 'date', 'aria-label': t('field.use_date'), value: row.use_date || '', onchange: function () { row.use_date = this.value; fixed('use_date'); notes(); } }), dateWarn),
                h('td', {}, no), h('td', {}, name, auto, accountWarn),
                h('td', {}, text('project', data.project_label)),
                h('td', {}, h('textarea', { rows: 2, 'aria-label': t('field.content'), value: row.content || '', oninput: function () { row.content = this.value; fixed('content'); }, onchange: notes }),
                    h('div', { 'class': 'ep-sub' }, h('span', {}, t('field.payee')), text('payee', t('field.payee')))),
                h('td', {}, h('input', {
                    type: 'text', inputmode: 'numeric', 'class': 'ep-num', 'aria-label': t('field.amount'), value: yen(row.amount),
                    onchange: function () {
                        row.amount = amountOf(this.value);
                        this.value = yen(row.amount);
                        fixed('amount'); notes();
                    }
                }), amountWarn, h('div', { 'class': 'ep-sub' }, tax), taxWarn),
                h('td', {}, h('input', {
                    type: 'text', 'aria-label': t('field.invoice_no'), value: row.invoice_no || '',
                    onchange: function () { row.invoice_no = toInvoice(this.value); this.value = row.invoice_no; fixed('invoice_no'); notes(); }
                }), invoiceNote),
                h('td', { 'class': 'ep-center' }, receiptEdit(row), reason),
                h('td', { 'class': 'ep-center' }, copyButton(row, index),
                    h('div', { style: 'margin-top:4px' }, button('×', 'ep-small ep-red', function () { rows.splice(index, 1); errors = {}; message = null; touch(); show(); }, { 'aria-label': t('delete_line', { n: index + 1 }) }))));
        }

        function receiptLink(row) {
            return row.receipt ? h('a', { href: data.base + '/claim/' + claim.id + '/receipts/' + row.id }, '📎 ' + row.receipt.name) : h('span', { 'class': 'ep-muted' }, t('none'));
        }
        function receiptEdit(row) {
            var warn = h('div', { 'class': 'ep-warn', role: 'alert' });
            var choose = fileField(warn, function (file) { row.file = file; row.dropReceipt = false; touch(); show(); });
            var remove = button('×', 'ep-small ep-red', function () { row.file = null; row.dropReceipt = !!row.receipt; touch(); show(); }, { 'aria-label': t('detach') });
            if (row.file) { return h('div', {}, '📎 ' + row.file.name + ' ', h('div', { 'class': 'ep-muted' }, t('with_saving') + ' ', remove)); }
            if (check.hasReceipt(row)) {
                // a picture without values (「あとで入れる」, a reading that was cut off): it can be read, or looked at, from here
                return h('div', {}, receiptLink(row), ' ', remove, none(row.use_date) && none(row.amount)
                    && h('div', { style: 'margin-top:4px' }, button(data.ocr ? t('read_line') : t('look_line'), 'ep-small ep-orange', function () { ocrDialog(row); })));
            }
            return h('div', {}, h('span', { 'class': 'ep-muted' }, t('none') + ' '), button(t('attach'), 'ep-small', function () { choose.click(); }), ' ',
                button('📷', 'ep-small', function () { takePhoto(title(), t('ask_receipt'), function (file) { photoOf(row, file); }); }, { title: t('attach_photo'), 'aria-label': t('attach_photo') }), choose, warn);
        }
        // 領収書が無い理由 and 代わりの証跡: the reason is asked before the claim is applied, the file is up to the person
        function reasonEdit(row) {
            var warn = h('div', { 'class': 'ep-warn' });
            var say = function () { warn.textContent = row.no_receipt_reason ? '' : t('reason_needed'); };
            say();
            return h('div', { 'class': 'ep-reason' }, warn,
                select(reasonOptions(data), row.no_receipt_reason, function () { row.no_receipt_reason = this.value; touch(); say(); }, { 'aria-label': t('field.no_receipt_reason') }),
                h('input', { type: 'text', 'aria-label': t('field.no_receipt_note'), placeholder: t('field.no_receipt_note'), value: row.no_receipt_note || '', oninput: function () { row.no_receipt_note = this.value; touch(); } }),
                evidenceEdit(row));
        }
        function evidenceEdit(row) {
            var warn = h('div', { 'class': 'ep-warn', role: 'alert' });
            var choose = fileField(warn, function (file) { row.evidenceFile = file; row.dropEvidence = false; touch(); show(); });
            var remove = button('×', 'ep-small ep-red', function () { row.evidenceFile = null; row.dropEvidence = !!row.evidence; touch(); show(); }, { 'aria-label': t('evidence_detach') });
            if (row.evidenceFile) { return h('div', {}, t('evidence') + ' 📎 ' + row.evidenceFile.name + ' ', h('div', { 'class': 'ep-muted' }, t('with_saving') + ' ', remove)); }
            if (row.evidence && !row.dropEvidence) { return h('div', {}, t('evidence') + ' ', evidenceLink(row), ' ', remove); }
            return h('div', {}, button(t('evidence_attach'), 'ep-small', function () { choose.click(); }, { title: t('evidence_help') }), choose, warn);
        }
        // 「使う」: the picture is kept at once. A claim not saved yet is made first (its head only), a line not
        // saved yet gets its place with the picture (row null: a new line). What is typed and not saved stays so.
        function keep(row, file) {
            var line = row || blank();
            if (!row) { rows.push(line); }
            busy = true;
            message = { text: t('photo_saving') };
            show();
            return (claim.id ? Promise.resolve() : api(data, 'POST', '/claim', bodyOf(data, claim, [])).then(function (json) {
                claim = json.claim;
                month = claim.month;
                address(root, data.base + '/claim/' + claim.id);
            })).then(function () {
                return api(data, 'POST', '/claim/' + claim.id + (line.id ? '/file/' + line.id : '/photo'), fileForm(claim, file, line));
            }).then(function (json) {
                // the screen goes on, unless another one has changed the claim meanwhile
                claim.version = json.version || claim.version;
                claim.seen = json.seen || claim.seen;
                // the receipt, and with it no reason for having none. 代わりの証跡 stays, the saved one and the one that waits
                Object.assign(line, { id: json.row.id, receipt: json.row.receipt, file: null, dropReceipt: false, no_receipt_reason: '', no_receipt_note: '' });
                claim.rows = claim.rows.some(function (r) { return r.id === line.id; })
                    ? claim.rows.map(function (r) { return r.id === line.id ? json.row : r; }) : claim.rows.concat([json.row]);
                busy = false;
                return line;
            }, function (e) {
                // not lost: it goes with the next saving
                Object.assign(line, { file: file, dropReceipt: false });
                touch();
                busy = false;
                message = { text: t('photo_failed', { error: e.message, n: rows.indexOf(line) + 1 }), error: true };
                show();
                throw e;
            });
        }
        function photoOf(row, file) {
            keep(row, file).then(function () { message = { text: t('photo_kept', { n: rows.indexOf(row) + 1 }) }; show(); }, function () { return null; });
        }

        function foot(edit) {
            // the ones of an open claim save it first. The first of them that goes on is the one with the name of the workflow
            var steps = claim.actions.filter(function (a) { return a.apply; });
            var main = steps.filter(function (a) { return !a.back; })[0];
            return h('div', { 'class': 'ep-foot', 'data-exment-fab-avoid': '' },
                h('span', { 'class': 'ep-muted' }, edit ? t('may_save') : lockedText(claim),
                    claim.own_approval && t('gap') + t('own_approval')),
                edit && button(t('save_draft'), '', function () { save(); }, { disabled: busy }),
                button(t('excel'), 'ep-green', function () {
                    (dirty || !claim.id ? save() : Promise.resolve(true)).then(function (ok) {
                        if (!ok) { return; }
                        if (tooMany()) { message = { text: tooMany(), error: true }; show(); return; }
                        location.href = data.base + '/claim/' + claim.id + '/excel';
                    });
                }, { disabled: busy }),
                // a claim not saved yet has no steps: they are known once it is saved
                (!claim.id || main) && button(t('do_step', { step: main ? main.name : t('apply') }), 'ep-blue', function () { apply(main); }, { disabled: busy }),
                claim.actions.filter(function (a) { return a !== main; }).map(function (a) {
                    return button(a.name, a.back ? 'ep-red' : 'ep-blue', function () { if (a.apply) { apply(a); } else { stepDialog(a); } }, { disabled: busy });
                }));
        }

        // ---- lines
        function blank() { return Object.assign({ id: null, use_date: '', account_no: null, account: '', account_by: '', account_reason: '', old_account: '', project: '', content: '', payee: '', amount: null, tax_rate: '', invoice_no: '', source: 'manual' }, noFiles()); }
        function insert(at, row) { rows.splice(at, 0, row); errors = {}; touch(); show(); }

        // ---- saving: the values first, then the files of the lines that have a new one
        function save() {
            busy = true;
            message = { text: t('saving') };
            show();
            // the files to put on or take off, by the place of the line now: it comes back by date
            var files = [];
            rows.forEach(function (row, index) {
                [['file', 'file', 'dropReceipt', t('field.receipt')], ['evidence', 'evidenceFile', 'dropEvidence', t('evidence')]].forEach(function (f) {
                    if (row[f[1]] || row[f[2]]) { files.push({ index: index, path: f[0], key: f[1], drop: f[2], file: row[f[1]], gone: row[f[2]], name: f[3] }); }
                });
            });
            var isNew = !claim.id;
            return api(data, 'POST', isNew ? '/claim' : '/claim/' + claim.id, bodyOf(data, claim, rows)).then(function (json) {
                // a file stays on its line until the server has it: when it does not arrive, it goes with the next saving
                var lineOf = function (list, f) { return list.filter(function (row) { return row.id === json.ids[f.index]; })[0]; };
                var put = function (left) {
                    rows.forEach(function (row) { row.file = row.evidenceFile = null; row.dropReceipt = row.dropEvidence = false; });
                    left.forEach(function (f) { var row = lineOf(rows, f); row[f.key] = f.file; row[f.drop] = f.gone; });
                    dirty = left.length > 0;
                };
                take(json.claim);
                put(files);
                if (isNew) { address(root, data.base + '/claim/' + claim.id); }
                var failed = [];
                return files.reduce(function (before, f) {
                    return before.then(function () {
                        return api(data, f.file ? 'POST' : 'DELETE', '/claim/' + claim.id + '/' + f.path + '/' + json.ids[f.index], f.file ? fileForm(claim, f.file) : { version: claim.version, seen: claim.seen }).then(function (done) {
                            // for the case that the claim cannot be read again below
                            claim.version = done.version || claim.version;
                            claim.seen = done.seen || claim.seen;
                            [rows, claim.rows].forEach(function (list) { Object.assign(lineOf(list, f), { receipt: done.row.receipt, evidence: done.row.evidence }); });
                        }).catch(function (e) {
                            f.error = t('file_error', { n: rows.indexOf(lineOf(rows, f)) + 1, file: f.name, error: e.message });
                            failed.push(f);
                        });
                    });
                }, Promise.resolve()).then(function () {
                    return files.length > 0 ? api(data, 'GET', '/claim/' + claim.id + '/data').catch(function () { return null; }) : null;
                }).then(function (again) {
                    if (again) { take(again.claim); }
                    put(failed);
                    var look = check.saved(rows, numbered);
                    message = failed.length ? { text: t('files_failed', { errors: failed.map(function (f) { return f.error; }).join(t('gap')) }), error: true } : { text: t('saved') + look, warn: !!look };
                    return failed.length === 0;
                });
            }).catch(function (e) {
                errors = e.fields || {};
                message = saveError(e);
                // saved before, and changed in another tab since: this address would open one more new claim
                if (e.old && !claim.id) { Object.assign(message, { old: false, list: data.base }); }
                return false;
            }).then(function (ok) { busy = false; show(); return ok; });
        }

        function numbered(row, index) { return t('no', { n: index + 1 }); }

        // ---- 申請・承認・差し戻し
        // step: none for a claim that is not saved yet
        function apply(step) {
            (dirty || !claim.id ? save() : Promise.resolve(true)).then(function (ok) {
                if (!ok) { return; }
                var action = claim.actions.filter(function (a) { return step ? a.id === step.id : a.apply && !a.back; })[0];
                // giving it back needs nothing more in it
                if (action && action.back) { stepDialog(action); return; }
                // the server asks the same (Claims::checkStep)
                var lacks = check.lackText(rows, numbered);
                var missing = rows.map(function (row, index) { return check.noReceipt(row) && !row.no_receipt_reason ? numbered(row, index) : ''; }).filter(Boolean);
                var stop = tooMany() || (lacks ? t('not_applied', { lacks: lacks }) : missing.length > 0 ? t('reason_missing', { lines: missing.join(t('comma')) }) : '');
                if (stop) {
                    message = { text: stop, error: true };
                    show();
                    return;
                }
                if (action) { stepDialog(action); }
            });
        }
        function stepDialog(action) {
            var without = claim.rows.map(function (row, index) { return row.no_receipt ? [numbered(row, index), t('yen', { n: yen(row.amount) }), reasonText(data, row), row.no_receipt_note].filter(Boolean).join(t('gap')) : ''; }).filter(Boolean);
            var tax = action.back ? '' : check.taxText(claim.rows, numbered);
            actionDialog(data, action, claim, [
                h('p', {}, h('strong', {}, claim.title), t('gap') + t('lines_total', { n: claim.rows.length, total: yen(claim.total) })),
                tax && h('div', { 'class': 'ep-note ep-field ep-yellow' }, tax + (claim.can_edit ? t('tax_may_apply') : '')),
                // the approver checks these
                without.length > 0 && h('div', { 'class': 'ep-note ep-field ep-yellow' }, h('strong', {}, t('without_receipt', { n: without.length })), without.map(function (line) { return h('div', {}, line); }))
            ], function (next) {
                take(next);
                message = { text: t('step_done', { step: action.name }) };
                show();
            });
        }

        // ---- 前月から複写
        function copyDialog() {
            var d = dialog(t('copy_title'));
            var sources = [], loaded = {}, state = { source: null, rows: null, dates: 'empty', chosen: {} };
            draw(d.body, h('p', { 'class': 'ep-muted' }, t('loading')));
            api(data, 'GET', '/sources' + (claim.id ? '?claim=' + claim.id : '')).then(function (json) {
                sources = json.sources;
                if (sources.length === 0) { only(h('p', {}, t('copy_none'))); return; }
                // the month just before 対象月, else the newest
                choose(sources.filter(function (s) { return s.month < claim.month; })[0] || sources[0]);
            }).catch(failed);

            function failed(e) { only(h('div', { 'class': 'ep-note ep-error', role: 'alert' }, e.message)); }
            function only(what) { draw(d.body, what, h('div', { 'class': 'ep-foot' }, h('span'), button(t('close'), '', d.close))); }
            // the lines of a claim are read when it is chosen
            function choose(source) {
                state.source = source;
                state.rows = loaded[source.id] || null;
                state.chosen = {};
                (state.rows || []).forEach(function (row) { state.chosen[row.id] = !row.receipt; });
                draws();
                if (state.rows) { return; }
                api(data, 'GET', '/sources/' + source.id).then(function (json) {
                    loaded[source.id] = json.rows;
                    if (state.source === source) { choose(source); }
                }).catch(function (e) { if (state.source === source) { failed(e); } });
            }
            function draws() {
                var lines = state.rows || [];
                var count = lines.filter(function (row) { return state.chosen[row.id]; }).length;
                var same = sources.filter(function (s) { return s.month === state.source.month; }).length;
                draw(d.body,
                    h('div', { 'class': 'ep-field' }, h('label', { 'for': 'ep-source' }, t('copy_from')),
                        select(sources.map(function (s) { return [s.id, t('copy_choice', { title: s.title || monthName(s.month), status: s.status, n: s.lines, total: yen(s.total) })]; }), state.source.id,
                            function () { var id = Number(this.value); choose(sources.filter(function (s) { return s.id === id; })[0]); }, { id: 'ep-source' }),
                        same > 1 && h('div', { 'class': 'ep-auto' }, t('copy_same_month', { month: monthName(state.source.month), n: same }))),
                    !state.rows ? h('p', { 'class': 'ep-muted' }, t('loading')) : h('div', { 'class': 'ep-scroll' }, h('table', { 'class': 'ep-table' },
                        h('thead', {}, h('tr', {},
                            h('th', {}, h('input', { type: 'checkbox', 'aria-label': t('pick_all'), checked: count === lines.length, onchange: function () { var on = this.checked; lines.forEach(function (row) { state.chosen[row.id] = on; }); draws(); } })),
                            [t('field.use_date'), t('field.item'), data.project_label, t('field.content'), t('field.amount'), t('field.receipt')].map(function (name) { return h('th', {}, name); }))),
                        h('tbody', {}, lines.map(function (row) {
                            return h('tr', {},
                                h('td', { 'class': 'ep-center' }, h('input', { type: 'checkbox', 'aria-label': md(row.use_date) + ' ' + row.content, checked: state.chosen[row.id], onchange: function () { state.chosen[row.id] = this.checked; draws(); } })),
                                h('td', { 'class': 'ep-center' }, md(row.use_date)), h('td', {}, row.account_no, ' ', (items[row.account_no] || {}).name || row.old_account),
                                h('td', {}, row.project), h('td', {}, row.content), h('td', { 'class': 'ep-num' }, yen(row.amount)),
                                h('td', { 'class': 'ep-center ep-muted' }, row.receipt ? t('copy_no_receipt') : t('none')));
                        })))),
                    h('div', { 'class': 'ep-field', style: 'margin-top:12px' }, h('strong', {}, t('field.use_date')),
                        radio('empty', t('copy_empty')), hasMonth() && radio('same', t('copy_same', { month: monthName(claim.month, 'month_only') }))),
                    h('div', { 'class': 'ep-note' }, t('copy_note', { project: data.project_label })),
                    h('div', { 'class': 'ep-foot' }, h('span'), button(t('cancel'), '', d.close), button(t('copy_run', { n: count }), 'ep-blue', copy, { disabled: count === 0 })));
            }
            function radio(value, label) {
                return h('label', { 'class': 'ep-check' }, h('input', { type: 'radio', name: 'ep-dates', checked: state.dates === value, onchange: function () { state.dates = value; } }), ' ' + label);
            }
            function copy() {
                var copied = state.rows.filter(function (row) { return state.chosen[row.id]; }).map(function (row) {
                    return asNew(row, { invoice_no: '', use_date: state.dates === 'same' ? sameDay(row.use_date) : '' });
                });
                rows = rows.concat(copied);
                errors = {};
                message = { text: t('copied', { n: copied.length }) };
                touch();
                d.close();
                show();
            }
        }
        // the same day of 対象月; the last day when that month is shorter (10/31 → 11/30). A line without a date stays without
        function hasMonth() { return /^\d{4}-\d{2}$/.test(claim.month || ''); }
        function sameDay(date) {
            if (!date || !hasMonth()) { return ''; }
            var y = Number(claim.month.slice(0, 4)), m = Number(claim.month.slice(5, 7));
            var day = Math.min(Number(date.slice(8, 10)), new Date(y, m, 0).getDate());
            return claim.month + '-' + String(day).padStart(2, '0');
        }

        // ---- 10% and 8% on one receipt: a line has one rate, so it becomes two
        function splitDialog(row) {
            var d = dialog(t('split_title'), 'ep-narrow'), amounts = { 10: null, 8: null };
            var error = h('div', { 'class': 'ep-warn', role: 'alert' });
            draw(d.body, h('p', {}, t('split_note'), !none(row.amount) && h('div', {}, t('split_of', { total: yen(row.amount) }))), splitFields(amounts, function () { return toAmount(row.amount); }).place, error,
                h('div', { 'class': 'ep-foot' }, h('span'), button(t('cancel'), '', d.close), button(t('split_run'), 'ep-blue', function () {
                    if (splitLack(amounts)) { error.textContent = splitLack(amounts); return; }
                    d.close();
                    split(row, amounts);
                })));
            d.body.querySelector('input').focus();
        }
        // the line keeps the 10%, one for the 8% comes right after it, with its own copy of the files.
        // file: the receipt, when it is at hand. said: goes before the notice
        function split(row, amounts, file, said) {
            var differs = splitDiffers(amounts, toAmount(row.amount));
            var second = asNew(row, { source: row.source, amount: amounts[8], tax_rate: '8', tax_by: 'hand', no_receipt_reason: row.no_receipt_reason, no_receipt_note: row.no_receipt_note });
            Object.assign(row, { amount: amounts[10], tax_rate: '10', tax_by: 'hand', tax_note: '' });
            busy = true;
            show();
            // each file on its own: when one cannot be read now, the other one still goes along
            var put = function (key, name, copy) { return copy.then(function (got) { second[key] = got; return ''; }, function () { return name; }); };
            Promise.all([
                put('file', t('field.receipt'), copyOf(file || row.file, !row.dropReceipt && row.receipt)),
                put('evidenceFile', t('evidence'), copyOf(row.evidenceFile, !row.dropEvidence && row.evidence))
            ]).then(function (names) {
                names = names.filter(Boolean);
                var missing = names.length ? t('split_no_file', { files: names.join(t('and')) }) : '';
                busy = false;
                message = { text: [said, t('split_done'), differs, missing].filter(Boolean).join(''), warn: !!(differs || missing) };
                insert(rows.indexOf(row) + 1, second);
            });
        }
        // a file of a line for another one: the one that is not saved yet, else the one the server has
        function copyOf(file, saved) {
            if (file || !saved) { return Promise.resolve(file || null); }
            return fetch(saved.url, { credentials: 'same-origin' }).then(function (response) {
                // redirected: the page of the login, which is no receipt
                if (!response.ok || response.redirected) { throw new Error(String(response.status)); }
                return response.blob();
            }).then(function (blob) { return new File([blob], saved.name, { type: saved.type || blob.type }); });
        }

        // ---- 領収書の読み取り. Without the AI-OCR it is the same dialog: the picture beside empty fields, and nothing is sent
        // line: one whose receipt is saved and has no values yet
        function ocrDialog(line) {
            var name = data.ocr ? t('read_ai') : t('read_off');
            var d = reading = dialog(name);
            d.asks = true;
            if (line) { saved(line); } else { start(); }

            // what the line has already stays (typed)
            function saved(line) {
                draw(d.body, h('p', { role: 'status' }, t('loading')));
                copyOf(null, line.receipt).then(function (file) {
                    if (document.contains(d.body)) { read(file, false, line, line); }
                }, function () {
                    if (document.contains(d.body)) { draw(d.body, h('div', { 'class': 'ep-note ep-error', role: 'alert' }, t('not_opened')), h('div', { 'class': 'ep-foot' }, h('span'), button(t('close'), '', d.close))); }
                });
            }
            function start(error) {
                d.clean();
                d.title(name);
                var choose = h('input', { type: 'file', accept: ACCEPT, style: 'display:none', onchange: function () { if (this.files[0]) { read(this.files[0]); } } });
                var drop = h('div', {
                    'class': 'ep-drop',
                    ondragover: function (e) { e.preventDefault(); drop.classList.add('ep-over'); },
                    ondragleave: function () { drop.classList.remove('ep-over'); },
                    ondrop: function (e) { e.preventDefault(); drop.classList.remove('ep-over'); if (e.dataTransfer.files[0]) { read(e.dataTransfer.files[0]); } }
                }, button(t('by_camera'), 'ep-orange', function () { takePhoto(title(), data.ocr ? t('ask_read') : t('ask_use'), taken); }), ' ',
                    button(t('file_choose'), '', function () { choose.click(); }), choose, h('p', { 'class': 'ep-muted', style: 'margin:10px 0 0' }, t('drop_note', { size: sizeMax() })));
                draw(d.body,
                    error && h('div', { 'class': 'ep-note ep-field ep-error', role: 'alert' }, error),
                    h('div', { 'class': 'ep-note ep-field' + (data.ocr ? '' : ' ep-yellow') }, data.ocr ? t('ai_note') + (data.ocr_pdf ? '' : t('gap') + t('pdf_note')) : t('off_note')),
                    drop, h('div', { 'class': 'ep-foot' }, h('span'), button(t('cancel'), '', d.close)));
            }
            // from the camera: kept first, then read. The values go to the line it was kept on
            function taken(file) {
                draw(d.body, h('p', {}, t('photo_saving')));
                keep(null, file).then(function (row) {
                    if (!document.contains(d.body)) { kept(row); return; }
                    message = null;
                    show();
                    read(file, false, row);
                }, function () { d.close(); });
            }
            function kept(row) {
                message = { text: t('kept', { n: rows.indexOf(row) + 1 }) + (data.ocr && none(row.use_date) && none(row.amount) ? t('kept_read') : ''), warn: true };
                show();
            }
            // row: the line the picture is already on. typed: what was entered by hand before another try
            function read(file, consent, row, typed) {
                if (!row && !fits(file)) { start(notTaken()); return; }
                d.onclose = row ? function () { kept(row); } : null;
                if (!data.ocr) { confirm(file, { read: false, message: '', again: false, values: {} }, row, typed); return; }
                var stop = function () { return button(row ? t('later') : t('cancel'), '', d.leave); };
                // the server knows this request by it, when its answer does not come through (crypto.randomUUID is not there on http)
                var word = Array.from(crypto.getRandomValues(new Uint8Array(16)), function (n) { return n.toString(16).padStart(2, '0'); }).join('');
                var slow = h('p', { 'class': 'ep-muted', role: 'status' });
                setTimeout(function () { slow.textContent = t('reading_slow'); }, 15000);
                d.waiting = true;
                draw(d.body, h('p', { role: 'status' }, t('reading', { file: file.name })), slow, h('div', { 'class': 'ep-foot' }, h('span'), stop()));
                forAi(file).then(function (copy) {
                    var form = new FormData();
                    form.append('file', copy);
                    form.append('word', word);
                    if (consent) { form.append('consent', '1'); }
                    return api(data, 'POST', '/ocr', form).catch(function (e) {
                        // the web server did not wait for an AI that takes minutes: it reads on, and is asked for its answer
                        if (e.status && [408, 502, 503, 504, 524].indexOf(e.status) < 0) { throw e; }
                        return api(data, 'GET', '/ocr/' + word).catch(function () { throw e; });
                    });
                }).then(function answer(json) {
                    // the AI has not answered yet: asked again, as long as the dialog is there. The server says when it is too late
                    if (!json.result || !json.result.wait || !document.contains(d.body)) { return json; }
                    return new Promise(function (resolve) { setTimeout(resolve, 2000); }).then(function () {
                        return document.contains(d.body) ? api(data, 'GET', '/ocr/' + json.result.wait).then(answer) : json;
                    });
                }).then(function (json) {
                    // closed meanwhile
                    if (!document.contains(d.body)) { return; }
                    if (json.consent) {
                        d.waiting = false;
                        draw(d.body, h('p', { style: 'white-space:pre-wrap' }, json.consent), h('div', { 'class': 'ep-foot' }, h('span'), stop(), button(t('consent'), 'ep-orange', function () { read(file, true, row, typed); })));
                        return;
                    }
                    confirm(file, json.result, row, typed);
                }, function (e) {
                    if (!document.contains(d.body)) { return; }
                    // no receipt at all, as a text called .jpg: another file is asked for
                    if (e.status === 422 && !row) { start(e.message); return; }
                    // the picture stays, and the values can be entered by hand
                    confirm(file, { read: false, message: t('read_failed', { error: e.message }), again: true, values: {} }, row, typed);
                });
            }
            // keptRow: the line the picture is already on. row.split: the two amounts of a receipt with 10% and 8%
            function confirm(file, result, keptRow, typed) {
                d.title(result.read ? t('confirm_title') : t('enter_title'));
                var url = URL.createObjectURL(file), closed = d.onclose;
                d.waiting = false;
                d.holds = !!result.read;
                d.onclose = function () { URL.revokeObjectURL(url); if (closed) { closed(); } };
                var values = Object.assign({}, result.values);
                var row = Object.assign(blank(), { source: result.read ? 'ocr' : 'manual' }, values, { file: file });
                if (row.account_no) { row.account_by = 'receipt'; }
                var others = rows.filter(function (r) { return r !== keptRow; });
                var project = others.length ? others[others.length - 1].project : '';
                var label = function (key) { return key === 'project' ? data.project_label : key === 'amount' ? t('amount_with_tax') : t('field.' + (key === 'account_no' ? 'item' : key)); };
                row.project = project;
                // what was typed before another try stays, whatever the AI reads
                if (typed) {
                    ['use_date', 'payee', 'amount', 'invoice_no', 'content', 'project'].forEach(function (key) { if (!none(typed[key])) { row[key] = typed[key]; delete values[key]; } });
                    if (typed.account_no) { Object.assign(row, { account_no: typed.account_no, account_by: typed.account_by || 'manual', account_reason: typed.account_reason || '' }); delete values.account_no; }
                    if (typed.tax_rate || typed.split) { Object.assign(row, { tax_rate: typed.tax_rate, tax_by: typed.tax_by, split: typed.split }); delete values.tax_rate; delete values.split; }
                }
                // the item says the rate that was not read
                if (row.account_no && !row.split) { followItem(items, row, null); }
                // where a value comes from: said for what the AI read
                var line = function (key, input, where) {
                    var tax = key === 'tax_rate';
                    var got = !!(values[key] || (tax && values.split)), empty = none(row[key]) && !(tax && row.split);
                    return h('tr', { 'class': got ? 'ep-read' : '' }, h('th', {}, label(key)), h('td', {}, input),
                        result.read && h('td', { 'class': 'ep-muted' }, got ? where : key === 'project' ? (project && row.project === project ? t('as_before') : '') : empty ? t('unread') : ''));
                };
                var text = function (key) { return h('input', { type: 'text', 'aria-label': label(key), value: none(row[key]) ? '' : row[key], oninput: function () { row[key] = this.value; if (two) { two.notes(); } } }); };
                var rate = h('div'), two = null;
                var error = h('div', { 'class': 'ep-warn', role: 'alert' });
                var drawRate = function () {
                    two = row.split ? splitFields(row.split, function () { return toAmount(row.amount); }) : null;
                    draw(rate, select(taxOptions(data, true), row.split ? 'both' : row.tax_rate, function () {
                        row.split = this.value === 'both' ? { 10: null, 8: null } : null;
                        row.tax_rate = row.split ? '' : this.value;
                        row.tax_by = 'hand';
                        row.tax_note = '';
                        drawRate();
                        rate.querySelector(row.split ? 'input' : 'select').focus();
                    }, { 'aria-label': label('tax_rate') }), two && two.place, taxNote(row) && h('div', { 'class': 'ep-warn' }, taxNote(row)));
                };
                drawRate();
                draw(d.body,
                    result.message && h('div', { 'class': 'ep-note ep-field ep-yellow', role: 'status' }, result.message,
                        result.again && [' ', button(t('read_again'), 'ep-small', function () { URL.revokeObjectURL(url); read(file, false, keptRow, row); })]),
                    h('div', { 'class': 'ep-ocr' },
                        h('div', {}, h('div', { 'class': 'ep-preview' }, paper(url, file.type)), h('p', { 'class': 'ep-muted ep-center' }, file.name)),
                        h('div', {}, h('table', { 'class': 'ep-table' },
                            h('thead', {}, h('tr', {}, h('th', {}, t('head_item')), h('th', {}, result.read ? t('head_read') : t('head_value')), result.read && h('th', {}, t('head_from')))),
                            h('tbody', {},
                                line('use_date', h('input', { type: 'date', 'aria-label': label('use_date'), value: row.use_date || '', onchange: function () { row.use_date = this.value; } }), t('from_date')),
                                line('payee', text('payee'), t('from_payee')),
                                line('amount', text('amount'), t('from_amount')),
                                line('invoice_no', text('invoice_no'), t('from_invoice')),
                                line('tax_rate', rate, values.split ? t('from_split') : t('from_tax')),
                                line('account_no', select(itemOptions(data), row.account_no, function () {
                                    var was = row.account_no;
                                    row.account_no = this.value ? Number(this.value) : null; row.account_by = this.value ? 'manual' : ''; row.account_reason = '';
                                    if (!row.split) { followItem(items, row, was); drawRate(); }
                                }, { 'aria-label': label('account_no') }), t('auto', { text: values.account_reason || t('from_receipt') })),
                                line('content', h('textarea', { rows: 2, 'aria-label': label('content'), value: row.content || '', oninput: function () { row.content = this.value; } }), t('add_purpose')),
                                line('project', text('project'), ''))),
                            h('p', { 'class': 'ep-muted', style: 'margin-top:8px' }, (result.read ? t('yellow_values') : '') + (keptRow ? t('value_kept') : t('value_not_kept'))), error)),
                    // 「やめる」 gives it up. 「あとで入れる」 does not say so: when there are values, it asks
                    h('div', { 'class': 'ep-foot' }, h('span'), keptRow ? button(t('later'), '', d.leave) : button(t('cancel'), '', d.close),
                        !keptRow && button(t('again'), '', function () { URL.revokeObjectURL(url); start(); }),
                        button(t('add_to_lines'), 'ep-blue', addRow)));

                function addRow() {
                    var both = row.split;
                    if (both && splitLack(both)) { error.textContent = splitLack(both); return; }
                    if (!both && noAmount(row.amount)) { error.textContent = t('field.amount') + t('colon') + t('amount_whole'); return; }
                    delete row.split;
                    row.amount = toAmount(row.amount);
                    row.invoice_no = toInvoice(row.invoice_no);
                    URL.revokeObjectURL(url);
                    d.onclose = null;
                    d.close();
                    var otherMonth = row.use_date && row.use_date.slice(0, 7) !== claim.month ? t('other_month', { month: monthName(claim.month) }) : '';
                    message = { text: (keptRow ? t('added_kept') : t('added')) + otherMonth };
                    if (keptRow) {
                        Object.assign(keptRow, row, {
                            id: keptRow.id, key: keptRow.key, receipt: keptRow.receipt, file: null, account: keptRow.account, old_account: keptRow.old_account,
                            evidence: keptRow.evidence, evidenceFile: keptRow.evidenceFile, dropEvidence: keptRow.dropEvidence
                        });
                    } else { rows.push(row); }
                    errors = {};
                    touch();
                    if (both) { split(keptRow || row, both, file, otherMonth); } else { show(); }
                }
            }
        }
    }

    // ---- 月の明細をまとめて編集 ---------------------------------------------------

    function bulkPage(root, data) {
        var check = checks(data);
        // what can be changed here: everything of a line but its files and 入れ方
        var names = {
            use_date: t('field.use_date'), account_no: t('field.item'), project: data.project_label, content: t('field.content'), payee: t('field.payee'),
            amount: t('field.amount'), tax_rate: t('field.tax_rate'), invoice_no: t('field.invoice_no'), no_receipt_reason: t('field.no_receipt_reason'), no_receipt_note: t('field.no_receipt_note')
        };
        // every claim of the month on one table (a person may have any number of them). Each line knows its claim:
        // the lines of the ones applied or approved are only shown. errors: by the id of the line
        var claims, rows, before, chosen, errors, message = null, busy = false;
        var order = { key: 'date', down: false };
        var fill = { key: 'project', value: '' };
        var foot = {};
        take(data.claims);
        show();
        guard(root, function () { return changedRows().length > 0; });

        function take(next) {
            claims = next;
            before = {};
            rows = [];
            claims.forEach(function (claim) {
                claim.rows.forEach(function (row, index) {
                    before[row.id] = row;
                    rows.push(Object.assign({}, row, { claim: claim, index: index }));
                });
            });
            // 日付の古い順 over the whole month
            rows.sort(function (a, b) { return (a.use_date || '9999').localeCompare(b.use_date || '9999') || a.id - b.id; });
            chosen = {};
            errors = {};
        }
        function many() { return claims.length > 1; }
        function shortTitle(claim) { return claim.title.replace(/^\d+年/, ''); }
        function name(row) { return (many() ? shortTitle(row.claim) + ' ' : '') + t('no', { n: row.index + 1 }); }
        function rowsOf(claim) { return rows.filter(function (row) { return row.claim === claim; }).sort(function (a, b) { return a.index - b.index; }); }
        function text(value) { return value === null || value === undefined ? '' : String(value); }
        function changed(row, key) { return text(row[key]) !== text(before[row.id][key]); }
        function changedRows() { return rows.filter(function (row) { return Object.keys(names).some(function (key) { return changed(row, key); }); }); }
        function set(row, key, value) {
            var was = row[key];
            row[key] = value;
            // what the server has said of it is no longer true
            if (errors[row.id]) {
                delete errors[row.id][key];
                if (Object.keys(errors[row.id]).length === 0) { delete errors[row.id]; }
            }
            if (key === 'tax_rate') { row.tax_by = 'hand'; row.tax_note = ''; }
            if (key === 'account_no') {
                // a number chosen by hand is not overwritten later; the one it had keeps where it came from
                var old = before[row.id];
                var back = !changed(row, key);
                row.account_by = back ? old.account_by : (value ? 'manual' : '');
                row.account_reason = back ? old.account_reason : '';
                followItem(check.items, row, was);
                if (back && row.tax_by === 'item') { row.tax_rate = old.tax_rate; row.tax_note = ''; delete row.tax_by; }
            }
        }

        // the control of one kind of value, for a cell and for 「まとめて入れる」
        function control(key, value, onvalue) {
            var attrs = { 'aria-label': names[key] };
            var options = { account_no: itemOptions, tax_rate: taxOptions, no_receipt_reason: reasonOptions }[key];
            if (options) { return select(options(data), value, function () { onvalue(key === 'account_no' ? Number(this.value) || null : this.value); }, attrs); }
            if (key === 'use_date') { return h('input', Object.assign(attrs, { type: 'date', value: value || '', onchange: function () { onvalue(this.value); } })); }
            if (key === 'amount') {
                return h('input', Object.assign(attrs, {
                    type: 'text', inputmode: 'numeric', 'class': 'ep-num', value: yen(value),
                    onchange: function () { var n = amountOf(this.value); this.value = yen(n); onvalue(n); }
                }));
            }
            if (key === 'no_receipt_note') { attrs.placeholder = names[key]; }
            // 経路・内容など may have more than one line
            return h(key === 'content' ? 'textarea' : 'input', Object.assign(attrs, key === 'content' ? { rows: 1 } : { type: 'text' }, {
                value: value || '', onchange: function () { if (key === 'invoice_no') { this.value = toInvoice(this.value); } onvalue(this.value); }
            }));
        }
        function plain(row, key) {
            var value = row[key];
            return key === 'use_date' ? md(value) : key === 'account_no' ? (value ? value + ' ' + (check.items[value] || {}).name : row.old_account) : key === 'amount' ? yen(value) : key === 'tax_rate' ? data.tax[value] : value;
        }

        function line(row) {
            var claim = row.claim, multi = many();
            var receipt = h('td', { 'class': 'ep-center' }), invoice = h('div', { 'class': 'ep-warn' });
            var follow = null;
            var part = function (key) {
                if (!claim.can_edit) { return plain(row, key); }
                var warn = h('div', { 'class': 'ep-warn' });
                var mark = function () {
                    box.classList.toggle('ep-changed', changed(row, key));
                    warn.textContent = ((errors[row.id] || {})[key] || [])[0] || (key === 'amount' && noAmount(row.amount) ? t('amount_whole') : key === 'tax_rate' ? taxNote(row) || check.tax(row) : check.lack(row, key));
                };
                var box = control(key, row[key], function (value) { set(row, key, value); mark(); if (key === 'account_no') { follow(); } notes(); refresh(); });
                if (key === 'tax_rate') { follow = function () { box.value = row.tax_rate; mark(); }; }
                // the button wakes with the first key: whether it is a change is known when the field is left
                box.addEventListener('input', function () { foot.save.disabled = busy; });
                mark();
                return [box, warn, key === 'account_no' && !row.account_no && row.old_account && h('div', { 'class': 'ep-auto' }, t('old_account', { name: row.old_account }))];
            };
            var drawn = null;
            var notes = function () {
                invoice.textContent = check.invoice(row);
                // drawn again only when it changes: the person may be going to it with the keyboard
                var now = [check.noReceipt(row), check.free(row), row.no_receipt_reason, !!row.invoice_no].join();
                if (now === drawn) { return; }
                drawn = now;
                // the files are changed on the screen of one line or 領収書の参照
                draw(receipt, row.receipt ? [h('a', { href: data.base + '/claim/' + claim.id + '/receipts/' + row.id }, '📎 ' + row.receipt.name), evidenceInfo(row)]
                    : !check.noReceipt(row) ? [h('span', { 'class': 'ep-muted' }, check.free(row) && !row.invoice_no ? t('free_short') : t('none')), evidenceInfo(row)]
                        : claim.can_edit ? [h('div', { 'class': 'ep-none' }, reasonText(data, row)), part('no_receipt_reason'), part('no_receipt_note'), row.evidence && evidenceLink(row)] : noReceiptInfo(data, row));
            };
            notes();
            return h('tr', { 'class': errors[row.id] ? 'ep-bad' : claim.can_edit ? '' : 'ep-locked' },
                canEdit() && h('td', { 'class': 'ep-center' }, claim.can_edit && h('input', { type: 'checkbox', 'aria-label': t('pick_line', { line: name(row) }), checked: chosen[row.id], onchange: function () { chosen[row.id] = this.checked; refresh(); } })),
                multi && h('td', {}, h('a', { href: data.base + '/claim/' + claim.id }, shortTitle(claim)), h('div', {}, badge(claim.status))),
                h('td', { 'class': 'ep-center' }, row.index + 1),
                h('td', {}, part('use_date')), h('td', {}, part('account_no')), h('td', {}, part('project')),
                h('td', { 'class': claim.can_edit ? '' : 'ep-text' }, part('content'), claim.can_edit ? h('div', { 'class': 'ep-sub' }, h('span', {}, t('field.payee')), h('div', {}, part('payee'))) : row.payee && h('div', { 'class': 'ep-muted' }, t('field.payee') + t('colon') + row.payee)),
                h('td', { 'class': 'ep-num' }, part('amount')), h('td', {}, part('tax_rate')), h('td', {}, part('invoice_no'), invoice), receipt);
        }

        function canEdit() { return claims.some(function (claim) { return claim.can_edit; }); }
        function chosenRows() { return rows.filter(function (row) { return chosen[row.id]; }); }
        function fillIn() {
            var name = names[fill.key];
            // 領収書が無い理由 and its words only go to the lines that need them
            var targets = chosenRows().filter(function (row) { return fill.key.indexOf('no_receipt_') !== 0 || check.noReceipt(row); });
            if (['use_date', 'account_no', 'amount'].indexOf(fill.key) >= 0 && text(fill.value) === '') {
                message = { text: t('fill_empty', { field: name }), error: true };
            } else if (fill.key === 'amount' && noAmount(fill.value)) {
                message = { text: t('amount_whole'), error: true };
            } else if (targets.length === 0) {
                message = { text: chosenRows().length === 0 ? t('pick_lines') : t('pick_none'), error: true };
            } else {
                targets.forEach(function (row) { set(row, fill.key, fill.value); });
                message = { text: t('filled', { n: targets.length, field: name }) };
            }
            show();
        }

        function openRows() { return rows.filter(function (row) { return row.claim.can_edit; }); }

        // the parts that follow every change, without drawing the table again (the person goes on typing in it)
        function refresh() {
            var n = changedRows().length;
            draw(foot.count, n > 0 ? t('changed', { n: n }) : t('unchanged'));
            foot.undo.disabled = foot.save.disabled = busy || n === 0;
            draw(foot.sum, h('strong', {}, yen(rows.reduce(function (sum, row) { return sum + counted(row); }, 0))));
            if (foot.chosen) {
                draw(foot.chosen, t('picked', { n: chosenRows().length }));
                foot.all.checked = chosenRows().length > 0 && chosenRows().length === openRows().length;
            }
        }

        function show() {
            leave();
            var edit = canEdit(), multi = many();
            foot = {
                count: h('span', { 'class': 'ep-muted', role: 'status', id: 'ep-count' }), sum: h('td', { 'class': 'ep-num' }),
                undo: button(t('undo'), '', function () { take(claims); message = { text: t('undone') }; show(); }),
                save: button(t('save_all'), 'ep-blue', save)
            };
            var heads = [[t('field.use_date'), 132, 'date'], [t('field.item'), 170, 'no'], [data.project_label, 120, 'project'], [t('field.content'), 210, 'content'], [t('field.amount'), 92, 'amount'], [t('field.tax_rate'), 128, 'tax'], [t('field.invoice_no'), 130, 'invoice'], [t('field.receipt'), 140, 'receipt']];
            var head = function (c) { return sortHead(c[0], c[2], order, show, { style: 'width:' + c[1] + 'px' }); };
            if (edit) {
                foot.chosen = h('span');
                foot.all = h('input', { type: 'checkbox', 'aria-label': t('pick_all'), onchange: function () { var on = this.checked; openRows().forEach(function (row) { chosen[row.id] = on; }); show(); } });
            }
            var fillBox = h('span', { 'class': 'ep-fill-value' });
            var drawFill = function () { draw(fillBox, control(fill.key, fill.value, function (value) { fill.value = value; })); fillBox.firstChild.setAttribute('aria-label', t('fill_value')); };
            drawFill();
            draw(root,
                h('div', { 'class': 'ep-head' }, h('h2', {}, t('bulk_title') + t('gap') + (multi ? t('bulk_claims', { month: monthName(data.claim.month), n: claims.length }) : claims[0].title)), !multi && badge(claims[0].status),
                    h('a', { 'class': 'ep-btn', href: data.base + '/claim/' + data.claim.id }, t('bulk_one'))),
                notice(message),
                h('div', { 'class': 'ep-card' },
                    edit && h('p', { 'class': 'ep-muted' }, t('bulk_note') + (multi ? t('bulk_many') : '')),
                    h('div', { 'class': 'ep-scroll' }, labels(h('table', { 'class': 'ep-table ep-lines ep-bulk' },
                        h('thead', {}, h('tr', {}, edit && h('th', { style: 'width:34px', 'data-name': t('pick'), 'data-all': t('pick_all') }, foot.all), multi && head([t('claims'), 104, 'claim']), h('th', { style: 'width:34px' }, 'No'),
                            heads.map(head))),
                        h('tbody', {}, sortedLines(rows, order, check).map(line),
                            h('tr', {}, h('td', { colspan: (edit ? 6 : 5) + (multi ? 1 : 0), 'class': edit ? 'ep-fill' : 'ep-num' }, edit ? [
                                foot.chosen,
                                select(Object.keys(names).map(function (key) { return [key, names[key]]; }), fill.key, function () { fill = { key: this.value, value: '' }; drawFill(); }, { 'aria-label': t('fill_field') }),
                                t('fill_to'), fillBox, button(t('fill_run'), 'ep-small', fillIn)
                            ] : h('strong', {}, t('total'))), foot.sum, h('td', { colspan: 3 }, edit && h('span', { 'class': 'ep-muted' }, t('total')))))))),
                    h('div', { 'class': 'ep-note' }, t('bulk_help'))),
                edit && h('div', { 'class': 'ep-foot', 'data-exment-fab-avoid': '' }, foot.count, foot.undo, foot.save));
            refresh();
            if (busy) { lock(root, true); }
        }

        // one saving for the whole month: every claim with a changed line, all of them or none
        function save() {
            var n = changedRows().length;
            if (n === 0) { refresh(); return; }
            var sent = claims.filter(function (claim) { return changedRows().some(function (row) { return row.claim === claim; }); });
            busy = true;
            message = { text: t('saving') };
            errors = {};
            show();
            api(data, 'POST', '/month', { claims: sent.map(function (claim) { return Object.assign({ id: claim.id }, bodyOf(data, claim, rowsOf(claim))); }) }).then(function (json) {
                take(json.claims);
                var look = check.saved(openRows(), name);
                message = { text: t('saved_lines', { n: n }) + look, warn: !!look };
            }).catch(function (e) {
                var first = null;
                Object.keys(e.fields || {}).forEach(function (field) {
                    var at = field.match(/^claims\.(\d+)\.rows\.(\d+)\.(\w+)$/);
                    if (!at) { return; }
                    var row = rowsOf(sent[at[1]])[at[2]];
                    first = first || row;
                    errors[row.id] = errors[row.id] || {};
                    errors[row.id][at[3]] = e.fields[field];
                });
                message = { old: e.old, error: true, text: t('not_saved') + (first ? name(first) + t('colon') : '') + e.message };
            }).then(function () { busy = false; show(); });
        }
    }

    // ---- 領収書の参照 -----------------------------------------------------------------------

    function receiptsPage(root, data) {
        var claim = data.claim;
        var names = itemNames(data);
        var withFile = function () { return claim.rows.filter(function (row) { return row.receipt; }); };
        var id = withFile().some(function (row) { return row.id === data.detail; }) ? data.detail : (withFile()[0] || {}).id;
        var view = { zoom: 1, turn: 0 };
        var check = checks(data);
        var message = null, typed = false, saving = false;
        guard(root, function () { return typed || saving; });

        function key(e) {
            if (!document.contains(root)) { document.removeEventListener('keydown', key); return; }
            if (/^(INPUT|SELECT|TEXTAREA)$/.test(e.target.tagName) || e.altKey || e.ctrlKey || e.metaKey) { return; }
            if (document.querySelector('.ep-modal')) { return; }
            if (e.key === 'ArrowLeft') { move(-1); }
            if (e.key === 'ArrowRight') { move(1); }
        }
        document.addEventListener('keydown', key);

        function position() { return withFile().map(function (row) { return row.id; }).indexOf(id); }
        function move(step) { var next = withFile()[position() + step]; if (next) { open(next.id); } }
        function open(next) {
            // the answer draws this line: it comes first
            if (saving) { return; }
            if (typed) {
                ask(t('leave_title'), t('leave_line'), t('leave_yes'), function () { typed = false; open(next); });
                return;
            }
            id = next;
            view = { zoom: 1, turn: 0 };
            message = null;
            address(root, data.base + '/claim/' + claim.id + '/receipts/' + id);
            show();
        }

        function show() {
            typed = false;
            var files = withFile();
            var at = position();
            var row = files[at];
            var back = h('a', { 'class': 'ep-btn', href: data.base + '/claim/' + claim.id }, t('to_claim'));
            if (!row) {
                draw(root, h('div', { 'class': 'ep-head' }, h('h2', {}, t('receipts_head', { title: claim.title })), back), h('div', { 'class': 'ep-card' }, t('receipts_none')));
                return;
            }
            var sheet = paper(row.receipt.url, row.receipt.type);
            var place = h('div', { 'class': 'ep-sheet' }, sheet), box = h('div', { 'class': 'ep-paper' }, place);
            // the size it is seen in, so that every part of it can be scrolled to; a PDF is drawn again in that size
            var turn = function () {
                place.style.width = place.style.height = '0';
                var side = view.turn % 180 !== 0, room = [box.clientWidth, box.clientHeight];
                if (side) { room.reverse(); }
                var size = sheet.naturalWidth ? [sheet.naturalWidth, sheet.naturalHeight] : room;
                var scale = Math.min(room[0] / size[0], room[1] / size[1], 1) * view.zoom;
                size = [Math.floor(size[0] * scale), Math.floor(size[1] * scale)];
                sheet.style.width = size[0] + 'px';
                sheet.style.height = size[1] + 'px';
                sheet.style.transform = 'translate(-50%, -50%) rotate(' + view.turn + 'deg)';
                place.style.width = size[side ? 1 : 0] + 'px';
                place.style.height = size[side ? 0 : 1] + 'px';
                box.scrollLeft = (box.scrollWidth - box.clientWidth) / 2;
                box.scrollTop = side ? (box.scrollHeight - box.clientHeight) / 2 : 0;
            };
            sheet.addEventListener('load', turn);
            draw(root,
                h('div', { 'class': 'ep-head' }, h('h2', {}, t('receipt_head', { title: claim.title, n: at + 1, all: files.length, no: claim.rows.indexOf(row) + 1 })),
                    button(t('receipt_prev'), '', function () { move(-1); }, { disabled: at === 0 }),
                    button(t('receipt_next'), 'ep-blue', function () { move(1); }, { disabled: at === files.length - 1 }), back),
                h('div', { 'class': 'ep-viewer' },
                    h('div', { 'class': 'ep-card' }, h('h3', {}, t('field.rows')),
                        claim.rows.map(function (r, index) {
                            return h('button', { type: 'button', 'class': 'ep-item' + (r === row ? ' ep-on' : ''), disabled: !r.receipt, 'aria-current': r === row ? 'true' : null, onclick: function () { open(r.id); } },
                                t('no', { n: index + 1 }) + t('gap') + md(r.use_date), h('br'), r.receipt ? '📎 ' + yen(r.amount) : r.no_receipt ? h('span', { 'class': 'ep-none' }, reasonText(data, r)) : t('none'));
                        }), h('span', { 'class': 'ep-muted' }, t('click_too'))),
                    h('div', { 'class': 'ep-card' }, box),
                    h('div', { 'class': 'ep-card' }, h('h3', {}, t('this_line')), detail(row),
                        h('div', { style: 'margin-top:10px' },
                            button(t('zoom'), 'ep-small', function () { view.zoom = view.zoom >= 3 ? 1 : view.zoom + 0.5; turn(); }, { title: t('zoom_help') }), ' ',
                            button(t('turn'), 'ep-small', function () { view.turn = (view.turn + 90) % 360; turn(); }), ' ',
                            h('a', { 'class': 'ep-btn ep-small', href: row.receipt.url + '?download=1', download: '' }, t('download'))))),
                h('div', { 'class': 'ep-note' }, t('keys_note')));
            turn();
        }

        function detail(row) {
            var edit = claim.can_edit;
            var input = { use_date: row.use_date, account_no: row.account_no, content: row.content, payee: row.payee, amount: row.amount, invoice_no: row.invoice_no, tax_rate: row.tax_rate };
            var label = function (key) { return t('field.' + (key === 'account_no' ? 'item' : key)); };
            var field = function (key, type) { return h('input', { type: type || 'text', 'aria-label': label(key), value: input[key] === null ? '' : input[key], oninput: function () { input[key] = this.value; typed = true; } }); };
            var choice = function (key, options, then) { return select(options, input[key], function () { var was = input[key]; input[key] = this.value; typed = true; then(was); }, { 'aria-label': label(key) }); };
            // what followItem() asks: the rate goes with the item here too
            var rate = null, rateWarn = h('div', { 'class': 'ep-warn' }, claim.status.kind !== 'done' && check.tax(row)), by = { source: row.source };
            var itemChosen = function (was) {
                Object.assign(by, { account_no: input.account_no, tax_rate: input.tax_rate || '' });
                followItem(check.items, by, was);
                input.tax_rate = rate.value = by.tax_rate;
                rateWarn.textContent = taxNote(by) || (by.tax_rate ? '' : check.tax(row));
            };
            var line = function (key, control, text) { return h('tr', {}, h('th', {}, label(key)), h('td', {}, edit ? control() : text)); };
            var saveButton = button(t('save_line'), 'ep-small ep-blue', function () {
                lock(table, true);
                saveButton.disabled = saving = true;
                // what is not an amount goes as it is: the server says so, and nothing is saved
                var amount = toAmount(input.amount);
                var body = Object.assign({ version: claim.version }, input, { amount: amount === null ? half(input.amount).trim() || null : amount, invoice_no: toInvoice(input.invoice_no), item: itemId(data, input.account_no) });
                if (String(body.account_no) !== String(row.account_no)) { body.account_by = 'manual'; body.account_reason = null; }
                api(data, 'POST', '/claim/' + claim.id + '/detail/' + row.id, body).then(function (json) {
                    claim = json.claim;
                    saving = false;
                    var lacks = check.lacks(claim.rows.filter(function (r) { return r.id === row.id; })[0]);
                    message = { text: t('saved') + (lacks.length ? t('before_apply') + t('colon') + lacks.join(t('and')) : ''), error: lacks.length > 0 };
                    show();
                }).catch(function (e) { message = { text: e.message, error: true }; note.className = 'ep-warn'; note.textContent = e.message; lock(table, false); saveButton.disabled = saving = false; });
            });
            var note = h('div', { 'class': message && message.error ? 'ep-warn' : 'ep-muted', role: 'status' }, message && message.text);
            var table = h('table', { 'class': 'ep-table' },
                line('use_date', function () { return field('use_date', 'date'); }, md(row.use_date)),
                line('account_no', function () { return [choice('account_no', itemOptions(data), itemChosen), !row.account_no && row.old_account && h('div', { 'class': 'ep-auto' }, t('old_account', { name: row.old_account }))]; },
                    row.account_no ? itemName(names, row.account_no) : row.old_account),
                line('content', function () { return h('textarea', { rows: 2, 'aria-label': label('content'), value: input.content || '', oninput: function () { input.content = this.value; typed = true; } }); }, row.content),
                line('payee', function () { return field('payee'); }, row.payee),
                line('amount', function () { return field('amount'); }, yen(row.amount)),
                line('invoice_no', function () { return field('invoice_no'); }, row.invoice_no),
                line('tax_rate', function () { return [rate = choice('tax_rate', taxOptions(data), function () { by.tax_by = 'hand'; by.tax_note = ''; rateWarn.textContent = input.tax_rate || none(row.amount) ? '' : t('tax_empty'); }), rateWarn]; }, data.tax[row.tax_rate] || rateWarn));
            return h('div', {}, table,
                h('p', { 'class': 'ep-muted', style: 'margin:8px 0' }, edit ? t('compare') : lockedText(claim)),
                edit && saveButton, note);
        }
        show();
    }

    // -----------------------------------------------------------------------------------------

    window.ExmentExpense = {
        reload: function () {
            // what is not saved is given up here: nothing to ask
            var root = document.getElementById('ep-root');
            if (root) { root.remove(); }
            location.reload();
        },
        // whole: the page was loaded as one, and has not come in the place of another page of Exment (pjax)
        mount: function (root, data, whole) {
            // 「戻る」 shows a page as it was left, with what was in it then: read it again
            if (root.hasAttribute('data-drawn')) { this.reload(); return; }
            // the link of a notification brings the claim by pjax. 「戻る」 would then put the page of before in its place without telling
            // anybody, and what is typed would be gone: a page something is typed in is loaded whole. Under another address, for a browser takes
            // the same one for the page of before, and goes back within it
            var here = new URL(location.href);
            if (!whole && ['edit', 'bulk', 'receipts'].indexOf(root.getAttribute('data-page')) >= 0) {
                here.searchParams.set('whole', '1');
                location.replace(here.href);
                return;
            }
            if (here.searchParams.has('whole')) {
                here.searchParams.delete('whole');
                history.replaceState(null, '', here.href);
            }
            root.setAttribute('data-drawn', '');
            data.screen = newKey();
            root.addEventListener('submit', stay);
            words = data.words || {};
            MAX = data.file_max || MAX;
            ({ index: indexPage, edit: editPage, bulk: bulkPage, receipts: receiptsPage, summary: summaryPage })[root.getAttribute('data-page')](root, data);
        }
    };
})();
