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
// along with Moodle. If not, see <https://www.gnu.org/licenses/>.

/**
 * Native link navigation, delegated events and repeated AMD initialisation.
 *
 * @copyright 2026 Pavel Lobanov
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
const assert = require('assert').strict;
const fs = require('fs');
const path = require('path');
const vm = require('vm');

for (const built of [false, true]) {
    const listeners = [];
    const sandbox = {document: {addEventListener(type, handler) { listeners.push({type, handler}); }}};
    let navigation;
    if (built) {
        sandbox.define = (name, dependencies, factory) => {
            assert.equal(name, 'mod_biblioclubrubook/course_links');
            assert.deepEqual(Array.from(dependencies), ['exports']);
            navigation = {};
            factory(navigation);
        };
        vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../amd/build/course_links.min.js'), 'utf8'), sandbox);
    } else {
        vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../amd/src/course_links.js'), 'utf8')
            .replace('export function init', 'function init'), sandbox);
        navigation = sandbox;
    }
    const first = 'https://moodle.example.invalid/mod/biblioclubrubook/view.php?id=7';
    const second = 'https://moodle.example.invalid/mod/biblioclubrubook/view.php?id=8';
    navigation.init(null);
    navigation.init('');
    assert.equal(listeners.length, 0);
    navigation.init(first);
    navigation.init(first);
    navigation.init(second);
    assert.equal(listeners.length, 1);
    assert.equal(listeners[0].type, 'click');
    const click = listeners[0].handler;
    const anchor = (href, initial = {}) => ({
        tagName: 'A', href, attributes: {...initial},
        getAttribute(name) { return this.attributes[name] || null; },
        setAttribute(name, value) { this.attributes[name] = value; },
    });
    const firstLink = anchor(first, {rel: 'nofollow'});
    const event = {target: {tagName: 'SPAN', parentNode: firstLink}, defaultPrevented: false,
        preventDefault() { throw new Error('Native navigation must remain available'); }};
    click(event);
    click(event);
    assert.equal(firstLink.attributes.target, '_blank');
    assert.equal(firstLink.attributes.rel, 'nofollow noopener noreferrer');
    assert.equal(firstLink.href, first);
    const secondLink = anchor(second, {rel: 'noopener noreferrer'});
    click({target: secondLink});
    assert.equal(secondLink.attributes.rel, 'noopener noreferrer');
    assert.equal(secondLink.attributes.target, '_blank');
    for (const url of [first.replace('id=7', 'id=9'), first.replace('moodle.example.invalid', 'foreign.example.invalid')]) {
        const other = anchor(url);
        click({target: other});
        assert.deepEqual(other.attributes, {});
    }
    const prevented = anchor(first);
    click({target: prevented, defaultPrevented: true});
    assert.deepEqual(prevented.attributes, {});
    assert.doesNotThrow(() => click({target: {tagName: 'DIV'}}));
}
console.log('OK (course links source/build: native navigation, delegation, exact URLs, repeated init and cancelled events)');
