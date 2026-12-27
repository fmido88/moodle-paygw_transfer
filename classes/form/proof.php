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

namespace paygw_transfer\form;

use core\context\user;
use moodleform;

defined('MOODLE_INTERNAL') || die();
require_once("{$CFG->libdir}/formslib.php");

/**
 * The form to upload a screenshot of a transfer.
 *
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class proof extends moodleform {
    /**
     * The options of the file manager.
     * @return array
     */
    public static function get_file_options(): array {
        return [
            'maxfiles'       => 1,
            'subdirs'        => 0,
            'maxbytes'       => 5 * 1024 * 1024,
            'accepted_types' => ['.jpg', '.jpeg', '.png', '.webp'],
            'return_types'   => FILE_INTERNAL,
        ];
    }

    /**
     * Form definition.
     * @return void
     */
    protected function definition() {
        $mform = $this->_form;

        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);

        $mform->addElement('static', 'instructions', '', get_string('proofinstructions', 'paygw_transfer'));
        $mform->addElement('filemanager', 'proof', get_string('proof', 'paygw_transfer'), null, self::get_file_options());
        $mform->addRule('proof', null, 'required');

        $this->add_action_buttons();
    }

    /**
     * A file manager is never empty for the form rules, and the draft area may be filled without it.
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        global $USER;
        $errors = parent::validation($data, $files);

        $drafts = get_file_storage()->get_area_files(
            user::instance($USER->id)->id,
            'user',
            'draft',
            (int)($data['proof'] ?? 0),
            'id',
            false
        );

        if (\count($drafts) !== 1) {
            $errors['proof'] = get_string('proofrequired', 'paygw_transfer');
        } else {
            $file = reset($drafts);
            $extension = '.' . \core_text::strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION));
            $options = self::get_file_options();
            if (
                !\in_array($extension, $options['accepted_types'], true)
                || $file->get_filesize() > $options['maxbytes']
                || !$file->is_valid_image()
            ) {
                $errors['proof'] = get_string('proofinvalid', 'paygw_transfer');
            }
        }

        return $errors;
    }
}
