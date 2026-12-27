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

/**
 * The patterns added by the administrator to read new formats of the messages.
 *
 * They are tried before the built-in ones of the webhook class, which are always kept.
 *
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class patterns {
    /** The transferred amount. */
    public const AMOUNT = 'amount';

    /** The mobile number of the sender. */
    public const WALLET = 'wallet';

    /** The InstaPay address of the sender. */
    public const INSTAPAY = 'instapay';

    /** The operation number. */
    public const REFERENCE = 'reference';

    /** The remaining balance to be removed. */
    public const BALANCE = 'balance';

    /** The messages that are not about received money. */
    public const IGNORE = 'ignore';

    /** All types of patterns, and whether the value is taken from the first group. */
    public const TYPES = [
        self::AMOUNT    => true,
        self::WALLET    => true,
        self::INSTAPAY  => true,
        self::REFERENCE => true,
        self::BALANCE   => false,
        self::IGNORE    => false,
    ];

    /**
     * Get the name of the setting of a type.
     * @param string $type
     * @return string
     */
    public static function setting_name(string $type): string {
        return "pattern_$type";
    }

    /**
     * Parse the patterns, one in each line.
     * A line is a full pattern such as /from (\d+)/i or only its content, which is case insensitive.
     * @param string $type
     * @param string $text
     * @return array{patterns: string[], errors: int[]} the valid patterns and the numbers of the wrong lines.
     */
    public static function parse(string $type, string $text): array {
        $patterns = $errors = [];
        // Not \R, which breaks the Arabic letters that have the byte 0x85 such as Meem.
        foreach (preg_split('/\r\n|\r|\n/', $text) as $index => $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            if (preg_match('~^/.*/([imsuxU]*)$~su', $line, $matches)) {
                $pattern = $line . (str_contains($matches[1], 'u') ? '' : 'u');
            } else {
                $pattern = '/' . preg_replace('~(?<!\\\\)((?:\\\\\\\\)*)/~', '$1\/', $line) . '/iu';
            }

            if (self::is_valid($pattern, self::TYPES[$type])) {
                $patterns[] = $pattern;
            } else {
                $errors[] = $index + 1;
            }
        }

        return ['patterns' => $patterns, 'errors' => $errors];
    }

    /**
     * Get the patterns saved by the administrator.
     * @param string $type
     * @return string[]
     */
    public static function get(string $type): array {
        return self::parse($type, (string)get_config('paygw_transfer', self::setting_name($type)))['patterns'];
    }

    /**
     * Check a pattern.
     * @param string $pattern
     * @param bool $needsgroup
     * @return bool
     */
    private static function is_valid(string $pattern, bool $needsgroup): bool {
        // A pattern that matches an empty text matches every message.
        if (@preg_match($pattern, '') !== 0) {
            return false;
        }

        if (!$needsgroup) {
            return true;
        }

        // Adding an empty alternative makes it match, so the groups are counted.
        $end = strrpos($pattern, '/');
        $test = substr($pattern, 0, $end) . "\n|" . substr($pattern, $end);
        return @preg_match($test, '', $matches, PREG_UNMATCHED_AS_NULL) === 1 && \count($matches) > 1;
    }
}
