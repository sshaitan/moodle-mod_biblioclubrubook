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

namespace mod_biblioclubrubook\local;

/**
 * Treat external metadata and reader destinations as untrusted input.
 *
 * @package mod_biblioclubrubook
 * @copyright 2026 Pavel Lobanov
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class output_safety {
    /**
     * Accept HTTPS Biblioclub URLs only, preserving signed query bytes unchanged.
     *
     * @param mixed $value External URL, including legacy protocol-relative URLs.
     * @return string Validated absolute URL, or an empty string on failure.
     */
    public static function library_url($value): string {
        if (
            !is_string($value) || $value === '' || strpos($value, '\\') !== false
                || preg_match('/[\x00-\x20\x7f]/', $value)
                || preg_match('/%(?:0[0-9a-f]|1[0-9a-f]|7f|5c)/i', $value)
        ) {
            return '';
        }
        $url = strpos($value, '//') === 0 ? 'https:' . $value : $value;
        $parts = parse_url($url);
        if (
            !is_array($parts) || empty($parts['scheme']) || strtolower($parts['scheme']) !== 'https'
                || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
                || (isset($parts['port']) && $parts['port'] !== 443)
        ) {
            return '';
        }
        // Check complete domain labels, not just a substring or suffix.
        if (!preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*biblioclub\.ru\z/i', $parts['host'])) {
            return '';
        }
        return clean_param($url, PARAM_URL) === $url ? $url : '';
    }

    /**
     * Convert external HTML to display text, not executable markup.
     *
     * @param mixed $value External title, author or description.
     * @return string Plain text for escaped attributes and template variables.
     */
    public static function plain_text($value): string {
        return is_scalar($value) ? trim(html_to_text((string)$value, 0, false)) : '';
    }

    /**
     * Normalise picker metadata before returning it to the browser.
     *
     * @param array $publication External publication record.
     * @return array Plain picker labels and cleaned saved bibliography.
     */
    public static function publication(array $publication): array {
        foreach (['author', 'cname', 'biblio_record'] as $field) {
            $publication[$field] = self::plain_text($publication[$field] ?? '');
        }
        $publication['cover'] = self::library_url($publication['cover'] ?? '');
        $bibliography = $publication['biblio'] ?? '';
        $publication['biblio'] = is_scalar($bibliography) ? clean_param((string)$bibliography, PARAM_CLEANHTML) : '';
        return $publication;
    }

    /**
     * Render saved metadata safely, including old records and restored backups.
     *
     * @param object $book Stored course resource.
     * @param \context $context Activity context for formatting.
     * @return string HTML with escaped attributes and cleaned bibliography.
     */
    public static function metadata_html($book, \context $context): string {
        $bibliography = format_text($book->bookbiblio ?? '', FORMAT_HTML, [
            'trusted' => false, 'noclean' => false, 'filter' => false, 'para' => false, 'context' => $context,
        ]);
        $cover = self::library_url($book->bookcover ?? '');
        if (!empty($book->showcover) && $cover !== '') {
            $image = \html_writer::empty_tag('img', [
                'src' => $cover,
                'alt' => self::plain_text($book->bookdescription ?? ''),
            ]);
            return \html_writer::div(
                \html_writer::div($image) . \html_writer::div($bibliography),
                'mod_biblioclubrubook_book_metadata'
            );
        }
        return \html_writer::div($bibliography, 'mod_biblioclubrubook_book_metadata');
    }

    /**
     * Build our own anchor instead of trusting an API HTML fragment.
     *
     * @param mixed $value Raw reader URL.
     * @return string Safe manual link, or empty on invalid input.
     */
    public static function reader_link($value): string {
        global $OUTPUT;
        $url = self::library_url($value);
        if ($url === '') {
            return '';
        }
        return $OUTPUT->render_from_template('mod_biblioclubrubook/reader_link', [
            'readerurl' => $url,
            'linktext' => get_string('clicktoopen', 'mod_biblioclubrubook'),
        ]);
    }
}
