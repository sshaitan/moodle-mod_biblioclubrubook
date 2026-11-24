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
 * Open a validated link without constructing inline JavaScript from a URL.
 *
 * @module mod_biblioclubrubook/reader
 * @copyright 2026 Pavel Lobanov
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Open the link rendered by the reader template.
 *
 * @param {string} rootid ID of the reader container.
 */
export function init(rootid) {
    var root = document.getElementById(rootid);
    if (!root || root.getAttribute('data-reader-initialised') === 'true') {
        return;
    }
    var link = root.querySelector('[data-action="open-reader"]');
    if (!link) {
        return;
    }
    root.setAttribute('data-reader-initialised', 'true');
    try {
        // Popups can be blocked, or return null when noopener is used.
        // Keep the manual link available as the no-JS/blocked-popup fallback.
        window.open(link.href, '_blank', 'noopener,noreferrer');
    } catch (error) {
        // The Moodle page and its manual link remain available.
    }
}
