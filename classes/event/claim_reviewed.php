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

namespace paygw_transfer\event;

use core\context\system;
use paygw_transfer\local\claims\claim;

/**
 * A member of the staff accepted or refused a claim.
 *
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class claim_reviewed extends \core\event\base {
    #[\Override()]
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = claim::TABLE;
    }

    /**
     * Create the event.
     * @param claim $claim
     * @return self
     */
    public static function create_from_claim(claim $claim): self {
        return self::create([
            'objectid'      => $claim->id,
            'context'       => system::instance(),
            'relateduserid' => $claim->userid,
            'other'         => ['status' => $claim->status, 'messageid' => (int)$claim->messageid],
        ]);
    }

    #[\Override()]
    public static function get_name() {
        return get_string('event_claim_reviewed', 'paygw_transfer');
    }

    #[\Override()]
    public function get_description() {
        return "The user with id '$this->userid' reviewed the claim with id '$this->objectid' of the user with id "
            . "'$this->relateduserid', its status is '{$this->other['status']}'.";
    }

    #[\Override()]
    public function get_url() {
        return new \core\url('/payment/gateway/transfer/review.php', ['id' => $this->objectid]);
    }

    #[\Override()]
    public static function get_objectid_mapping() {
        return self::NOT_MAPPED;
    }

    #[\Override()]
    public static function get_other_mapping() {
        return false;
    }
}
