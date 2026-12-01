// Test-tags: areas=mcp risks=UI,FLUXO
// What Resources/js/api-client-alert.js does on the OAuth2 credential form: when the alert is added, once only, and with what text.
//
//   docker exec mautic-mautic_web-1 sh -c "cd /var/www/html/docroot/plugins/MauticMcpBundle && node --test 'Tests/js/*.test.js'"
'use strict';

const test   = require('node:test');
const assert = require('node:assert');
const api    = require('../../Resources/js/api-client-alert.js');

const options = {title: 'T', tokenLabel: 'Token URL:', tokenUrl: 'https://m.test/oauth/v2/token', mcpLabel: 'MCP:', mcpUrl: 'https://m.test/api/mcp', grantType: 'G', copy: 'Copy', copied: 'Copied'};

// minimal jQuery: elements are {tag, cls, texts, kids}; only what the script uses
function world({formPresent = true, mode = undefined, alreadyMarked = false} = {}) {
    const inserted = [];
    const el = (html) => {
        const o = {html, text: '', kids: [], length: 1};
        o.text_  = o.text;
        o.append = (c) => { o.kids.push(c); return o; };
        o.text   = (t) => { if (undefined === t) { return o.text_; } o.text_ = t; return o; };
        o.on     = () => o;
        o.insertAfter = () => { inserted.push(o); return o; };
        return o;
    };
    const form = {
        length: formPresent ? 1 : 0,
        find: (sel) => {
            if ('#client_api_mode' === sel) { return {val: () => mode}; }
            if ('.mcp-api-client-alert' === sel) { return {length: alreadyMarked ? 1 : 0}; }
            return {length: 1, last: () => ({})};
        },
    };
    const $ = (arg) => ('string' === typeof arg && arg.startsWith('<')) ? el(arg) : form;
    const flat = (o) => [o.text_ || '', ...o.kids.map((k) => ('string' === typeof k ? k : flat(k)))].join('|');
    return {$, inserted, flat};
}

test('add: the alert shows the token URL and the MCP endpoint', () => {
    const w = world();
    assert.strictEqual(api.add(w.$, options), true);
    assert.strictEqual(w.inserted.length, 1);
    const text = w.inserted.map(w.flat).join();
    assert.ok(text.includes(options.tokenUrl));
    assert.ok(text.includes(options.mcpUrl));
});

test('add: no form on the page, nothing is added', () => {
    const w = world({formPresent: false});
    assert.strictEqual(api.add(w.$, options), false);
    assert.strictEqual(w.inserted.length, 0);
});

test('add: a form already marked is not given a second alert', () => {
    const w = world({alreadyMarked: true});
    assert.strictEqual(api.add(w.$, options), false);
    assert.strictEqual(w.inserted.length, 0);
});

test('add: a protocol other than OAuth2 gets no alert; OAuth2 (new form) and no select (edit form) do', () => {
    assert.strictEqual(api.add(world({mode: 'oauth1a'}).$, options), false);
    assert.strictEqual(api.add(world({mode: 'oauth2'}).$, options), true);
    assert.strictEqual(api.add(world({mode: undefined}).$, options), true);
});

test('install: without jQuery nothing throws', () => {
    assert.doesNotThrow(() => api.install(null, options));
});
