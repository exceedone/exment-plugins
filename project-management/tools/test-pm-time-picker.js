#!/usr/bin/env node
// ExmentPM: an empty time field (the start time and the due time, and any time column of the
// form) stays empty until a time is picked. Opening its picker - or only clicking into the
// field - and closing it again writes nothing and is no change on the screen.
// Escape with a picker open closes the picker only, not the screen it was opened from.
// After it the focus is back in the field (7.2). The Escape that cancels a Japanese (IME)
// conversion closes nothing, in the picker or in any box of ExmentPM.
//
//   node project-management/tools/test-pm-time-picker.js
//
// The script of _datepicker.blade.php is run with small stand-ins for the DOM and for the two
// pickers it drives (eonasdan's bootstrap-datetimepicker on Exment 7.2, flatpickr on 7.3). The
// stand-ins copy what the libraries do with an empty time field: the old picker shows the time
// it holds even when it is cleared; flatpickr writes its default time when its spinner loses
// the focus, even after only being focused, and sends change only when the field's text moved.
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

const PM = path.join(__dirname, '..', 'ExmentPM');
const VIEW = fs.readFileSync(path.join(PM, 'resources', 'views', '_datepicker.blade.php'), 'utf8');
const FORM = fs.readFileSync(path.join(PM, 'resources', 'js', 'src', 'form-fields.js'), 'utf8');

let failed = 0;
function test(name, fn) {
    try {
        fn();
        console.log('ok   ' + name);
    } catch (e) {
        failed++;
        console.log('FAIL ' + name + '\n     ' + String(e && e.stack || e).split('\n').slice(0, 4).join('\n     '));
    }
}

const SCRIPT = (() => {
    const m = /<script>([\s\S]*?)<\/script>/.exec(VIEW);
    assert.ok(m, 'the script of _datepicker.blade.php');
    return m[1];
})();

// --- the DOM -------------------------------------------------------------------------------

class El {
    constructor(tag, cls) {
        this.tagName = String(tag || 'div').toUpperCase();
        this.value = '';
        this.type = 'text';
        this.placeholder = '';
        this.readOnly = false;
        this.disabled = false;
        this.className = cls || '';
        this.attrs = {};
        this.listeners = [];
        this.children = [];
        this.parentNode = null;
        this.style = {};
        this.isConnected = true;
        const self = this;
        this.classList = {
            add(c) { if (!self.has(c)) { self.className = (self.className + ' ' + c).trim(); } },
            remove(c) { self.className = self.className.split(' ').filter((x) => x !== c).join(' '); },
            toggle(c, on) { if (on) { this.add(c); } else { this.remove(c); } },
            contains(c) { return self.has(c); },
        };
    }
    has(c) { return this.className.split(' ').indexOf(c) >= 0; }
    setAttribute(k, v) { this.attrs[k] = String(v); }
    getAttribute(k) { return this.attrs[k]; }
    appendChild(c) { c.parentNode = this; this.children.push(c); return c; }
    addEventListener(type, fn, capture) { this.listeners.push({ type, fn, capture: !!capture }); }
    removeEventListener(type, fn) { this.listeners = this.listeners.filter((l) => !(l.type === type && l.fn === fn)); }
    // Capture listeners first, then the others, as on an ancestor of the target.
    dispatchEvent(ev) {
        if (!ev.target) { ev.target = this; }
        this.listeners.filter((l) => l.type === ev.type && l.capture).forEach((l) => l.fn.call(this, ev));
        this.listeners.filter((l) => l.type === ev.type && !l.capture).forEach((l) => l.fn.call(this, ev));
        return true;
    }
    closest(sel) {
        const classes = sel.split(',').map((s) => s.trim().replace(/^\./, ''));
        for (let n = this; n; n = n.parentNode) {
            if (n.className && classes.some((c) => n.has && n.has(c))) { return n; }
        }
        return null;
    }
    matches() { return false; }
    querySelector() { return null; }
    querySelectorAll() { return []; }
    getBoundingClientRect() { return { top: 0, bottom: 20, left: 0, right: 100, width: 100, height: 20 }; }
    getClientRects() { return [1]; }
    focus() {
        if (this.ownerDocument) { this.ownerDocument.activeElement = this; }
        this.dispatchEvent({ type: 'focus', target: this });
    }
    get offsetHeight() { return 0; }
}

