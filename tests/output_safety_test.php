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

use mod_biblioclubrubook\local\output_safety;

/**
 * External metadata and reader output must never become executable content.
 *
 * @package mod_biblioclubrubook
 * @copyright 2026 Pavel Lobanov
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class output_safety_test extends \advanced_testcase {
    protected function setUp(): void {
        global $CFG, $PAGE;
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $PAGE->set_context(\context_system::instance());
        require_once(dirname(__DIR__) . '/lib.php');
        require_once(dirname(__DIR__) . '/locallib.php');
        $CFG->enabletrusttext = true;
    }

    /**

     * Existing records must be escaped at display time, without requiring a database migration.

     */
    public function test_legacy_course_metadata_is_safe(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $activity = $this->getDataGenerator()->create_module('biblioclubrubook', ['course' => $course->id]);
        $DB->update_record('biblioclubrubook', (object) [
            'id' => $activity->id,
            'bookdescription' => 'A title" onload="window.__biblioclub_xss=1',
            'bookcover' => 'https://img.biblioclub.ru/sm_cover/test.png',
            'bookbiblio' => '<strong>Safe bibliography</strong><img src="x" onerror="window.__biblioclub_xss=1">',
            'showbibliography' => 1, 'bibliographyposition' => 0, 'showcover' => 1,
        ]);
        $info = biblioclubrubook_get_coursemodule_info((object) [
            'id' => $activity->cmid, 'instance' => $activity->id, 'showdescription' => false,
        ]);
        $dom = new \DOMDocument();
        @$dom->loadHTML('<html><body>' . $info->content . '</body></html>');
        $xpath = new \DOMXPath($dom);
        $this->assertSame(0, $xpath->query('//*[@onload or @onerror]')->length);
        $this->assertStringContainsString('<strong>Safe bibliography</strong>', $info->content);
    }

    /**

     * Protocol-relative legacy links are accepted, without rewriting the signed query.

     */
    public function test_valid_library_urls(): void {
        $query = '/index.php?page=book_view_strip&exttoken=unit-test.A%2BB%2FC%3D&x=1';
        foreach (['biblioclub.ru', 'reader.biblioclub.ru', 'img.biblioclub.ru', 'BIBLIOCLUB.RU:443'] as $host) {
            $this->assertSame('https://' . $host . $query, output_safety::library_url('https://' . $host . $query));
            $this->assertSame('https://' . $host . $query, output_safety::library_url('//' . $host . $query));
        }
    }

    /**

     * Deny foreign/lookalike hosts, userinfo, non-HTTPS, control characters and non-strings.

     */
    public function test_unsafe_library_urls_are_rejected(): void {
        $values = [
            null, [], 123, false, '', '/index.php?page=book',
            'javascript:alert(1)', 'data:text/html,test', 'http://biblioclub.ru/',
            'https://example.invalid/', '//example.invalid/',
            'https://biblioclub.ru.example.invalid/', 'https://notbiblioclub.ru/',
            'https://biblioclub.ru@example.invalid/', 'https://user@biblioclub.ru/',
            'https://user:pass@biblioclub.ru/', 'https://biblioclub.ru:444/',
            'https://biblioclub.ru./', 'https://-bad.biblioclub.ru/',
            'https://%62iblioclub.ru/', 'https://biblioclub.ru\\@example.invalid/',
            "https://biblioclub.ru/\r\nLocation:test", 'https://biblioclub.ru/?x=%0aevil',
            ' https://biblioclub.ru/', 'https://biblioclub.ru/a b',
        ];
        foreach ($values as $value) {
            $this->assertSame('', output_safety::library_url($value));
        }
    }

    /**

     * Attribute escaping must preserve link parameters without adding HTML/JS elements.

     */
    public function test_reader_link_is_our_own_safe_anchor(): void {
        $url = 'https://biblioclub.ru/index.php?page=book_view_strip&x=%27%3Cscript%3E&y=2';
        $xpath = $this->html_xpath(output_safety::reader_link($url));
        $links = $xpath->query('//a');
        $this->assertSame(1, $links->length);
        $this->assertSame($url, $links->item(0)->getAttribute('href'));
        $this->assertSame('noopener noreferrer', $links->item(0)->getAttribute('rel'));
        $this->assertSame(0, $xpath->query('//iframe | //script | //*[@onerror or @onclick]')->length);
        $this->assertSame('', output_safety::reader_link('https://example.invalid/'));
    }

    /**

     * The template is only a Moodle fragment, not an inline-script or remote-styles document.

     */
    public function test_reader_template_escapes_its_data(): void {
        global $OUTPUT;
        $url = 'https://biblioclub.ru/index.php?a=%27%3Cscript%3E&b=2';
        $html = $OUTPUT->render_from_template('mod_biblioclubrubook/newpage', [
            'readerurl' => $url,
            'title' => '<img src=x onerror="window.__biblioclub_xss=1">',
            'description' => '</p><script>window.__biblioclub_xss=1</script>',
            'linktext' => 'Go <script>test</script>',
        ]);
        $xpath = $this->html_xpath($html);
        $this->assertSame(0, $xpath->query('//script | //iframe | //img | //link | //style')->length);
        $this->assertSame(0, $xpath->query('//*[@style or @onerror or @onload or @onclick]')->length);
        $this->assertSame($url, $xpath->query('//a')->item(0)->getAttribute('href'));
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    /**

     * Keep useful formatting but never trust event handlers, scripts or unsafe cover URLs.

     */
    public function test_picker_publication_is_cleaned(): void {
        $publication = output_safety::publication([
            'id' => 123, 'author' => 'Author <img src=x onerror="test()">',
            'cname' => '<i>A book</i><svg onload="test()"></svg>',
            'biblio_record' => '<b>Bibliography</b>',
            'biblio' => '<strong>Bibliography</strong><script>test()</script><img src=x onerror="test()">',
            'cover' => 'javascript:test()',
        ]);
        foreach (['author', 'cname', 'biblio_record'] as $field) {
            $this->assertStringNotContainsString('<', $publication[$field]);
        }
        $this->assertSame('', $publication['cover']);
        $this->assertStringContainsString('<strong>Bibliography</strong>', $publication['biblio']);
        $xpath = $this->html_xpath($publication['biblio']);
        $this->assertSame(0, $xpath->query('//script | //svg | //*[@onerror or @onload]')->length);
    }

    /**
     * Picker results render supplied labels as plain text in Moodle's Mustache renderer.
     */
    public function test_picker_template_escapes_publication_labels(): void {
        global $OUTPUT;
        $label = '<em>Title</em> & {{literal}}';
        $html = $OUTPUT->render_from_template('mod_biblioclubrubook/book_picker_results', [
            'publications' => [['id' => 123, 'author' => $label, 'cname' => $label, 'biblio_record' => $label]],
        ]);
        $xpath = $this->html_xpath($html);
        $this->assertSame(0, $xpath->query('//em')->length);
        $this->assertSame($label, $xpath->query('//span[@class="book-cname"]')->item(0)->textContent);
    }

    /**

     * Already stored unsafe cover values are never used as image attributes.

     */
    public function test_legacy_unsafe_cover_is_omitted(): void {
        foreach (['javascript:test()', 'data:image/svg+xml,test', 'https://example.invalid/cover.png'] as $cover) {
            $html = output_safety::metadata_html((object) [
                'showcover' => true, 'bookcover' => $cover,
                'bookdescription' => 'A title', 'bookbiblio' => '<em>Bibliography</em>',
            ], \context_system::instance());
            $xpath = $this->html_xpath($html);
            $this->assertSame(0, $xpath->query('//img')->length);
            $this->assertSame(1, $xpath->query('//em')->length);
        }
    }

    /**

     * Normal Unicode, punctuation and author/title text remain readable.

     */
    public function test_plain_labels_remain_readable(): void {
        $title = 'Русский текст — O\'Reilly & Co. «Книга»';
        $this->assertSame($title, output_safety::plain_text($title));
        $this->assertSame('A & B', output_safety::plain_text('<span>A &amp; B</span>'));
        $this->assertSame('', output_safety::plain_text(['invalid' => 'record']));
    }

    /**

     * The real form cleans submitted metadata before handing it to the save callback.

     */
    public function test_activity_form_cleans_metadata(): void {
        global $CFG, $PAGE;
        $course = $this->getDataGenerator()->create_course();
        require_once($CFG->dirroot . '/course/modlib.php');
        require_once(dirname(__DIR__) . '/mod_form.php');
        $PAGE->set_course($course);
        $PAGE->set_context(\context_course::instance($course->id));
        $PAGE->set_url('/course/modedit.php');
        [, , , , $data] = prepare_new_moduleinfo_data($course, 'biblioclubrubook', 0);
        $submitted = (array)$data;
        $submitted['name'] = 'Test resource';
        $submitted['book'] = [
            'id' => 123, 'description' => '<script>test()</script>A book',
            'biblio' => '<strong>Safe</strong><img src=x onerror="test()">',
            'cover' => 'https://img.biblioclub.ru/sm_cover/test.png',
        ];
        \mod_biblioclubrubook_mod_form::mock_submit($submitted);
        $form = new \mod_biblioclubrubook_mod_form($data, 0, null, $course);
        $cleaned = $form->get_submitted_data();
        $this->assertNotFalse($cleaned);
        $this->assertStringNotContainsString('<script', $cleaned->book['description']);
        $this->assertStringNotContainsString('onerror', $cleaned->book['biblio']);
        $this->assertStringContainsString('<strong>Safe</strong>', $cleaned->book['biblio']);
    }

    /**

     * Even direct/programmatic add and update calls must not persist executable metadata.

     */
    public function test_save_callbacks_clean_metadata(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $resource = $this->getDataGenerator()->create_module('biblioclubrubook', [
            'course' => $course->id, 'page' => '',
            'book' => ['id' => 123, 'description' => '<i>A book</i>',
                'cover' => 'javascript:test()', 'biblio' => '<b>Safe</b><script>test()</script>'],
        ]);
        $stored = $DB->get_record('biblioclubrubook', ['id' => $resource->id], '*', MUST_EXIST);
        $this->assertSame('', $stored->bookcover);
        $this->assertStringNotContainsString('<', $stored->bookdescription);
        $this->assertStringNotContainsString('<script', $stored->bookbiblio);

        biblioclubrubook_update_instance((object) [
            'instance' => $resource->id, 'coursemodule' => $resource->cmid, 'page' => '',
            'book' => ['id' => 123, 'description' => '<img src=x onerror="test()">Updated title',
                'cover' => 'https://example.invalid/test.png', 'biblio' => '<em>Updated</em><svg onload="test()"></svg>'],
        ], null);
        $stored = $DB->get_record('biblioclubrubook', ['id' => $resource->id], '*', MUST_EXIST);
        $this->assertSame('', $stored->bookcover);
        $this->assertStringNotContainsString('<', $stored->bookdescription);
        $this->assertStringNotContainsString('onload', $stored->bookbiblio);
        $this->assertStringContainsString('<em>Updated</em>', $stored->bookbiblio);
    }

    /**

     * Invalid reader destinations and upstream HTML never leave the API adapter.

     */
    public function test_reader_api_validates_response(): void {
        global $CFG, $SESSION;
        require_once($CFG->libdir . '/filelib.php');
        $CFG->curlsecurityblockedhosts = 'biblioclub.ru';
        $SESSION->mod_biblioclubrubook_auth = ['b_uid' => 42, 'fingerprint' => 'test', 'useragent' => 'Test'];
        $cases = [
            [[['links' => ['url' => '//biblioclub.ru/index.php?a=1&b=2', 'view' => '<script>test()</script>']]],
                ['url' => 'https://biblioclub.ru/index.php?a=1&b=2']],
            [[['links' => ['url' => 'https://example.invalid/', 'view' => '<iframe></iframe>']]], null],
            [[['links' => ['url' => ['bad' => 'shape']]]], null],
            [[['links' => 'not-an-array']], null],
            [[['links' => ['view' => '<script>test()</script>']]], null],
        ];
        try {
            foreach ($cases as [$response, $expected]) {
                \curl::mock_response(json_encode($response));
                \curl::mock_response(json_encode([['pages' => 100]]));
                $this->assertSame($expected, ub_api::get_links('uinfo=unit-test-only', 123, ''));
            }
        } finally {
            unset($SESSION->mod_biblioclubrubook_auth);
        }
    }

    /**

     * Parse a synthetic HTML fragment without fetching or running anything.

     */
    private function html_xpath(string $html): \DOMXPath {
        $dom = new \DOMDocument();
        @$dom->loadHTML('<html><body>' . $html . '</body></html>');
        return new \DOMXPath($dom);
    }
}
