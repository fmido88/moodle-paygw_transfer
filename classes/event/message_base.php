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
use paygw_transfer\local\messages\message;

/**
 * The base of the events of a transfer message.
 *
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class message_base extends \core\event\base {
    #[\Override()]
    protected function init() {
        $this->data['crud'] = static::get_crud();
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = message::TABLE;
    }

    /**
     * Create, read, update or delete.
     * @return string one letter.
     */
    abstract protected static function get_crud(): string;

    /**
     * What happened to the message.
     * @return string
     */
    abstract protected function get_action_text(): string;

    /**
     * Create the event. The sender is private data, so it is not stored in the logs.
     * @param message $message
     * @return static
     */
    public static function create_from_message(message $message): static {
        $data = [
            'objectid' => $message->id,
            'context'  => system::instance(),
            'other'    => ['amount' => $message->get_amount()],
        ];
        if (!empty($message->receiverid)) {
            $data['relateduserid'] = $message->receiverid;
        }
        return static::create($data);
    }

    #[\Override()]
    public static function get_name() {
        $name = substr(strrchr(static::class, '\\'), 1);
        return get_string("event_$name", 'paygw_transfer');
    }

    #[\Override()]
    public function get_description() {
        return "The transfer message with id '$this->objectid' {$this->get_action_text()} by the user with id '$this->userid'.";
    }

    #[\Override()]
    public function get_url() {
        return new \core\url('/payment/gateway/transfer/result.php');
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
