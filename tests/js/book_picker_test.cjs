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
 * Regression checks for modal compatibility and the page request cache.
 *
 * @copyright 2026 Pavel Lobanov
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../amd/src/book_picker.js'), 'utf8')
    .replace(/^import .*;$/gm, '').replace('export function init', 'function init');

async function checkModal(modern) {
    const modal = {};
    let legacyLoads = 0;
    const sandbox = {
        ModalCancel: modern ? {create: () => Promise.resolve(modal)} : {},
        require(dependencies, resolve) {
            legacyLoads++;
            assert.deepEqual(Array.from(dependencies), ['core/modal_factory']);
            resolve({types: {CANCEL: 'cancel'}, create(options) {
                assert.equal(options.type, 'cancel');
                return Promise.resolve(modal);
            }});
        },
    };
    vm.runInNewContext(source, sandbox);
    assert.equal(await sandbox.createModal({title: 'Pick a book'}), modal);
    assert.equal(legacyLoads, modern ? 0 : 1);
}

async function checkRequests() {
    const requests = [];
    const sandbox = {Ajax: {call([request]) {
        requests.push(request);
        return [requests.length === 1 ? Promise.reject(new Error('Transient failure')) : Promise.resolve({})];
    }}};
    vm.runInNewContext(source, sandbox);
    const search = {query: 'mathematics', pages: new Map()};
    const failed = sandbox.requestPage(27, search, 1);
    assert.equal(sandbox.requestPage(27, search, 1), failed, 'Share an in-flight page request');
    await assert.rejects(failed, /Transient failure/);
    const retry = sandbox.requestPage(27, search, 1);
    await retry;
    assert.equal(sandbox.requestPage(27, search, 1), retry, 'Use the loaded page');
    await sandbox.requestPage(27, search, 2);
    for (const [index, request] of requests.entries()) {
        assert.equal(request.methodname, 'mod_biblioclubrubook_search');
        assert.equal(request.args.courseid, 27);
        assert.equal(request.args.searchquery, 'mathematics');
        assert.equal(request.args.page, index < 2 ? 1 : 2);
    }
    assert.equal(requests.length, 3);
}

(async () => {
    await checkModal(true);
    await checkModal(false);
    await checkRequests();
    console.log('OK (modern and legacy modals; course-scoped, retryable page cache)');
})().catch(error => { console.error(error); process.exitCode = 1; });
