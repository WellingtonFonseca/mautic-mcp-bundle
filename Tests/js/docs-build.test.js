// Test-tags: areas=plugin-settings risks=INFRA,FLUXO
'use strict';

const test   = require('node:test');
const assert = require('node:assert');
const fs     = require('node:fs');
const os     = require('node:os');
const path   = require('node:path');
const {spawnSync} = require('node:child_process');

const root  = path.join(__dirname, '../..');
const build = path.join(root, 'docs/_tools/build.py');
const out   = fs.mkdtempSync(path.join(os.tmpdir(), 'docs-build · '));

function run(src, dest) {
    return spawnSync('python3', [build, src, dest], {encoding: 'utf8'});
}

test('docs-build · every guide page becomes one index.html with icon, version and working menu links', () => {
    const r = run(path.join(root, 'docs'), out);
    assert.strictEqual(r.status, 0, r.stderr);
    const page = fs.readFileSync(path.join(out, 'index.html'), 'utf8');
    assert.ok(fs.existsSync(path.join(out, '.nojekyll')));

    const version = fs.readFileSync(path.join(root, 'Config/config.php'), 'utf8').match(/'version'\s*=>\s*'([^']+)'/)[1];
    assert.ok(page.includes('Versão ' + version), 'version of Config/config.php in the header');
    assert.ok(page.includes('src="data:image/png;base64,'), 'plugin icon embedded');

    const pages = fs.readdirSync(path.join(root, 'docs')).filter(n => /^\d.*\.md$/.test(n));
    assert.ok(pages.length >= 4);
    assert.strictEqual(page.split('<div class="prose">').length - 1, pages.length, 'one block per page');

    const ids = new Set([...page.matchAll(/\sid="([^"]+)"/g)].map(m => m[1]));
    const links = [...page.matchAll(/<a href="#([^"]+)"/g)].map(m => m[1]);
    assert.ok(links.length > 0, 'menu has links');
    for (const l of links) assert.ok(ids.has(l), 'menu link #' + l + ' has a target');
});

test('docs-build · a docs folder without site.txt fails instead of publishing an empty site', () => {
    const empty = fs.mkdtempSync(path.join(os.tmpdir(), 'docs-build · empty · '));
    const r = run(empty, path.join(empty, '_site'));
    assert.notStrictEqual(r.status, 0);
    assert.ok(!fs.existsSync(path.join(empty, '_site/index.html')));
});

test('docs-build · the Pages workflow builds docs and republishes when plugin version or icon change', () => {
    const wf = fs.readFileSync(path.join(root, '.github/workflows/pages.yml'), 'utf8');
    assert.ok(wf.includes('python3 docs/_tools/build.py docs docs/_site'));
    for (const p of ["'docs/**'", "'Config/config.php'", "'Assets/img/icon.png'"]) assert.ok(wf.includes(p), p);
    assert.ok(wf.includes('path: docs/_site'));
    assert.ok(wf.includes('actions/deploy-pages'));
});

test('docs-build · the API example page shows the JSON-RPC envelope, not a bare payload', () => {
    const r = run(path.join(root, 'docs'), out);
    assert.strictEqual(r.status, 0, r.stderr);
    const page = fs.readFileSync(path.join(out, 'index.html'), 'utf8');
    assert.ok(page.includes('structuredContent'), 'result.structuredContent documented');
    assert.ok(page.includes('jsonrpc'), 'envelope shown');
});

test('docs-build · the site ends with the Changelog section: every day of CHANGELOG.md, newest first, linked in the menu', () => {
    const r = run(path.join(root, 'docs'), out);
    assert.strictEqual(r.status, 0, r.stderr);
    const page = fs.readFileSync(path.join(out, 'index.html'), 'utf8');
    const days = [...fs.readFileSync(path.join(root, 'CHANGELOG.md'), 'utf8').matchAll(/^##\s+(\d{4}-\d{2}-\d{2})\s*$/gm)].map(m => m[1]);
    assert.ok(days.length > 0);

    const at = page.indexOf('id="changelog"');
    assert.ok(at > 0, 'changelog section exists');
    assert.ok(page.includes('<a href="#changelog">Changelog</a>'), 'menu link');
    assert.ok(at > page.lastIndexOf('<section class="endpoint'), 'changelog comes after every guide/endpoint page');
    const section = page.slice(at);
    let last = -1;
    for (const d of days) {
        const i = section.indexOf('<strong>' + d + '</strong>');
        assert.ok(i > last, 'day ' + d + ' present, in file order');
        last = i;
    }
    assert.ok(!section.includes('&lt;!-- v') && !section.includes('<!-- v'), 'version comments are not shown as entries');
});

test('docs-build · changelog parser follows the plugin rules: only "- " lines under a dated "##" count', () => {
    const f = path.join(out, 'changelog-rules.md');
    fs.writeFileSync(f, [
        '# Changelog', '- before any day is ignored', '',
        '## 2026-02-02', '<!-- v1.0.0 -->', '- first', '- second', '### sub heading', '- third (sub heading does not close the day)', '',
        '## Notas', '- ignored: not a dated block', '',
        '## 2026-01-01', '- old', ''].join('\n'));
    // build.py runs main() on import, so load only the changelog() function from its source.
    const code = `import ast,re,sys,json,pathlib
t=ast.parse(open('${build}',encoding='utf8').read())
fn=[n for n in t.body if isinstance(n,ast.FunctionDef) and n.name=='changelog']
ns={'re':re}
exec(compile(ast.Module(fn,[]),'b','exec'),ns)
print(json.dumps(ns['changelog'](pathlib.Path(sys.argv[1]))))`;
    const r = spawnSync('python3', ['-c', code, f], {encoding: 'utf8'});
    assert.strictEqual(r.status, 0, r.stderr);
    assert.deepStrictEqual(JSON.parse(r.stdout), [
        ['2026-02-02', ['first', 'second', 'third (sub heading does not close the day)']],
        ['2026-01-01', ['old']],
    ]);
});

test('docs-build · editing CHANGELOG.md republishes the Pages site', () => {
    const wf = fs.readFileSync(path.join(root, '.github/workflows/pages.yml'), 'utf8');
    assert.ok(wf.includes("'CHANGELOG.md'"));
});