function makeWindow() {
    const doc = new El('#document');
    doc.body = new El('body');
    doc.documentElement = { clientWidth: 1200, clientHeight: 800 };
    doc.createElement = (tag) => new El(tag);
    const win = {
        document: doc,
        console: { warn() {} },
        listeners: [],
        addEventListener() {},
        removeEventListener() {},
        Event: function (type, init) { this.type = type; this.bubbles = !!(init && init.bubbles); },
        // setTimeout: kept until the test runs them (runTimers)
        timers: [],
        setTimeout(fn) { win.timers.push(fn); return win.timers.length; },
    };
    win.window = win;
    return win;
}

// Every change event the screen hears from a field.
function changesOf(input) {
    const seen = [];
    input.addEventListener('change', () => { seen.push(input.value); });
    return seen;
}

// --- eonasdan's picker -----------------------------------------------------------------------

function pad(n) { return ('0' + n).slice(-2); }
function mom(h, m) {
    return {
        h, m,
        clone() { return mom(this.h, this.m); },
        hours(x) { this.h = x; return this; },
        add(n, unit) {
            const t = (this.h * 60 + this.m + (unit === 'h' ? n * 60 : n) + 1440) % 1440;
            this.h = Math.floor(t / 60); this.m = t % 60;
            return this;
        },
        format() { return pad(this.h) + ':' + pad(this.m); },
    };
}

function withOldPicker() {
    const win = makeWindow();
    const NOW = mom(8, 17);
    function jq(el) {
        el.__data = el.__data || {};
        el.__on = el.__on || {};
        const w = {
            data(k) { return el.__data[k]; },
            on(type, fn) { (el.__on[type] = el.__on[type] || []).push(fn); return w; },
            datetimepicker(opts) {
                const fire = (type) => (el.__on[type] || []).forEach((fn) => fn({ type }));
                // what the library holds: a date, and whether it is unset
                let date = NOW.clone();
                let unset = true;
                const setValue = (t) => {
                    if (!t) { unset = true; el.value = ''; fire('dp.change'); return; }
                    date = t; unset = false; el.value = date.format(); fire('dp.change');
                };
                const parse = (s) => { const m = /^(\d{1,2}):(\d{2})/.exec(s); return m ? mom(+m[1], +m[2]) : null; };
                let shown = false;
                const picker = {
                    opts,
                    date(v) {
                        if (arguments.length === 0) { return unset ? null : date.clone(); }
                        setValue(v ? mom(v.h, v.m) : null);
                        return picker;
                    },
                    clear() { setValue(null); return picker; },
                    // the library opens nothing on a disabled or read-only field
                    show() {
                        if (shown || el.readOnly || el.disabled) { return picker; }
                        shown = true;
                        if (String(el.value || '').trim()) { setValue(parse(el.value.trim())); }
                        else if (unset && opts.useCurrent) { setValue(NOW.clone()); }
                        fire('dp.show');
                        return picker;
                    },
                    // hide() ends with input.blur(), after dp.hide
                    hide() {
                        if (!shown) { return picker; }
                        shown = false;
                        fire('dp.hide');
                        const doc = el.ownerDocument;
                        if (doc && doc.activeElement === el) { doc.activeElement = doc.body; }
                        return picker;
                    },
                    isShown() { return shown; },
                    // a day of the calendar: picked, and the picker closes
                    pickDay() { setValue(mom(0, 0)); picker.hide(); },
                    // the field losing the focus to something else (a click or Tab elsewhere)
                    blurTo(other) {
                        const doc = el.ownerDocument;
                        doc.activeElement = other;
                        picker.hide();
                        doc.activeElement = other;
                    },
                    // the widget's own actions
                    incrementHours() { setValue(date.clone().add(1, 'h')); },
                    selectHour(h) { setValue(date.clone().hours(h)); },
                    shownTime() { return date.format(); },
                };
                el.__data.DateTimePicker = picker;
                // its key bindings, on the field: a binding that is a function runs and stops
                // the key, whether the picker is open or not (escape: hide)
                const binds = Object.assign({ escape() { this.hide(); }, enter() { this.hide(); } }, opts.keyBinds || {});
                el.addEventListener('keydown', (ev) => {
                    const h = binds[String(ev.key || '').toLowerCase().replace(/^esc$/, 'escape')];
                    if (typeof h === 'function') { h.call(picker); ev.stopPropagation(); ev.preventDefault(); }
                });
                // allowInputToggle: focusing the field opens the picker
                if (opts.allowInputToggle) { el.addEventListener('focus', () => picker.show()); }
                return w;
            },
        };
        return w;
    }
    jq.fn = { datetimepicker: true };
    win.jQuery = jq;
    win.moment = (o) => mom(o.hour, o.minute);
    vm.runInNewContext(SCRIPT, win);
    return win;
}

