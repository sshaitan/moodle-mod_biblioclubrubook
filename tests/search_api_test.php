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
 * Course-scoped search permissions and external response contract.
 *
 * @package mod_biblioclubrubook
 * @copyright 2026 Pavel Lobanov
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(search_api::class)]
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
final class search_api_test extends \advanced_testcase {
    protected function setUp(): void {
        global $CFG, $SESSION;
        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->libdir . '/filelib.php');
        // An unmocked HTTP call must never reach the real external service.
        $CFG->curlsecurityblockedhosts = 'biblioclub.ru';
        unset($SESSION->mod_biblioclubrubook_auth);
    }

    protected function tearDown(): void {
        global $SESSION;
        unset($SESSION->mod_biblioclubrubook_auth);
        unset($_POST['sesskey']);
        parent::tearDown();
    }

    /**

     * A student may view a course, but must not use its book-authoring search.

     */
    public function test_student_cannot_search(): void {
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);
        $this->expectException(\required_capability_exception::class);
        search_api::search_books($course->id, 'test');
    }

    /**

     * Teaching in one course must not grant search access in a different course.

     */
    public function test_teacher_cannot_substitute_another_course(): void {
        $course = $this->getDataGenerator()->create_course();
        $othercourse = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->getDataGenerator()->enrol_user($teacher->id, $othercourse->id, 'student');
        $this->setUser($teacher);

        $this->expectException(\required_capability_exception::class);
        search_api::search_books($othercourse->id, 'test');
    }

    /**

     * Logged-out callers must not use authoring search.

     */
    public function test_anonymous_user_cannot_search(): void {
        $course = $this->getDataGenerator()->create_course();
        $this->setUser(null);
        $this->expectException(\require_login_exception::class);
        search_api::search_books($course->id, 'test');
    }

    /**

     * Guests must not gain authoring rights even when a course allows guest viewing.

     */
    public function test_guest_cannot_search(): void {
        $course = $this->getDataGenerator()->create_course();
        $this->setGuestUser();
        $this->expectException(\moodle_exception::class);
        search_api::search_books($course->id, 'test');
    }

    /**

     * A malformed course ID is rejected before resolving contexts or authenticating externally.

     */
    public function test_invalid_course_parameter(): void {
        $this->setAdminUser();
        $this->expectException(\invalid_parameter_exception::class);
        search_api::search_books('not-an-id', 'test');
    }

    /**

     * A missing course cannot silently fall back to system-level permissions.

     */
    public function test_zero_course_is_rejected(): void {
        $this->setAdminUser();
        $this->expectException(\invalid_parameter_exception::class);
        search_api::search_books(0, 'test');
    }

    /**

     * Negative result pages are invalid rather than an unvalidated external argument.

     */
    public function test_negative_page_is_rejected(): void {
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $this->expectException(\invalid_parameter_exception::class);
        search_api::search_books($course->id, 'test', -1);
    }

    /**

     * The actual external dispatcher enforces permissions, not just the direct PHP entry point.

     */
    public function test_dispatcher_rejects_student(): void {
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($student->id, $course->id, 'student');
        $this->setUser($student);

        $_POST['sesskey'] = sesskey();
        $response = search_api::call_external_function('mod_biblioclubrubook_search', [
            'courseid' => $course->id,
            'searchquery' => 'test',
        ], true);
        $this->assertTrue($response['error']);
        $this->assertSame('nopermissions', $response['exception']->errorcode);
    }

    /**

     * A permitted teacher receives typed publication data through Moodle's real response cleaner.

     */
    public function test_teacher_can_search_through_dispatcher(): void {
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->setUser($teacher);
        $this->mock_search_responses();

        $_POST['sesskey'] = sesskey();
        $response = search_api::call_external_function('mod_biblioclubrubook_search', [
            'courseid' => $course->id,
            'searchquery' => 'test',
        ], true);
        $this->assertFalse($response['error']);
        $result = $response['data'];
        $this->assertSame(['currentPage' => 1, 'pageCount' => 1], $result['_meta']);
        $this->assertCount(1, $result['publications']);
        $publication = $result['publications'][0];
        $this->assertSame(123, $publication['id']);
        $this->assertSame('Test publication', $publication['cname']);
        $this->assertSame('Test bibliography', $publication['biblio']);
        $this->assertSame('https://img.biblioclub.ru/sm_cover/test.png', $publication['cover']);
        $this->assertArrayNotHasKey('unexpected_field', $publication);
    }

    /**

     * Untrusted upstream markup is cleaned before the real AJAX response reaches the picker.

     */
    public function test_dispatcher_cleans_external_metadata(): void {
        $course = $this->getDataGenerator()->create_course();
        $this->setAdminUser();
        $this->mock_search_responses([
            'name' => 'A book<img src=x onerror="test()">',
            'author' => '<svg onload="test()"></svg>Author',
        ], '<strong>Bibliography</strong><img src=x onerror="test()"><script>test()</script>');
        $_POST['sesskey'] = sesskey();
        $response = search_api::call_external_function('mod_biblioclubrubook_search', [
            'courseid' => $course->id, 'searchquery' => 'test',
        ], true);
        $this->assertFalse($response['error']);
        $publication = $response['data']['publications'][0];
        foreach (['author', 'cname', 'biblio_record'] as $field) {
            $this->assertStringNotContainsString('<', $publication[$field]);
        }
        $this->assertStringNotContainsString('onerror', $publication['biblio']);
        $this->assertStringNotContainsString('<script', $publication['biblio']);
        $this->assertStringContainsString('<strong>Bibliography</strong>', $publication['biblio']);
    }

    /**

     * Wrongly typed upstream fields must not bypass the declared response schema.

     */
    public function test_invalid_response_is_rejected(): void {
        $this->expectException(\invalid_response_exception::class);
        search_api::clean_returnvalue(search_api::search_books_returns(), [
            'publications' => [['id' => 'not-a-number']],
            '_meta' => ['currentPage' => 1, 'pageCount' => 1],
        ]);
    }

    /**

     * Clients must explicitly supply a course, including when using an old cached frontend.

     */
    public function test_course_parameter_is_required(): void {
        $this->expectException(\invalid_parameter_exception::class);
        search_api::validate_parameters(search_api::search_books_parameters(), ['searchquery' => 'test']);
    }

    /**

     * The declaration advertises the same capability enforced inside the function.

     */
    public function test_service_declares_capability(): void {
        $functions = [];
        require(dirname(__DIR__) . '/db/services.php');
        $this->assertSame(
            'mod/biblioclubrubook:addinstance',
            $functions['mod_biblioclubrubook_search']['capabilities']
        );
    }

    /**

     * The real add-activity form passes its course ID to the picker initialiser.

     */
    public function test_activity_form_initialises_course_scoped_picker(): void {
        global $CFG, $PAGE;
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once(dirname(__DIR__) . '/mod_form.php');
        $PAGE->set_course($course);
        $PAGE->set_context(\context_course::instance($course->id));
        $PAGE->set_url('/course/modedit.php');
        [, , , , $data] = prepare_new_moduleinfo_data($course, 'biblioclubrubook', 0);

        $form = new \mod_biblioclubrubook_mod_form($data, 0, null, $course);
        $form->set_data($data);
        $this->assertStringContainsString('id_book_select', $form->render());
        $this->assertStringContainsString(
            "require(['mod_biblioclubrubook/book_picker'], function(amd) {amd.init(" . json_encode($course->id) . ');',
            $PAGE->requires->get_end_code()
        );
    }

    /**

     * Supply synthetic responses only; the curl mock queue is consumed in reverse order.

     */
    private function mock_search_responses(array $overrides = [], string $bibliography = 'Test bibliography'): void {
        global $SESSION;
        $SESSION->mod_biblioclubrubook_auth = [
            'expires' => (new \DateTime('+1 hour', new \DateTimeZone('Europe/Moscow')))->format('Y-m-d H:i:s'),
            'cookie' => 'uinfo=unit-test-only',
            'fingerprint' => 'unit-test-only',
            'useragent' => 'Unit test',
            'b_uid' => 42,
        ];
        \curl::mock_response(json_encode([123 => $bibliography]));
        \curl::mock_response(json_encode([array_merge([
            'id' => '123', 'name' => 'Test publication', 'author' => 'Test author',
            'pic' => 'test.png', 'unexpected_field' => 'must not reach the frontend',
        ], $overrides)]));
        \curl::mock_response(json_encode([123 => 1]));
        \curl::mock_response(json_encode(['info' => ['total_found' => 1], 'ids' => [123]]));
    }
}
