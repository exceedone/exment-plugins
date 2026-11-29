#!/usr/bin/env node
/**
 * The version of a plugin in the READMEs is the one of its config.json, when it changes.
 *
 *   node .github/ci/check-readme-versions.js <base commit>   only the plugins whose version differs from <base>
 *   node .github/ci/check-readme-versions.js --all           every plugin
 *
 * For each of those plugins (folder <dir>/<Name>/ with config.json):
 * - README.md (top): the rows "Released: <Name> <version>" and "リリース済み: <Name> <version>"
 *   say the version of config.json. A plugin with neither (in development) is not checked.
 *   When one of the two is there, the other must be there too.
 * - <dir>/README.md: a table with a column "Version" and a row "| [`<Name>/`](<Name>/) | ..."
 *   says the version of config.json (ExmentPM).
 * A pull request never changes a version (CONTRIBUTING.md), so an ordinary one checks nothing;
 * the release commit does.
 * Without a base that git can read, every plugin is checked.
 * Exit code 1 when a line is to be changed; each is printed with its file and line.
 */
'use strict';
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');

const root = path.resolve(__dirname, '..', '..');
const arg = process.argv[2] || '--all';

function git(args) {
    return execFileSync('git', args, { cwd: root, encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore'] });
}

function plugins() {
    const out = [];
    for (const top of fs.readdirSync(root, { withFileTypes: true })) {
        if (!top.isDirectory() || top.name.startsWith('.')) {
            continue;
        }
        for (const sub of fs.readdirSync(path.join(root, top.name), { withFileTypes: true })) {
            const config = top.name + '/' + sub.name + '/config.json';
            if (sub.isDirectory() && fs.existsSync(path.join(root, config))) {
                out.push({ dir: top.name, name: sub.name, config });
            }
        }
    }
    return out;
}

function versionOf(text) {
    try {
        return String(JSON.parse(text).version || '');
    } catch (e) {
        return '';
    }
}

let base = null;
if (arg !== '--all') {
    if (/^0+$/.test(arg)) {
        console.log(`No base commit (${arg}): every plugin is checked.`);
    } else {
        try {
            git(['cat-file', '-e', arg + '^{commit}']);
            base = arg;
        } catch (e) {
            console.log(`The base ${arg} cannot be read: every plugin is checked.`);
        }
    }
}

const errors = [];
let checked = 0;
let skipped = 0;

function lines(file) {
    const p = path.join(root, file);
    return fs.existsSync(p) ? fs.readFileSync(p, 'utf8').split(/\r?\n/) : [];
}

function report(file, line, text) {
    errors.push({ file, line, text });
}

for (const p of plugins()) {
    const version = versionOf(fs.readFileSync(path.join(root, p.config), 'utf8'));
    if (base !== null) {
        let before = '';
        try {
            before = versionOf(git(['show', base + ':' + p.config]));
        } catch (e) {
            before = ''; // a new plugin
        }
        if (before === version) {
            continue;
        }
        console.log(`${p.name}: ${before || '(new)'} -> ${version}`);
    }
    checked++;

    // the top README: "Released: <Name> <x.y.z>" (en) and "リリース済み: <Name> <x.y.z>" (ja)
    const top = lines('README.md');
    const marks = { en: 'Released: ', ja: 'リリース済み: ' };
    const found = { en: 0, ja: 0 };
    top.forEach((text, i) => {
        for (const lang of Object.keys(marks)) {
            const re = new RegExp(marks[lang] + p.name + ' ([0-9][0-9A-Za-z.\\-]*)', 'g');
            let m;
            while ((m = re.exec(text)) !== null) {
                found[lang]++;
                if (m[1] !== version) {
                    report('README.md', i + 1, `"${marks[lang]}${p.name} ${m[1]}" → "${marks[lang]}${p.name} ${version}" (config.json: ${p.config})`);
                }
            }
        }
    });
    if (found.en === 0 && found.ja === 0) {
        console.log(`  README.md: no row says "Released: ${p.name}" (in development): not checked`);
        skipped++;
    } else {
        for (const lang of Object.keys(marks)) {
            if (found[lang] === 0) {
                const other = lang === 'en' ? 'ja' : 'en';
                report('README.md', 0, `"${marks[other]}${p.name}" is there but "${marks[lang]}${p.name} ${version}" is not: write it in the ${lang === 'en' ? 'English' : 'Japanese'} table too`);
            }
        }
    }

    // the README of the folder: the column "Version" of the row of the plugin
    const own = p.dir + '/README.md';
    let header = null;
    lines(own).forEach((text, i) => {
        if (!text.startsWith('|')) {
            header = null;
            return;
        }
        const cells = text.split('|').slice(1, -1).map((c) => c.trim());
        if (header === null) {
            header = cells;
            return;
        }
        const col = header.indexOf('Version');
        if (col >= 0 && cells[0] === '[`' + p.name + '/`](' + p.name + '/)' && cells[col] !== version) {
            report(own, i + 1, `the Version of the row of ${p.name}: "${cells[col]}" → "${version}" (config.json: ${p.config})`);
        }
    });
}

if (base !== null && checked === 0) {
    console.log('No version of a config.json changed: nothing to check.');
}
for (const e of errors) {
    const at = e.line > 0 ? `${e.file}:${e.line}` : e.file;
    console.log(`::error file=${e.file}${e.line > 0 ? ',line=' + e.line : ''}::${e.text}`);
    console.log(`  ${at}: ${e.text}`);
}
if (errors.length > 0) {
    console.log(`\n${errors.length} line(s) to change. In the release commit, change the version in the READMEs too (docs/releasing.md).`);
    process.exit(1);
}
if (checked > 0) {
    console.log(`OK: the READMEs say the versions of config.json (${checked - skipped} plugin(s)` + (skipped > 0 ? `, ${skipped} in development not in the status table` : '') + ').');
}