function oldField(win, value) {
    const input = new El('input');
    input.ownerDocument = win.document;
    input.value = value || '';
    win.ppDateField(input, 'time');
    return { input, picker: input.__data.DateTimePicker, changes: changesOf(input) };
}

// --- flatpickr ----------------------------------------------------------------------------

function withFlatpickr() {
    const win = makeWindow();
    win.flatpickr = function (input, config) {
        const cal = new El('div', 'flatpickr-calendar');
        const time = cal.appendChild(new El('div', 'flatpickr-time'));
        const hour = time.appendChild(new El('input', 'flatpickr-hour'));
        const up = time.appendChild(new El('span', 'arrowUp'));
        const parse = (s) => { const m = /^(\d{1,2}):(\d{2})/.exec(s); return m ? { h: +m[1], m: +m[2] } : null; };
        const fmt = (d) => pad(d.h) + ':' + pad(d.m);
        const fp = {
            config, calendarContainer: cal, isOpen: false, selectedDates: [], latestSelectedDateObj: undefined,
            hourElement: hour, arrowUp: up,
            open() {
                if (fp.isOpen) { return; }
                fp.isOpen = true;
                config.onOpen(fp.selectedDates, input.value, fp);
            },
            close() {
                if (!fp.isOpen) { return; }
                fp.isOpen = false;
                config.onClose(fp.selectedDates, input.value, fp);
            },
            updateValue() {
                input.value = fp.selectedDates.length ? fmt(fp.selectedDates[0]) : '';
                if (config.onValueUpdate) { config.onValueUpdate(fp.selectedDates, input.value, fp); }
            },
            // flatpickr's updateTime(): an empty picker takes the default time first
            updateTime(hourTyped) {
                if (!fp.selectedDates.length) {
                    fp.selectedDates = [{ h: config.defaultHour, m: config.defaultMinute }];
                    fp.latestSelectedDateObj = fp.selectedDates[0];
                }
                if (hourTyped !== undefined) { fp.selectedDates[0].h = hourTyped; }
                const prev = input.value;
                fp.updateValue();
                if (input.value !== prev) { input.dispatchEvent(new win.Event('change', { bubbles: true })); }
            },
            setDate(s) {
                const d = parse(String(s || ''));
                fp.selectedDates = d ? [d] : [];
                fp.updateValue();
            },
            // a mousedown outside: documentClick()
            clickOutside() {
                if (config.allowInput) { fp.setDate(input.value); }
                if (input.value !== '') { fp.updateTime(); }
                fp.close();
            },
            // the spinner losing the focus (bound with capture on the time box)
            blurSpinner() { fp.updateTime(); },
            clickArrowUp() {
                cal.dispatchEvent({ type: 'click', target: up });
                if (!fp.selectedDates.length) { fp.updateTime(); }
                fp.selectedDates[0].h = (fp.selectedDates[0].h + 1) % 24;
                fp.updateTime();
            },
            typeHour(n) {
                cal.dispatchEvent({ type: 'keydown', key: String(n).slice(-1), target: hour });
                cal.dispatchEvent({ type: 'input', target: hour });
            },
            focusHour() {
                cal.dispatchEvent({ type: 'focus', target: hour });
                cal.dispatchEvent({ type: 'click', target: hour });
            },
            pressTab() { cal.dispatchEvent({ type: 'keydown', key: 'Tab', target: hour }); },
        };
        const d0 = parse(input.value);
        if (d0) { fp.selectedDates = [d0]; }
        input._flatpickr = fp;
        return fp;
    };
    vm.runInNewContext(SCRIPT, win);
    return win;
}

