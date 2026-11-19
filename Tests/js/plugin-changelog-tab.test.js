// Test-tags: areas=plugin-settings risks=UI,FLUXO
// What Resources/js/plugin-changelog-tab.js exposes: the install of the callback core calls with the block. The tab itself (moving the
// block into a pane of the modal) is checked in the browser (scripts/5/e2e/tests/mcp-settings.spec.js).
//
//   docker exec mautic-mautic_web-1 sh -c "cd /var/www/html/docroot/plugins/MauticMcpBundle && node --test 'Tests/js/*.test.js'"
'use strict';

const test   = require('node:test');
const assert = require('node:assert');
const api    = require('../../Resources/js/plugin-changelog-tab.js');
const {page, empty} = require('./fake-page.js');

test('install: the callback of the template is on Mautic', () => {
    const Mautic = {};
    api.install(empty, Mautic);

    assert.strictEqual(typeof Mautic.mcpChangelogTab, 'function');
});

test('install: without jQuery or Mautic nothing is touched', () => {
    const Mautic = {};
    api.install(null, Mautic);
    assert.deepStrictEqual(Mautic, {}, 'a callback without jQuery would throw when core calls it');
    assert.doesNotThrow(() => api.install(() => ({}), null));
});

test('moveToTab: a block outside a tab content is left alone', () => {
    assert.strictEqual(api.moveToTab(empty, {}), false);
});

test('moveToTab: the tab is put last, the title of the block is dropped and the first tab stays the active one', () => {
    const {$, block, log} = page(false);

    assert.strictEqual(api.moveToTab($, block), true);
    assert.deepStrictEqual(log, [
        'removed .mcp-changelog-title',
        'li appended to tabs: <li id="mcp-changelog-tab"></li>',
        'pane appended to content: <div class="tab-pane fade bdr-w-0"></div>',
    ]);
});

test('moveToTab: a second call does not add the tab again', () => {
    const {$, block, log} = page(true);

    assert.strictEqual(api.moveToTab($, block), false);
    assert.deepStrictEqual(log, []);
});

test('moveToTab: a tab content with no tab list before its form is left alone', () => {
    const {$, block, log} = page(false, true);

    assert.strictEqual(api.moveToTab($, block), false);
    assert.deepStrictEqual(log, []);
});

test('install: the callback core calls moves the block into the tab', () => {
    const {$, block, log} = page(false);
    const Mautic = {};
    api.install($, Mautic);

    Mautic.mcpChangelogTab(block);

    assert.deepStrictEqual(log, [
        'removed .mcp-changelog-title',
        'li appended to tabs: <li id="mcp-changelog-tab"></li>',
        'pane appended to content: <div class="tab-pane fade bdr-w-0"></div>',
    ]);
});
