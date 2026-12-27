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

use core\context\system;
use moodleform;
use paygw_transfer\local\utils\form;

defined('MOODLE_INTERNAL') || die();
require_once("{$CFG->libdir}/formslib.php");

/**
 * The form to accept or refuse a transfer request. The custom data must have the claim.
 *
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class review extends moodleform {
    /**
     * Form definition.
     * @return void
     */
    protected function definition() {
        $mform = $this->_form;
        $claim = $this->_customdata['claim'];

        $mform->addElement('hidden', 'id', $claim->id);
        $mform->setType('id', PARAM_INT);
        $mform->setConstant('id', $claim->id);

        if ($claim->messageid) {
            $mform->addElement(
                'static',
                'reserved',
                get_string('message', 'paygw_transfer'),
                get_string('messagereserved', 'paygw_transfer', $claim->messageid)
            );
        } else {
            // The search needs to see the messages.
            if (has_capability('paygw/transfer:viewsms', system::instance())) {
                form::get_search_element($mform);
                $mform->setType('messageid', PARAM_INT);
            }
            $mform->addElement('advcheckbox', 'confirmreceived', '', get_string('confirmreceived', 'paygw_transfer'));
        }

        $attributes = ['size' => 60, 'maxlength' => 255];
        $mform->addElement('text', 'refusereason', get_string('refusereason', 'paygw_transfer'), $attributes);
        $mform->setType('refusereason', PARAM_TEXT);

        $buttons = [
            $mform->createElement('submit', 'accept', get_string('acceptclaim', 'paygw_transfer')),
            $mform->createElement('submit', 'refuse', get_string('refuseclaim', 'paygw_transfer')),
            $mform->createElement('cancel'),
        ];
        $mform->addGroup($buttons, 'buttonar', '', ' ', false);
        $mform->closeHeaderBefore('buttonar');
    }

    /**
     * The required fields depend on the pressed button.
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $claim = $this->_customdata['claim'];

        if (!empty($data['refuse'])) {
            $reason = trim($data['refusereason'] ?? '');
            if ($reason === '') {
                $errors['refusereason'] = get_string('refusereasonrequired', 'paygw_transfer');
            } else if (\core_text::strlen($reason) > 255) {
                $errors['refusereason'] = get_string('refusereasontoolong', 'paygw_transfer');
            }
        } else {
            // The Enter key in the reason field presses Accept, which pays.
            if (trim($data['refusereason'] ?? '') !== '') {
                $errors['refusereason'] = get_string('acceptwithreason', 'paygw_transfer');
            }
            if (!$claim->messageid && empty($data['messageid']) && empty($data['confirmreceived'])) {
                $errors['confirmreceived'] = get_string('confirmreceivedrequired', 'paygw_transfer');
            }
        }

        return $errors;
    }
}