function fpField(win, value) {
    const input = new El('input');
    input.value = value || '';
    win.ppDateField(input, 'time');
    return { input, fp: input._flatpickr, changes: changesOf(input) };
}

// --- Exment 7.2: bootstrap-datetimepicker ---------------------------------------------------

test('7.2: opening an empty time field leaves it empty, the spinner at noon, no change', () => {
    const win = withOldPicker();
    const f = oldField(win);
    f.picker.show();
    assert.strictEqual(f.input.value, '');
    assert.strictEqual(f.picker.date(), null, 'the picker holds no time');
    assert.strictEqual(f.picker.shownTime(), '12:00', 'the spinner starts from noon');
    f.picker.hide();
    assert.strictEqual(f.input.value, '');
    assert.deepStrictEqual(f.changes, [], 'no change event');
});

test('7.2: closing and opening again is still nothing', () => {
    const win = withOldPicker();
    const f = oldField(win);
    f.picker.show(); f.picker.hide();
    f.picker.show(); f.picker.hide();
    assert.strictEqual(f.input.value, '');
    assert.deepStrictEqual(f.changes, []);
});

test('7.2: an arrow of the spinner picks, from noon', () => {
    const win = withOldPicker();
    const f = oldField(win);
    f.picker.show();
    f.picker.incrementHours();
    assert.strictEqual(f.input.value, '13:00');
    assert.deepStrictEqual(f.changes, ['13:00'], 'one change, with the picked time');
});

test('7.2: an hour from the list picks - noon too', () => {
    const win = withOldPicker();
    const f = oldField(win);
    f.picker.show();
    f.picker.selectHour(12);
    assert.strictEqual(f.input.value, '12:00');
    assert.deepStrictEqual(f.changes, ['12:00']);
});

test('7.2: a field with a time keeps it when opened; the clear button empties it', () => {
    const win = withOldPicker();
    const f = oldField(win, '09:30');
    f.picker.show();
    assert.strictEqual(f.input.value, '09:30');
    assert.deepStrictEqual(f.changes, []);
    f.picker.clear();
    assert.strictEqual(f.input.value, '');
    assert.deepStrictEqual(f.changes, ['']);
});

// --- Exment 7.3: flatpickr ----------------------------------------------------------------

test('7.3: clicking into an empty time field and out again writes nothing', () => {
    const win = withFlatpickr();
    const f = fpField(win);
    f.fp.open();
    f.fp.clickOutside();
    assert.strictEqual(f.input.value, '');
    assert.deepStrictEqual(f.changes, []);
    assert.strictEqual(f.fp.config.defaultHour, 12, 'the spinner still starts from noon');
});

test('7.3: focusing the spinner without picking, then leaving it, writes nothing', () => {
    const win = withFlatpickr();
    const f = fpField(win);
    f.fp.open();
    f.fp.focusHour();
    f.fp.pressTab();
    f.fp.clickOutside();
    // flatpickr's blur on the time box comes after the close
    f.fp.blurSpinner();
    assert.strictEqual(f.input.value, '');
    assert.strictEqual(f.fp.selectedDates.length, 0, 'the picker holds no time either');
    assert.deepStrictEqual(f.changes, []);
});

test('7.3: an arrow picks, from noon', () => {
    const win = withFlatpickr();
    const f = fpField(win);
    f.fp.open();
    f.fp.clickArrowUp();
    assert.strictEqual(f.input.value, '13:00');
    assert.ok(f.changes.length >= 1 && f.changes[f.changes.length - 1] === '13:00', 'a change with the picked time');
});

test('7.3: a typed hour picks', () => {
    const win = withFlatpickr();
    const f = fpField(win);
    f.fp.open();
    f.fp.typeHour(9);
    f.fp.updateTime(9);
    assert.strictEqual(f.input.value, '09:00');
    assert.deepStrictEqual(f.changes, ['09:00']);
});

test('7.3: typing the time into the field itself is kept', () => {
    const win = withFlatpickr();
    const f = fpField(win);
    f.fp.open();
    f.input.value = '10:15';
    f.input.dispatchEvent({ type: 'input' });
    f.fp.clickOutside();
    assert.strictEqual(f.input.value, '10:15');
});

