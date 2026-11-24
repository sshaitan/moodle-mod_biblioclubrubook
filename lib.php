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


defined('MOODLE_INTERNAL') || die;

define('BIBLIOCLUBRUBOOK_BIBLIOGRAPHY_POSITION_BEFORE', 0);
define('BIBLIOCLUBRUBOOK_BIBLIOGRAPHY_POSITION_AFTER', 1);

require_once($CFG->libdir . '/completionlib.php');

/**
 * List of features supported in module
 *
 * @param string $feature FEATURE_xx constant for requested feature
 * @return bool|null True if module supports feature, false if not, null if doesn't know
 */
function biblioclubrubook_supports($feature) {
    switch ($feature) {
        case FEATURE_MOD_ARCHETYPE:
            return MOD_ARCHETYPE_RESOURCE;
        case FEATURE_GROUPS:
            return false;
        case FEATURE_GROUPINGS:
            return false;
        case FEATURE_MOD_INTRO:
            return true;
        case FEATURE_COMPLETION_TRACKS_VIEWS:
            return true;
        case FEATURE_GRADE_HAS_GRADE:
            return false;
        case FEATURE_GRADE_OUTCOMES:
            return false;
        case FEATURE_BACKUP_MOODLE2:
            return true;
        case FEATURE_SHOW_DESCRIPTION:
            return true;
        default:
            return null;
    }
}

/**
 * This function is used by the reset_course_userdata function in moodlelib.
 *
 * @param object $data the data submitted from the reset course.
 * @return array status array
 */
function biblioclubrubook_reset_userdata($data) {
    return [];
}

/**
 * Add module instance.
 *
 * @param object $data
 * @param object $mform
 * @return int new module instance id
 */
function biblioclubrubook_add_instance($data, $mform) {
    global $CFG, $DB;
    $config = get_config('biblioclubrubook');

    $data->bookid = $data->book['id'];
    $data->bookdescription = \mod_biblioclubrubook\local\output_safety::plain_text($data->book['description']);
    $data->bookcover = \mod_biblioclubrubook\local\output_safety::library_url($data->book['cover']);
    $data->bookbiblio = clean_param($data->book['biblio'], PARAM_CLEANHTML);
    unset($data->book);
    $data->bookpage = $data->page;
    $data->timemodified = time();
    if (!isset($data->showbibliography)) {
        $data->showbibliography = $config->showbibliography;
    }
    if (!isset($data->bibliographyposition)) {
        $data->bibliographyposition = $config->bibliographyposition;
    }
    $data->id = $DB->insert_record('biblioclubrubook', $data);

    $completiontimeexpected = !empty($data->completionexpected) ? $data->completionexpected : null;
    if ($CFG->version > 2017051500.00) {
        \core_completion\api::update_completion_date_event($data->coursemodule, 'url', $data->id, $completiontimeexpected);
    }

    return $data->id;
}

/**
 * Update module instance.
 * @param object $data
 * @param object $mform
 * @return bool true
 */
function biblioclubrubook_update_instance($data, $mform) {
    global $CFG, $DB;

    $config = get_config('biblioclubrubook');
    $data->bookid = $data->book['id'];
    $data->bookdescription = \mod_biblioclubrubook\local\output_safety::plain_text($data->book['description']);
    $data->bookcover = \mod_biblioclubrubook\local\output_safety::library_url($data->book['cover']);
    $data->bookbiblio = clean_param($data->book['biblio'], PARAM_CLEANHTML);
    unset($data->book);
    $data->bookpage = $data->page;
    $data->timemodified = time();
    $data->id = $data->instance;

    $DB->update_record('biblioclubrubook', $data);

    $completiontimeexpected = !empty($data->completionexpected) ? $data->completionexpected : null;
    if ($CFG->version > 2017051500.00) {
        \core_completion\api::update_completion_date_event(
            $data->coursemodule,
            'biblioclubrubook',
            $data->id,
            $completiontimeexpected
        );
    }

    return true;
}

/**
 * Delete module instance.
 * @param int $id
 * @return bool true
 */
function biblioclubrubook_delete_instance($id) {
    global $CFG, $DB;

    if (!$book = $DB->get_record('biblioclubrubook', ['id' => $id])) {
        return false;
    }

    $cm = get_coursemodule_from_instance('biblioclubrubook', $id);
    if ($CFG->version > 2017051500.00) {
        \core_completion\api::update_completion_date_event($cm->id, 'biblioclubrubook', $id, null);
    }

    // All context files are deleted automatically.
    $DB->delete_records('biblioclubrubook', ['id' => $id]);

    return true;
}

