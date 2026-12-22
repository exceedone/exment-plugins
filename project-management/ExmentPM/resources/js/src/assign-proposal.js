    /* ------------------------------------------------ who to ask ------ */
    // While an issue has no assignee, its manager is asked about one person, with the reason:
    // Yes assigns them (an ordinary save, on the server), No brings the next person. Shown only
    // with the feature on (D.proposals), read after the issue is drawn, so opening it is not slower.
    // The server decides who; the script only shows the one answer. Every value goes in as text.
    var AP = {};        // issue id -> the server's answer
    var AP_BUSY = {};   // issue id -> a request on its way
    var AP_ASKED = {};  // issue id -> No pressed, the reasons are shown
    var AP_WAITS = {};  // issue id -> how often it was asked again while the server counts

    function apT(key) { return String(((L && L.strengths) || {})[key] || ''); }
    function apUrl(id) { return D.urls.base + '/issue/' + id + '/proposal'; }
    // Asked for this issue: the feature, a reader who may edit it, nobody assigned, not done.
    function apWanted(i, res) {
        if (!D.proposals || !(D.urls && D.urls.base) || !i || !res || !res.editable) { return false; }
        if ((i.as || []).length) { return false; }
        var st = own(ST, i.st);
        return !(st && st.done);
    }
    // An issue opened afresh is asked about again.
    function apForget(id) {
        delete AP[String(id)];
        delete AP_ASKED[String(id)];
        delete AP_WAITS[String(id)];
    }
    // Still the issue on the screen, still the page.
    function apHere(id) { return alive() && String(currentIssue) === String(id); }
    function apTake(id, j) {
        AP_BUSY[id] = false;
        delete AP_ASKED[id];
        if (!apHere(id)) { return; }
        if (j && j.ok && j.counting) {
            // the first time on a site the server reads the history: a few more questions, not for ever
            AP_WAITS[id] = (AP_WAITS[id] || 0) + 1;
            if (AP_WAITS[id] <= 20) { setTimeout(function () { if (apHere(id)) { apLoad(id); } }, 3000); }
        }
        AP[id] = j || {};
        apDraw(id);
    }
    function apLoad(id) {
        if (AP_BUSY[id]) { return; }
        AP_BUSY[id] = true;
        ppQueue(function () { return $.getJSON(apUrl(id)); }).then(function (j) { apTake(id, j); }, function () {
            // no proposal is no error to the reader: the assignee can be chosen as before
            AP_BUSY[id] = false;
            AP[id] = { off: true };
            if (apHere(id)) { apDraw(id); }
        });
    }
    function apSend(id, body) {
        if (AP_BUSY[id]) { return; }
        AP_BUSY[id] = true;
        document.querySelectorAll('#pp-d-ap button').forEach(function (b) { b.disabled = true; });
        $.ajax({
            url: apUrl(id), type: 'POST', contentType: 'application/json', dataType: 'json',
            data: JSON.stringify(body), headers: { 'X-CSRF-TOKEN': CSRF }
        }).done(function (j) {
            if (j && j.ok && j.assigned) {
                AP_BUSY[id] = false;
                AP[id] = { off: true };
                if (!alive()) { return; }
                toast(apT('assigned').replace(':name', String(j.assigned.n || '')));
                if (apHere(id)) { apDraw(id); reloadIssue(id, undefined, false); }
                refreshData(true);
                return;
            }
            apTake(id, j);
        }).fail(function (xhr) {
            AP_BUSY[id] = false;
            if (!alive()) { return; }
            toast(xhrErr(xhr, ''), true);
            // somebody changed the issue in between: what it is now, and a new question
            if (apHere(id)) { apForget(id); reloadIssue(id, undefined, false); apLoad(id); }
        });
    }
    function apButton(text, cls, run) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = cls;
        b.textContent = text;
        b.addEventListener('click', run);
        return b;
    }
    function apLine(cls, text) {
        var p = document.createElement('p');
        p.className = cls;
        p.textContent = text;
        return p;
    }
    function apDraw(id) {
        var box = document.getElementById('pp-d-ap');
        if (!box) { return; }
        var had = box.contains(document.activeElement);
        var a = AP[id];
        box.textContent = '';
        box.hidden = !a || !!a.off;
        if (box.hidden) { return; }
        if (a.counting) { box.appendChild(apLine('w', apT('counting'))); return; }
        var p = a.proposal;
        if (!p) { box.appendChild(apLine('w', apT('nobody'))); return; }
        box.appendChild(apLine('q', apT('ask').replace(':name', String(p.name || ''))));
        box.appendChild(apLine('w', (p.why || []).join(' / ')));
        var row = document.createElement('div');
        row.className = 'b';
        var no = function (reason) { apSend(id, { answer: 'no', user: p.user, reason: reason }); };
        if (AP_ASKED[id]) {
            row.appendChild(document.createTextNode(apT('why_no')));
            ['busy', 'other_person', 'training', 'other'].forEach(function (r) {
                row.appendChild(apButton(apT('reason_' + r), 'bl-btn-sub', function () { no(r); }));
            });
            row.appendChild(apButton(apT('no_reason'), 'bl-btn-sub', function () { no(null); }));
        } else {
            row.appendChild(apButton(apT('yes'), 'bl-btn-main', function () { apSend(id, { answer: 'yes', user: p.user, updated_at: p.updated_at }); }));
            row.appendChild(apButton(apT('no'), 'bl-btn-sub', function () { AP_ASKED[id] = true; apDraw(id); }));
        }
        box.appendChild(row);
        // the buttons were drawn again under the reader's hand: the keyboard stays there
        if (had) { row.querySelector('button').focus(); }
    }
    function apRender(i, res) {
        var box = document.getElementById('pp-d-ap');
        if (!box) { return; }
        if (!apWanted(i, res)) {
            if (i) { apForget(i.id); }
            box.hidden = true;
            box.textContent = '';
            return;
        }
        var id = String(i.id);
        apDraw(id);
        if (AP[id] === undefined) { apLoad(id); }
    }