test('7.3: a field with a time keeps it when opened and closed', () => {
    const win = withFlatpickr();
    const f = fpField(win, '09:30');
    f.fp.open();
    f.fp.focusHour();
    f.fp.clickOutside();
    f.fp.blurSpinner();
    assert.strictEqual(f.input.value, '09:30');
    assert.deepStrictEqual(f.changes, []);
});

test('7.3: a second open of a field left empty is guarded again', () => {
    const win = withFlatpickr();
    const f = fpField(win);
    f.fp.open(); f.fp.clickArrowUp(); f.fp.clickOutside();
    assert.strictEqual(f.input.value, '13:00');
    // emptied by hand, then opened and closed without a pick
    f.fp.setDate('');
    f.fp.open(); f.fp.focusHour(); f.fp.clickOutside(); f.fp.blurSpinner();
    assert.strictEqual(f.input.value, '');
});

// --- Escape: closes the picker, not the screen it was opened from --------------------------

// A key pressed in `target`, the way the browser sends it: the document's capture listeners,
// then the target's, then the document's others - unless one of them stops it.
function press(win, target, key, extra) {
    const ev = Object.assign({
        type: 'keydown', key, target, defaultPrevented: false, stopped: false, immediate: false,
        preventDefault() { this.defaultPrevented = true; },
        stopPropagation() { this.stopped = true; },
        stopImmediatePropagation() { this.stopped = true; this.immediate = true; },
    }, extra || {});
    const run = (node, which) => {
        for (const l of node.listeners.slice()) {
            if (ev.immediate) { return; }
            if (l.type === 'keydown' && which(l)) { l.fn.call(node, ev); }
        }
    };
    const doc = win.document;
    run(doc, (l) => l.capture);
    if (ev.stopped) { return ev; }
    run(target, () => true);
    if (ev.stopped) { return ev; }
    run(doc, (l) => !l.capture);
    return ev;
}

// The screen around the field: the editor, the quick edit and the comment dock all close on
// any Escape that reaches the document (they do not look at defaultPrevented).
function screenOf(win) {
    const screen = { closed: 0 };
    win.document.addEventListener('keydown', (ev) => { if (ev.key === 'Escape') { screen.closed++; } });
    return screen;
}

test('7.3: Escape with the time picker open closes the picker only', () => {
    const win = withFlatpickr();
    const f = fpField(win);
    const screen = screenOf(win);
    f.fp.open();
    const ev = press(win, f.fp.hourElement, 'Escape');
    assert.strictEqual(f.fp.isOpen, false, 'the picker is closed');
    assert.strictEqual(screen.closed, 0, 'the screen did not hear it');
    assert.ok(ev.defaultPrevented, 'the key is used');
    assert.strictEqual(f.input.value, '', 'and nothing was written');
});

test('7.3: Escape pressed in the field itself, with the picker open, closes the picker only', () => {
    const win = withFlatpickr();
    const f = fpField(win, '09:30');
    const screen = screenOf(win);
    f.fp.open();
    press(win, f.input, 'Escape');
    assert.strictEqual(f.fp.isOpen, false);
    assert.strictEqual(screen.closed, 0);
    assert.strictEqual(f.input.value, '09:30');
});

test('7.3: Escape with the picker closed is the screen\'s, as before', () => {
    const win = withFlatpickr();
    const f = fpField(win);
    const screen = screenOf(win);
    press(win, f.input, 'Escape');
    assert.strictEqual(screen.closed, 1, 'never opened');
    f.fp.open();
    press(win, f.input, 'Escape');
    assert.strictEqual(screen.closed, 1, 'the first Escape closes the picker');
    press(win, f.input, 'Escape');
    assert.strictEqual(screen.closed, 2, 'the second one closes the screen');
    assert.strictEqual(win.document.listeners.filter((l) => l.type === 'keydown' && l.capture).length, 0,
        'no listener is left behind');
});

test('7.3: Escape that ends an IME composition is not the picker\'s', () => {
    const win = withFlatpickr();
    const f = fpField(win);
    f.fp.open();
    const ev = press(win, f.input, 'Escape', { isComposing: true });
    assert.strictEqual(f.fp.isOpen, true);
    assert.strictEqual(ev.defaultPrevented, false);
});

