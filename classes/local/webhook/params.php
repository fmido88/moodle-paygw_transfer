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

namespace paygw_transfer\local\webhook;

use core\exception\moodle_exception;

/**
 * The data sent to the webhook, as form fields or as JSON in the request body.
 *
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class params {
    /**
     * The cleaned data.
     * @var array
     */
    protected array $postdata;

    /**
     * The request body used in unit tests.
     * @var string
     */
    protected static string $phpinput = '';

    /**
     * Get the request body.
     * @return string
     */
    protected function get_php_input(): string {
        if (PHPUNIT_TEST) {
            return static::$phpinput;
        }
        return (string)@file_get_contents('php://input');
    }

    /**
     * Set the request body, in unit tests only.
     * @param string $input
     */
    public static function set_php_input(string $input): void {
        if (!PHPUNIT_TEST) {
            throw new moodle_exception("Cannot set php://input outside testing");
        }
        static::$phpinput = $input;
    }

    /**
     * Clear the request body, in unit tests only.
     */
    public static function reset_php_input(): void {
        self::set_php_input('');
    }

    /**
     * Get the submitted data. Only text and numbers are kept, the plugin does not use nested values.
     * @return array
     */
    protected function get_post_data(): array {
        if (isset($this->postdata)) {
            return $this->postdata;
        }

        $data = $_POST ?: json_decode($this->get_php_input(), true);

        $this->postdata = [];
        foreach (is_array($data) ? $data : [] as $key => $value) {
            if (is_string($value) || is_int($value) || is_float($value)) {
                $this->postdata[$key] = clean_param((string)$value, PARAM_TEXT);
            }
        }

        return $this->postdata;
    }

    /**
     * Get the text of the forwarded message.
     * @throws moodle_exception if missing
     * @return string
     */
    public function get_message(): string {
        $data = $this->get_post_data();
        $message = trim($data['message'] ?? $data['msg'] ?? '');
        if ($message === '') {
            throw new moodle_exception('missingparam', '', '', "'message' or 'msg'");
        }
        return $message;
    }

    /**
     * Get the time at which the message is sent. The forwarder may send a date, or a timestamp in seconds or milliseconds.
     * @return int|null null if it is missing or cannot be right.
     */
    public function get_time_sent(): ?int {
        $data = $this->get_post_data();
        $value = trim($data['time'] ?? $data['timesent'] ?? $data['sentStamp'] ?? '');

        if (preg_match('/^\d{13}$/', $value)) {
            $time = intdiv((int)$value, 1000);
        } else if (preg_match('/^\d{10}$/', $value)) {
            $time = (int)$value;
        } else {
            $time = $value === '' ? 0 : (int)strtotime($value);
        }

        // The clock of the phone may be a little ahead. A very old time is more likely a wrong format.
        $now = time();
        if ($time > $now + 5 * MINSECS || $time < $now - 30 * DAYSECS) {
            return null;
        }

        return min($time, $now);
    }

    /**
     * Get the payment account that this message belongs to.
     * @return int|null null if it is not sent, ACCOUNT_UNKNOWN if it is not a number.
     */
    public function get_accountid(): ?int {
        $value = trim($this->get_post_data()['accountid'] ?? '');
        if ($value === '') {
            return null;
        }

        return preg_match('/^[1-9]\d{0,9}$/', $value) ? (int)$value : webhook::ACCOUNT_UNKNOWN;
    }

    /**
     * Get the secret key.
     * @return string|null
     */
    public function get_secret(): ?string {
        return $this->get_post_data()['secret'] ?? null;
    }
}
