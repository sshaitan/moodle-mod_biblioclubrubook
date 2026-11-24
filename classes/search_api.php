<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Book from biblioclub.ru module
 *
 * @package mod_biblioclubrubook
 * @copyright 2020 Vadim Dvorovenko
 * @copyright 2020 ООО «ЗНАНИУМ»
 * @copyright 2022 Pavel Lobanov
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


namespace mod_biblioclubrubook;

defined('MOODLE_INTERNAL') || die();

global $CFG;

require_once($CFG->libdir . '/filelib.php');
require_once($CFG->dirroot . '/lib/externallib.php');
/**
 * Course-scoped book-authoring search service.
 */
class search_api extends \external_api {
    /**
     * Describe the course-scoped search request.
     *
     * @return \external_function_parameters
     */
    public static function search_books_parameters() {
        return new \external_function_parameters([
            'courseid' => new \external_value(PARAM_INT, 'Course in which the book is being added or edited'),
            'searchquery' => new \external_value(PARAM_TEXT, 'Search query'),
            'page' => new \external_value(PARAM_INT, 'Results page; zero selects the first page', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Describe only the publication fields consumed by the picker.
     *
     * Titles and author labels are plain text; saved bibliography remains cleaned HTML.
     *
     * @return \external_single_structure
     */
    public static function search_books_returns() {
        return new \external_single_structure([
            'publications' => new \external_multiple_structure(new \external_single_structure([
                'id' => new \external_value(PARAM_INT, 'Biblioclub publication ID'),
                'author' => new \external_value(PARAM_TEXT, 'Author metadata', VALUE_DEFAULT, ''),
                'cname' => new \external_value(PARAM_TEXT, 'Publication title', VALUE_DEFAULT, ''),
                'cover' => new \external_value(PARAM_URL, 'Publication cover URL', VALUE_DEFAULT, ''),
                'biblio_record' => new \external_value(PARAM_TEXT, 'Plain bibliographic description', VALUE_DEFAULT, ''),
                'biblio' => new \external_value(PARAM_CLEANHTML, 'Cleaned bibliography for the resource', VALUE_DEFAULT, ''),
            ])),
            '_meta' => new \external_single_structure([
                'currentPage' => new \external_value(PARAM_INT, 'Current result page'),
                'pageCount' => new \external_value(PARAM_INT, 'Number of result pages'),
            ]),
        ]);
    }

    /**
     * Search only after authorising the current user in the requested course.
     *
     * @param int $courseid Course being edited.
     * @param string $searchquery Publication title or ID.
     * @param int $page Results page, or zero for the first page.
     * @return array Search results; validated by the inherited external API contract.
     */
    public static function search_books($courseid, $searchquery, $page = 0) {
        $params = self::validate_parameters(self::search_books_parameters(), [
            'courseid' => $courseid,
            'searchquery' => $searchquery,
            'page' => $page,
        ]);
        if ($params['courseid'] <= 0 || $params['page'] < 0) {
            throw new \invalid_parameter_exception('A positive course ID and a non-negative page are required.');
        }

        $context = \context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('mod/biblioclubrubook:addinstance', $context);

        $cookie = ub_api::get_auth_cookie();
        $result = ub_api::search_request($cookie ?? '', $params['searchquery'], $params['page']);
        foreach ($result['publications'] as $index => $publication) {
            if (!is_array($publication)) {
                throw new \invalid_response_exception('Invalid publication record.');
            }
            $result['publications'][$index] = \mod_biblioclubrubook\local\output_safety::publication($publication);
        }
        return $result;
    }
}