test('7.3: other keys still reach the screen while the picker is open', () => {
    const win = withFlatpickr();
    const f = fpField(win);
    let heard = 0;
    win.document.addEventListener('keydown', () => { heard++; });
    f.fp.open();
    press(win, f.fp.hourElement, 'Tab');
    assert.strictEqual(heard, 1);
    assert.strictEqual(f.fp.isOpen, true);
});

test('7.2: Escape with the picker open closes the picker only', () => {
    const win = withOldPicker();
    const f = oldField(win);
    const screen = screenOf(win);
    let hidden = 0;
    f.input.__on['dp.hide'].push(() => { hidden++; });
    f.picker.show();
    const ev = press(win, f.input, 'Escape');
    assert.strictEqual(hidden, 1, 'the picker is closed');
    assert.strictEqual(screen.closed, 0, 'the screen did not hear it');
    assert.ok(ev.defaultPrevented);
    assert.strictEqual(f.input.value, '');
});

test('7.2: Escape with the picker closed is the screen\'s, as before', () => {
    const win = withOldPicker();
    const f = oldField(win);
    const screen = screenOf(win);
    press(win, f.input, 'Escape');
    assert.strictEqual(screen.closed, 1);
    f.picker.show();
    press(win, f.input, 'Escape');
    press(win, f.input, 'Escape');
    assert.strictEqual(screen.closed, 2, 'the first closes the picker, the second the screen');
    assert.strictEqual(win.document.listeners.filter((l) => l.type === 'keydown' && l.capture).length, 0);
});

test('the issue panel\'s frame leaves Escape to an open date or time picker', () => {
    const panel = fs.readFileSync(path.join(PM, 'resources', 'js', 'src', 'panel.js'), 'utf8');
    const busy = functionSource(panel, 'ppPanelFrameBusy');
    assert.ok(busy.includes('.flatpickr-calendar.open'), 'flatpickr (7.3 and later)');
    assert.ok(busy.includes('.bootstrap-datetimepicker-widget'), 'bootstrap-datetimepicker (7.2)');
});

test('7.2: after Escape the focus is back in the field, and the picker stays closed', () => {
    const win = withOldPicker();
    const f = oldField(win);
    const screen = screenOf(win);
    f.picker.show();
    // a click in the calendar: the focus is on nothing
    win.document.activeElement = win.document.body;
    press(win, f.input, 'Escape');
    assert.strictEqual(win.document.activeElement, f.input, 'the field has the focus');
    assert.strictEqual(win.document.listeners.filter((l) => l.type === 'keydown' && l.capture).length, 0,
        'the picker did not open again');
    assert.strictEqual(f.input.readOnly, false, 'the field is writable again');
    assert.strictEqual(screen.closed, 0);
    // the second Escape is the screen's (pressed in the field, inside the quick edit)
    press(win, win.document.activeElement, 'Escape');
    assert.strictEqual(screen.closed, 1);
});

test('7.2: the focus left elsewhere by the user is not taken', () => {
    const win = withOldPicker();
    const f = oldField(win);
    const other = new El('input');
    f.picker.show();
    win.document.activeElement = other;
    press(win, other, 'Escape');
    assert.strictEqual(win.document.activeElement, other);
});

test('7.2 / 7.3: Escape that cancels an IME conversion (keyCode 229) is not the picker\'s', () => {
    for (const make of [withOldPicker, withFlatpickr]) {
        const win = make();
        const f = make === withOldPicker ? oldField(win) : fpField(win);
        if (f.picker) { f.picker.show(); } else { f.fp.open(); }
        const ev = press(win, f.input, 'Escape', { keyCode: 229 });
        assert.strictEqual(ev.defaultPrevented, false, make.name);
        assert.strictEqual(win.document.listeners.filter((l) => l.type === 'keydown' && l.capture).length, 1,
            make.name + ': the picker is still open');
    }
});

function runTimers(win) {
    while (win.timers.length) { win.timers.shift()(); }
}

