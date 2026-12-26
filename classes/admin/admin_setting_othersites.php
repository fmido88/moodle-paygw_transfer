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

namespace paygw_transfer\admin;

use paygw_transfer\local\sync\sync;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/adminlib.php');

/**
 * The list of other sites, one in each line: the url then the token.
 *
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class admin_setting_othersites extends \admin_setting_configtextarea {
    /**
     * Validate the list before saving it.
     * @param string $data
     * @return bool|string true if valid or the error.
     */
    public function validate($data) {
        $errors = sync::parse_sites((string)$data)['errors'];
        if ($errors) {
            return get_string('othersites_invalid', 'paygw_transfer', s(implode(', ', $errors)));
        }

        // Spaces and new lines around the list are harmless.
        return parent::validate(trim((string)$data));
    }
}
