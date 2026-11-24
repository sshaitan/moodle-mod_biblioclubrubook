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

/**
 * Create local course resources with synthetic metadata and no external requests.
 *
 * @package mod_biblioclubrubook
 * @copyright 2026 Pavel Lobanov
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_biblioclubrubook_generator extends testing_module_generator {
    /**
     * Supply metadata normally selected by the book picker.
     *
     * @param array|object|null $record Resource properties.
     * @param array|null $options Course module options.
     * @return object Created resource.
     */
    public function create_instance($record = null, ?array $options = null) {
        $record = (array)$record;
        $record += [
            'book' => ['id' => 123, 'description' => 'Synthetic test publication', 'cover' => '', 'biblio' => 'Test bibliography'],
            'page' => '',
        ];
        return parent::create_instance($record, $options);
    }
}