/**
 * Given a course_module object, this function returns any
 * "extra" information that may be needed when printing
 * this activity in a course listing.
 *
 * See get_array_of_activities in course/lib.php
 *
 * @param object $coursemodule
 * @return cached_cm_info info
 */
function biblioclubrubook_get_coursemodule_info($coursemodule) {
    global $DB;
    if (
        !$book = $DB->get_record(
            'biblioclubrubook',
            ['id' => $coursemodule->instance],
            'id, name, intro, introformat, bookdescription, bookbiblio, bookcover,
         showbibliography, bibliographyposition, showcover'
        )
    ) {
        return null;
    }
    $info = new cached_cm_info();

    $info->name = $book->name;
    $info->icon = '';

    $info->content = '';
    $bibliography = $book->showbibliography ? \mod_biblioclubrubook\local\output_safety::metadata_html(
        $book,
        context_module::instance($coursemodule->id)
    ) : '';

    if ($book->showbibliography && $book->bibliographyposition == BIBLIOCLUBRUBOOK_BIBLIOGRAPHY_POSITION_BEFORE) {
        $info->content .= $bibliography;
    }
    if ($coursemodule->showdescription) {
        // Convert intro to html. Do not filter cached version, filters run at display time.
        $info->content .= format_module_intro('biblioclubrubook', $book, $coursemodule->id, false);
    }
    if ($book->showbibliography && $book->bibliographyposition == BIBLIOCLUBRUBOOK_BIBLIOGRAPHY_POSITION_AFTER) {
        $info->content .= $bibliography;
    }

    return $info;
}

/**
 * Initialise link behaviour while rendering, rather than while building course caches.
 *
 * @param cm_info $cm Course module information.
 */
function biblioclubrubook_cm_info_view(cm_info $cm) {
    global $PAGE;
    if ($cm->uservisible) {
        $PAGE->requires->js_call_amd('mod_biblioclubrubook/course_links', 'init', [$cm->url->out(false)]);
    }
}

/**
 * Return a list of page types
 * @param string $pagetype current page type
 * @param stdClass $parentcontext Block's parent context
 * @param stdClass $currentcontext Current context of block
 */
function biblioclubrubook_page_type_list($pagetype, $parentcontext, $currentcontext) {
    return [];
}

/**
 * Export module resource contents
 *
 * @param stdClass $cm Course module object
 * @param string $baseurl Base URL for file downloads
 * @return array of file content
 */
function biblioclubrubook_export_contents($cm, $baseurl) {
    global $DB;
    $context = context_module::instance($cm->id);

    if (!has_capability('mod/biblioclubrubook:view', $context)) {
        return [];
    }
    $book = $DB->get_record('biblioclubrubook', ['id' => $cm->instance], '*', MUST_EXIST);
    $url = new moodle_url('/mod/biblioclubrubook/view.php', ['id' => $cm->id]);

    $file = [];
    $file['type'] = 'url';
    $file['filename'] = 'book';
    $file['filepath'] = null;
    $file['filesize'] = 0;
    $file['fileurl'] = $url->out(false);
    $file['timecreated'] = null;
    $file['timemodified'] = $book->timemodified;
    $file['sortorder'] = null;
    $file['userid'] = null;
    $file['author'] = null;
    $file['license'] = null;
    return [$file];
}

/**
 * Mark the activity completed (if required) and trigger the course_module_viewed event.
 *
 * @param stdClass $instance biblioclubrubook object
 * @param stdClass $course course object
 * @param stdClass $cm course module object
 * @param stdClass $context context object
 * @since Moodle 3.0
 */
function biblioclubrubook_view($instance, $course, $cm, $context) {

    // Trigger course_module_viewed event.
    $params = [
        'context' => $context,
        'objectid' => $instance->id,
    ];

    $event = \mod_biblioclubrubook\event\course_module_viewed::create($params);
    $event->add_record_snapshot('course_modules', $cm);
    $event->add_record_snapshot('course', $course);
    $event->add_record_snapshot('biblioclubrubook', $instance);
    $event->trigger();

    // Completion.
    $completion = new completion_info($course);
    $completion->set_module_viewed($cm);
}

/**
 * Check if the module has any update that affects the current user since a given time.
 *
 * @param cm_info $cm course module data
 * @param int $from the time to check updates from
 * @param array $filter if we need to check only specific updates
 * @return stdClass an object with the different type of areas indicating if they were updated or not
 * @since Moodle 3.2
 */
function biblioclubrubook_check_updates_since(cm_info $cm, $from, $filter = []) {
    $updates = course_check_module_updates_since($cm, $from, ['content'], $filter);
    return $updates;
}
