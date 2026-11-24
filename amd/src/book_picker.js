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
 * Search the library from the course activity form.
 *
 * @module mod_biblioclubrubook/book_picker
 * @copyright 2020 Vadim Dvorovenko
 * @copyright 2020 ООО «ЗНАНИУМ»
 * @copyright 2022 Pavel Lobanov
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Ajax from 'core/ajax';
import ModalCancel from 'core/modal_cancel';
import ModalEvents from 'core/modal_events';
import Notification from 'core/notification';
import {get_string as getString} from 'core/str';
import Templates from 'core/templates';

const component = 'mod_biblioclubrubook';

/**
 * Create a cancel modal on Moodle versions with the direct or legacy API.
 *
 * @param {object} options Modal title and body.
 * @returns {Promise<object>}
 */
async function createModal(options) {
    if (typeof ModalCancel.create === 'function') {
        return ModalCancel.create(options);
    }
    return new Promise((resolve, reject) => {
        require(['core/modal_factory'], factory => {
            factory.create({...options, type: factory.types.CANCEL}).then(resolve).catch(reject);
        }, reject);
    });
}

/**
 * Share an in-flight or loaded page between pagination and preloading.
 *
 * @param {number} courseid Course being edited.
 * @param {object} search Current query and its page requests.
 * @param {number} page Page number.
 * @returns {Promise<object>}
 */
function requestPage(courseid, search, page) {
    if (!search.pages.has(page)) {
        const [request] = Ajax.call([{
            methodname: 'mod_biblioclubrubook_search',
            args: {courseid, searchquery: search.query, page},
        }]);
        const result = Promise.resolve(request).catch(error => {
            search.pages.delete(page);
            throw error;
        });
        search.pages.set(page, result);
    }
    return search.pages.get(page);
}

/**
 * Build first, last and nearby page links with gaps for larger result sets.
 *
 * @param {number} current Current page number.
 * @param {number} total Number of available pages.
 * @returns {object[]}
 */
function pageLinks(current, total) {
    const links = [];
    let previous = 0;
    for (const page of new Set([1, ...[current - 2, current - 1, current, current + 1, current + 2]
        .filter(page => page > 1 && page < total), total])) {
        if (page - previous > 1) {
            links.push({gap: true});
        }
        links.push({page, current: page === current});
        previous = page;
    }
    return links;
}

/**
 * Bind the picker button to the existing Moodle form fields.
 *
 * @param {number} courseid Course being edited.
 */
export function init(courseid) {
    const button = document.getElementById('id_book_select');
    if (!button || button.dataset.biblioclubPicker) {
        return;
    }
    const fields = {
        id: document.getElementById('id_book_id'),
        biblio: document.getElementById('id_book_biblio'),
        cover: document.getElementById('id_book_cover'),
        cname: document.getElementById('id_book_description'),
    };
    button.dataset.biblioclubPicker = 'true';
    let search = {query: '', pages: new Map(), current: 1};
    button.addEventListener('click', async event => {
        event.preventDefault();
        button.disabled = true;
        let modal;
        try {
            const [title, body, searching, failure, empty] = await Promise.all([
                getString('modal_title', component),
                Templates.render(`${component}/book_picker`, {query: search.query}),
                getString('searching', component),
                getString('search_error', component),
                getString('nothing_found', component),
            ]);
            modal = await createModal({title, body, large: true});
            modal.setLarge();
            const root = modal.getRoot();
            const form = root[0].querySelector('form');
            const status = root[0].querySelector('[role="status"]');
            const results = root[0].querySelector('[data-region="results"]');
            const submit = form.querySelector('button[type="submit"]');
            let publications = [];
            let busy = false;
            let closed = false;

            root.one(ModalEvents.hidden, () => {
                closed = true;
                modal.destroy();
                button.disabled = false;
                button.focus();
            });

            /**
             * Render a page and cache its neighbours while the modal remains open.
             *
             * @param {number} page Page to display.
             */
            const showPage = async page => {
                busy = true;
                submit.disabled = true;
                status.classList.remove('text-danger');
                status.textContent = searching;
                try {
                    const data = await requestPage(courseid, search, page);
                    const {currentPage, pageCount} = data._meta;
                    const html = data.publications.length ? await Templates.render(`${component}/book_picker_results`, {
                        publications: data.publications,
                        multipage: pageCount > 1,
                        previous: currentPage > 1 ? currentPage - 1 : 0,
                        next: currentPage < pageCount ? currentPage + 1 : 0,
                        pages: pageCount > 1 ? pageLinks(currentPage, pageCount) : [],
                    }) : '';
                    if (closed) {
                        return;
                    }
                    search.current = currentPage || page;
                    publications = data.publications;
                    Templates.replaceNodeContents(results, html, '');
                    status.textContent = publications.length ? '' : empty;
                    for (const neighbour of [currentPage - 1, currentPage + 1]) {
                        if (neighbour >= 1 && neighbour <= pageCount) {
                            requestPage(courseid, search, neighbour).catch(() => null);
                        }
                    }
                } catch (error) {
                    if (!closed) {
                        status.classList.add('text-danger');
                        status.textContent = failure;
                    }
                } finally {
                    busy = false;
                    submit.disabled = false;
                }
            };

            form.addEventListener('submit', event => {
                event.preventDefault();
                const query = form.elements.searchquery.value.trim();
                if (!busy && query) {
                    if (query !== search.query) {
                        search = {query, pages: new Map(), current: 1};
                        publications = [];
                        results.textContent = '';
                    }
                    showPage(search.current);
                }
            });
            results.addEventListener('click', event => {
                const action = event.target.closest('button[data-page], button[data-book-id]');
                if (!action || busy) {
                    return;
                }
                if (action.dataset.page) {
                    showPage(Number(action.dataset.page));
                    return;
                }
                const book = publications.find(book => String(book.id) === action.dataset.bookId);
                if (book) {
                    for (const [name, field] of Object.entries(fields)) {
                        field.value = book[name];
                    }
                    modal.hide();
                }
            });
            modal.show();
            if (search.query) {
                showPage(search.current);
            }
        } catch (error) {
            if (modal) {
                modal.destroy();
            }
            button.disabled = false;
            Notification.exception(error);
        }
    });
    button.disabled = false;
}
