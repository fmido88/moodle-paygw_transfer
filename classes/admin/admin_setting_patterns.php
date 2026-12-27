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

use admin_setting_configtextarea;
use paygw_transfer\local\webhook\patterns;

defined('MOODLE_INTERNAL') || die();

require_once("{$CFG->libdir}/adminlib.php");

/**
 * The patterns of one type, a wrong one cannot be saved.
 *
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class admin_setting_patterns extends admin_setting_configtextarea {
    /**
     * Constructor.
     * @param string $type one of the types in patterns class.
     */
    public function __construct(
        /** @var string The type of the patterns. */
        protected string $type
    ) {
        $name = patterns::setting_name($type);
        parent::__construct(
            "paygw_transfer/$name",
            get_string($name, 'paygw_transfer'),
            get_string("{$name}_desc", 'paygw_transfer'),
            '',
            PARAM_RAW_TRIMMED,
            60,
            4
        );
    }

    #[\Override()]
    public function validate($data) {
        $valid = parent::validate($data);
        if ($valid !== true) {
            return $valid;
        }

        $errors = patterns::parse($this->type, (string)$data)['errors'];
        if ($errors) {
            $string = patterns::TYPES[$this->type] ? 'pattern_invalidgroup' : 'pattern_invalid';
            return get_string($string, 'paygw_transfer', implode(', ', $errors));
        }

        return true;
    }
}
