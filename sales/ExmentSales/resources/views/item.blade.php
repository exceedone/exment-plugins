{{-- The item of a line: one box for every line, opened in the line whose button is pressed. So a document of many lines opens as fast as one of a few. --}}
<style>
#sales-item-picker{min-width:240px;padding:6px;border:1px solid #ccc;border-radius:3px;background:inherit;text-align:left}
#sales-item-picker .sales-item-list{max-height:220px;overflow-y:auto;margin-top:4px}
#sales-item-picker .sales-item-list button{display:block;width:100%;text-align:left;white-space:normal;border:0;background:none;color:inherit;padding:5px 6px}
#sales-item-picker .sales-item-list button:hover,#sales-item-picker .sales-item-list button:focus{background:rgba(60,141,188,.18);outline:1px solid #3c8dbc}
#sales-editor .sales-item-open{width:100%;max-width:240px;text-align:left;white-space:normal}
</style>
<script>
/**
 * @param {Object} items {rows: Object[], search: boolean}: all the items, or with many the newest ones and a search
 * @param {string} url the search (JSON)
 * @param {Object} words
 * @returns {function(HTMLElement, function(Object|null))} opens the box after a button; what was chosen (null: no item)
 */
window.exmentSalesItemPicker = function (items, url, words) {
    'use strict';
    var panel = document.createElement('div'), box = document.createElement('input'), list = document.createElement('div'), state = document.createElement('small');
    var opener = null, chosen = null, timer = null, asked = 0, last = '';
    panel.id = 'sales-item-picker';
    box.type = 'search'; box.maxLength = 100; box.autocomplete = 'off'; box.className = 'form-control input-sm form-control-sm'; box.placeholder = words.search; box.setAttribute('aria-label', words.search);
    list.className = 'sales-item-list';
    state.className = 'text-muted'; state.setAttribute('role', 'status');
    panel.appendChild(box); panel.appendChild(list); panel.appendChild(state);

    function close(focus) {
        clearTimeout(timer); asked++;
        if (panel.parentNode) { panel.parentNode.removeChild(panel); }
        if (opener) { opener.setAttribute('aria-expanded', 'false'); if (focus) { opener.focus(); } }
        opener = null;
    }
    function row(item) {
        var b = document.createElement('button'); b.type = 'button';
        b.textContent = item === null ? words.none_chosen : item.label;
        b.addEventListener('click', function () { var done = chosen; close(true); done(item); });
        list.appendChild(b);
    }
    function show(rows, text) { list.textContent = ''; row(null); rows.forEach(row); list.scrollTop = 0; state.textContent = text; }
    function told(count, more) { return (more ? words.many : (count === 0 ? words.none : words.found)).replace('__COUNT__', String(count)); }
    function search() {
        clearTimeout(timer);
        var q = box.value.trim();
        if (q === last) { return; }
        last = q;
        var mine = ++asked;
        if (q === '') { show(items.rows, items.search ? words.recent : ''); return; }
        if (!items.search) {
            var part = q.toLowerCase(), found = items.rows.filter(function (i) { return i.label.toLowerCase().indexOf(part) >= 0; });
            show(found, told(found.length, false)); return;
        }
        fetch(url + '?q=' + encodeURIComponent(q), { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { if (!r.ok) { throw new Error(String(r.status)); } return r.json(); })
            .then(function (found) { if (mine === asked) { show(found.rows, told(found.rows.length, found.more)); } })
            .catch(function () { if (mine === asked) { last = null; state.textContent = words.error; } });
    }
    // (the form does not hear the box: nothing of the document changed)
    box.addEventListener('input', function (e) { e.stopPropagation(); clearTimeout(timer); timer = setTimeout(search, 300); });
    box.addEventListener('change', function (e) { e.stopPropagation(); });
    panel.addEventListener('keydown', function (e) {
        if (e.isComposing) { return; }
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(true); return; }
        if (e.key === 'Enter' && e.target === box) { e.preventDefault(); search(); return; }
        if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') { return; }
        e.preventDefault();
        var to = e.target === box ? (e.key === 'ArrowDown' ? list.firstChild : null) : (e.key === 'ArrowDown' ? e.target.nextSibling : e.target.previousSibling || box);
        if (to) { to.focus(); }
    });

    return function (button, done) {
        var same = opener === button;
        close(false);
        if (same) { return; }
        opener = button; chosen = done; last = ''; box.value = '';
        button.setAttribute('aria-expanded', 'true');
        show(items.rows, items.search ? words.recent : '');
        button.parentNode.appendChild(panel);
        box.focus();
    };
};
</script>