// The field has the focus, inside the quick edit (the screen).
function focusedOld(win, value) {
    const f = oldField(win, value);
    f.screen = screenOf(win);
    win.document.activeElement = win.document.body;
    f.input.focus();
    assert.ok(f.picker.isShown(), 'focusing the field opens the picker');
    return f;
}

test('7.2: the library\'s own Escape binding is taken out (it stops the key even when closed)', () => {
    const win = withOldPicker();
    const f = oldField(win);
    assert.ok(f.picker.opts.keyBinds && f.picker.opts.keyBinds.escape === null, 'keyBinds.escape is null');
});

test('7.2: arrow, Escape, Escape - the picker closes, then the quick edit', () => {
    const win = withOldPicker();
    const f = focusedOld(win);
    f.picker.incrementHours();
    press(win, f.input, 'Escape');
    runTimers(win);
    assert.strictEqual(f.picker.isShown(), false, 'the picker is closed');
    assert.strictEqual(win.document.activeElement, f.input, 'the focus is in the field');
    assert.strictEqual(f.screen.closed, 0);
    press(win, win.document.activeElement, 'Escape');
    assert.strictEqual(f.screen.closed, 1, 'the second Escape closes the quick edit');
    assert.strictEqual(f.input.value, '13:00', 'the picked time is kept');
});

test('7.2: a day picked closes the picker; the focus is back in the field, the picker stays closed', () => {
    const win = withOldPicker();
    const f = focusedOld(win);
    f.picker.pickDay();
    assert.strictEqual(win.document.activeElement, win.document.body, 'the library blurred the field');
    runTimers(win);
    assert.strictEqual(win.document.activeElement, f.input, 'the focus is back in the field');
    assert.strictEqual(f.picker.isShown(), false, 'and the picker did not open again');
    assert.strictEqual(f.input.readOnly, false);
    press(win, f.input, 'Escape');
    assert.strictEqual(f.screen.closed, 1, 'Escape closes the quick edit');
});

test('7.2: the picker closed by a click or Tab elsewhere leaves the focus there', () => {
    const win = withOldPicker();
    const f = focusedOld(win);
    const other = new El('input');
    f.picker.blurTo(other);
    runTimers(win);
    assert.strictEqual(win.document.activeElement, other);
    // a click on nothing (the page around): the focus is on <body>, and stays there
    const g = focusedOld(win);
    g.picker.blurTo(win.document.body);
    runTimers(win);
    assert.strictEqual(win.document.activeElement, win.document.body);
});

test('7.2: a field gone (its quick edit closed) is not focused', () => {
    const win = withOldPicker();
    const f = focusedOld(win);
    f.picker.pickDay();
    f.input.isConnected = false;
    runTimers(win);
    assert.strictEqual(win.document.activeElement, win.document.body);
});

// --- Escape that cancels a Japanese (IME) conversion closes nothing -------------------------

test('ppEscKey: Escape, but not the one of an IME conversion', () => {
    const core = fs.readFileSync(path.join(PM, 'resources', 'js', 'src', 'core.js'), 'utf8');
    // eslint-disable-next-line no-new-func
    const esc = new Function(functionSource(core, 'ppEscKey') + '\nreturn ppEscKey;')();
    assert.strictEqual(esc({ key: 'Escape', keyCode: 27 }), true);
    assert.strictEqual(esc({ key: 'Escape', keyCode: 27, isComposing: true }), false, 'isComposing');
    assert.strictEqual(esc({ key: 'Escape', keyCode: 229 }), false, 'keyCode 229');
    assert.strictEqual(esc({ key: 'Process', keyCode: 229 }), false);
    assert.strictEqual(esc({ key: 'Enter', keyCode: 13 }), false);
    assert.strictEqual(esc(null), false);
});

