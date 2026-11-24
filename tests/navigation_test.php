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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace mod_biblioclubrubook;

/**
 * Course navigation and exported resources retain a safe, authenticated entry point.
 *
 * @package mod_biblioclubrubook
 * @copyright 2026 Pavel Lobanov
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class navigation_test extends \advanced_testcase {
    /** @var \stdClass Synthetic course. */
    private $course;
    /** @var \stdClass Synthetic Biblioclub activity. */
    private $activity;

    protected function setUp(): void {
        global $CFG, $PAGE;
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        require_once($CFG->dirroot . '/mod/biblioclubrubook/lib.php');
        $CFG->curlsecurityblockedhosts = 'biblioclub.ru';
        $PAGE->set_context(\context_system::instance());
        $PAGE->set_url('/course/view.php');
        $this->course = $this->getDataGenerator()->create_course();
        $this->activity = $this->getDataGenerator()->create_module('biblioclubrubook', [
            'course' => $this->course->id,
        ]);
    }

    /**
     * Cached course metadata must not contain executable inline event handlers.
     */
    public function test_course_metadata_has_no_inline_click_handler(): void {
        $cm = get_coursemodule_from_id('biblioclubrubook', $this->activity->cmid);
        $info = biblioclubrubook_get_coursemodule_info($cm);
        $this->assertEmpty($info->onclick);
        $this->assertStringNotContainsString('window.open', $info->content);
    }

    /**
     * Moodle activity duplication preserves the saved cover preference.
     */
    public function test_activity_duplication_preserves_showcover(): void {
        global $DB;
        $DB->set_field('biblioclubrubook', 'showcover', 1, ['id' => $this->activity->id]);
        $copy = \core_courseformat\formatactions::cm($this->course->id)->duplicate($this->activity->cmid);
        $this->assertNotNull($copy);
        $this->assertSame(1, (int) $DB->get_field('biblioclubrubook', 'showcover', ['id' => $copy->instance], MUST_EXIST));
    }

    /**
     * The real Moodle view callback registers the course-link AMD module.
     */
    public function test_course_view_initialises_navigation_module(): void {
        global $PAGE;
        $cm = get_fast_modinfo($this->course)->get_cm($this->activity->cmid);
        $content = $cm->content;
        $this->assertIsString($content);
        $code = $PAGE->requires->get_end_code();
        $this->assertStringContainsString('mod_biblioclubrubook/course_links', $code);
        $this->assertStringContainsString('view.php?id=' . $cm->id, $code);
    }

    /**
     * The actual book index renders native links and initialises the same AMD behaviour.
     */
    public function test_index_renders_native_book_links(): void {
        global $CFG, $PAGE, $OUTPUT, $DB;
        $previousdir = getcwd();
        $request = [$_GET, $_POST];
        $_GET = ['id' => $this->course->id];
        $_POST = [];
        ob_start();
        try {
            chdir(dirname(__DIR__));
            include(dirname(__DIR__) . '/index.php');
            $html = ob_get_contents();
        } finally {
            ob_end_clean();
            chdir($previousdir);
            [$_GET, $_POST] = $request;
        }
        $dom = new \DOMDocument();
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);
        $links = $xpath->query('//a[contains(@href, "/mod/biblioclubrubook/view.php?id=")]');
        $this->assertSame(1, $links->length);
        $this->assertFalse($links->item(0)->hasAttribute('onclick'));
        $this->assertStringContainsString(
            'mod_biblioclubrubook/course_links',
            $html . $PAGE->requires->get_end_code()
        );
    }

    /**
     * Exports point to this book's module view, without stale block parameters or signed data.
     */
    public function test_export_contains_a_module_permalink(): void {
        $cm = get_coursemodule_from_id('biblioclubrubook', $this->activity->cmid);
        $files = biblioclubrubook_export_contents($cm, 'https://example.invalid/webservice/pluginfile.php');
        $this->assertCount(1, $files);
        $url = new \moodle_url('/mod/biblioclubrubook/view.php', ['id' => $cm->id]);
        $this->assertSame($url->out(false), $files[0]['fileurl']);
        $this->assertSame('url', $files[0]['type']);
        $this->assertStringNotContainsString('sign=', $files[0]['fileurl']);
    }

    /**
     * Hidden course activities do not initialise navigation for a user without access.
     */
    public function test_hidden_activity_does_not_initialise_navigation(): void {
        global $PAGE;
        $hidden = $this->getDataGenerator()->create_module('biblioclubrubook', [
            'course' => $this->course->id, 'visible' => 0,
        ]);
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $this->course->id, 'student');
        $this->setUser($user);
        $cm = get_fast_modinfo($this->course)->get_cm($hidden->cmid);
        $content = $cm->content;
        $this->assertFalse($cm->uservisible);
        $this->assertIsString($content);
        $this->assertStringNotContainsString('mod_biblioclubrubook/course_links', $PAGE->requires->get_end_code());
    }

    /**
     * Denial of the activity's view capability also denies exported links.
     */
    public function test_export_requires_activity_view_permission(): void {
        global $DB;
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $this->course->id, 'student');
        $roleid = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        $context = \context_module::instance($this->activity->cmid);
        assign_capability('mod/biblioclubrubook:view', CAP_PROHIBIT, $roleid, $context->id);
        $this->setUser($user);
        accesslib_clear_all_caches_for_unit_testing();
        $cm = get_coursemodule_from_id('biblioclubrubook', $this->activity->cmid);
        $this->assertSame([], biblioclubrubook_export_contents($cm, 'https://example.invalid/'));
    }
}
