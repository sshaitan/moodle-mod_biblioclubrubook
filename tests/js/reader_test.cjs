// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle. If not, see <http://www.gnu.org/licenses/>.

/**
 * Offline source/build tests for reader popup blocking and idempotent startup.
 *
 * @copyright 2026 Pavel Lobanov
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
const assert = require('assert').strict;
const fs = require('fs');
const path = require('path');
const vm = require('vm');

for (const built of [false, true]) {
    for (const mode of ['blocked', 'throws', 'missing-root', 'missing-link']) {
        const calls = [];
        const attributes = {};
        const root = {
            getAttribute(name) { return attributes[name]; },
            setAttribute(name, value) { attributes[name] = value; },
            querySelector() { return mode === 'missing-link' ? null : {href: 'https://biblioclub.ru/?a=1&b=2'}; },
        };
        const sandbox = {
            document: {getElementById() { return mode === 'missing-root' ? null : root; }},
            window: {open(...args) {
                calls.push(args);
                if (mode === 'throws') { throw new Error('Popup blocked'); }
                return null;
            }},
        };
        let reader;
        if (built) {
            sandbox.define = (name, dependencies, factory) => {
                assert.equal(name, 'mod_biblioclubrubook/reader');
                assert.deepEqual(Array.from(dependencies), ['exports']);
                reader = {};
                factory(reader);
            };
            vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../amd/build/reader.min.js'), 'utf8'), sandbox);
        } else {
            const source = fs.readFileSync(path.join(__dirname, '../../amd/src/reader.js'), 'utf8')
                .replace('export function init', 'function init');
            vm.runInNewContext(source, sandbox);
            reader = sandbox;
        }
        assert.doesNotThrow(() => reader.init('test-root'));
        assert.doesNotThrow(() => reader.init('test-root'));
        const expected = mode.startsWith('missing-') ? 0 : 1;
        assert.equal(calls.length, expected, `${built ? 'build' : 'source'}: ${mode}`);
        if (expected) {
            assert.deepEqual(calls[0], ['https://biblioclub.ru/?a=1&b=2', '_blank', 'noopener,noreferrer']);
        }
    }
}
console.log('OK (8 reader source/build cases: blocked popup, exception, missing elements, repeated init)');