test('every Escape handler of ExmentPM leaves an IME conversion alone', () => {
    const files = [];
    const walk = (dir) => fs.readdirSync(dir, { withFileTypes: true }).forEach((d) => {
        const p = path.join(dir, d.name);
        if (d.isDirectory()) { if (d.name !== 'vendor' && d.name !== 'node_modules') { walk(p); } return; }
        // script.js is built from src/ (checked by build-pm-script.js --check)
        if (/\.(js|php)$/.test(d.name) && !(d.name === 'script.js' && path.basename(dir) === 'js')) { files.push(p); }
    });
    walk(PM);
    const bad = [];
    files.forEach((p) => {
        fs.readFileSync(p, 'utf8').split('\n').forEach((line, i) => {
            if (!/key [!=]== '(Escape|Esc)'/.test(line)) { return; }
            if (/ppEscKey|isComposing/.test(line)) { return; }
            bad.push(path.relative(PM, p) + ':' + (i + 1) + ': ' + line.trim());
        });
    });
    assert.deepStrictEqual(bad, [], 'Escape without the IME check');
    const boot = fs.readFileSync(path.join(PM, 'resources', 'js', 'src', 'boot.js'), 'utf8');
    assert.ok(/onPpDockKey[\s\S]{0,200}!ppEscKey\(ev\)/.test(boot), 'the comment dock');
    const save = fs.readFileSync(path.join(PM, 'resources', 'js', 'src', 'form-save.js'), 'utf8');
    assert.ok(/onNedKey[\s\S]{0,200}ppEscKey\(ev\) && !NED\.el\.hidden/.test(save), 'the editor');
    const form = fs.readFileSync(path.join(PM, 'resources', 'js', 'src', 'form.js'), 'utf8');
    assert.ok(/onFmKey[\s\S]{0,200}ppEscKey\(ev\) && !FM\.el\.hidden/.test(form), 'the form');
});

// --- the screens: the change count compares times in one shape ----------------------------

function functionSource(source, name) {
    const start = source.indexOf('function ' + name + '(');
    assert.ok(start >= 0, 'function ' + name + ' is not in the source');
    let depth = 0;
    for (let i = source.indexOf('{', start); i < source.length; i++) {
        if (source[i] === '{') { depth++; }
        if (source[i] === '}' && --depth === 0) { return source.slice(start, i + 1); }
    }
    throw new Error('function ' + name + ' does not end');
}

test('the form: a time is compared as HH:MM, blank as empty', () => {
    // eslint-disable-next-line no-new-func
    const norm = new Function(functionSource(FORM, 'nedTimeNorm') + '\nreturn nedTimeNorm;')();
    assert.strictEqual(norm('14:30:00'), '14:30');
    assert.strictEqual(norm('9:05'), '09:05');
    assert.strictEqual(norm(' '), '');
    assert.strictEqual(norm(null), '');
    assert.strictEqual(norm(undefined), '');
    assert.strictEqual(norm('00:00'), '00:00', 'midnight stays a time in a plain time column');
});

test('the form: the change count reads and compares time columns through it', () => {
    // eslint-disable-next-line no-new-func
    const run = new Function('NED', 'nedInputEl', functionSource(FORM, 'nedTimeNorm') + '\n' +
        functionSource(FORM, 'nedCollect') + '\n' + functionSource(FORM, 'nedBuildDiff') + '\nreturn nedBuildDiff();');
    const inputs = { start_time: { tagName: 'INPUT', value: '' }, due_time: { tagName: 'INPUT', value: '14:30' } };
    const NED = {
        initial: JSON.stringify({ start_time: null, due_time: '14:30:00' }),
        columns: [{ name: 'start_time', type: 'time' }, { name: 'due_time', type: 'time' }],
    };
    assert.deepStrictEqual(run(NED, (n) => inputs[n]), {}, 'empty to empty and 14:30:00 to 14:30 are no change');
    inputs.start_time.value = '12:00';
    assert.deepStrictEqual(run(NED, (n) => inputs[n]), { start_time: '12:00' }, 'a picked time is');
});

test('the quick edit and the in-place edit compare the start and due times as HH:MM', () => {
    const detail = fs.readFileSync(path.join(PM, 'resources', 'js', 'src', 'issue-detail.js'), 'utf8');
    assert.ok(detail.includes("if (name === 'dt' || name === 'stm') { out[name] = qeRowValue(name, out[name]) || ''; }"), 'the quick edit');
    assert.ok(detail.includes("return (w.dataset.qe === 'dt' || w.dataset.qe === 'stm') ? (qeRowValue(w.dataset.qe, v) || '') : v;"), 'the in-place edit');
});

console.log(failed ? '\n' + failed + ' failed' : '\nall passed');
process.exit(failed ? 1 : 0);
