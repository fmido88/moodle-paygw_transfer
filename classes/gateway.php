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

namespace paygw_transfer;

/**
 * The gateway class for Pay with transfer payment gateway
 *
 * @package    paygw_transfer
 * @copyright  2025 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class gateway extends \core_payment\gateway {

    /**
     * Configuration form for the gateway instance
     *
     * @param \core_payment\form\account_gateway $form
     */
    public static function add_configuration_to_gateway_form(\core_payment\form\account_gateway $form): void {
        $mform = $form->get_mform();
        foreach (['walletnumbers', 'instapayaddresses'] as $name) {
            $mform->addElement('textarea', $name, get_string("{$name}_config", 'paygw_transfer'), ['rows' => 3, 'cols' => 50]);
            $mform->setType($name, PARAM_TEXT);
            $mform->addHelpButton($name, "account_$name", 'paygw_transfer');
        }

        $accountid = $form->get_gateway_persistent()->get('accountid');
        $mform->addElement('static', 'transferaccountid', get_string('accountid', 'paygw_transfer'),
                           get_string('accountid_desc', 'paygw_transfer', $accountid));
    }

    /**
     * Returns the list of currencies that the payment gateway supports.
     *
     * @return string[] An array of the currency codes in the three-character ISO-4217 format
     */
    public static function get_supported_currencies(): array {
        return ['EGP'];
    }

    /**
     * Validates the gateway configuration form.
     *
     * @param \core_payment\form\account_gateway $form
     * @param \stdClass $data
     * @param array $files
     * @param array $errors form errors (passed by reference)
     */
    public static function validate_gateway_form(\core_payment\form\account_gateway $form,
                                                 \stdClass $data, array $files, array &$errors): void {
    }
}
