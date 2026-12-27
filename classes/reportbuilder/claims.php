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

namespace paygw_transfer\reportbuilder;

use core\lang_string;
use core\output\pix_icon;
use core\url;
use core_reportbuilder\local\report\action;
use core_reportbuilder\system_report;
use paygw_transfer\local\claims\claim;
use paygw_transfer\reportbuilder\local\entities\claim as claim_entity;

/**
 * The report of the transfer requests.
 *
 * With the parameter "all" every request is shown, else only those under review.
 *
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class claims extends system_report {
    #[\Override()]
    protected function can_view(): bool {
        return has_capability('paygw/transfer:markdone', $this->get_context());
    }

    #[\Override()]
    protected function initialise(): void {
        $claimentity = new claim_entity();
        $alias = $claimentity->get_table_alias(claim::TABLE);
        $this->set_main_table(claim::TABLE, $alias);
        $this->add_base_fields("{$alias}.id");
        $this->add_entity($claimentity);
        $claimname = $claimentity->get_entity_name();

        $userentity = new \core_reportbuilder\local\entities\user();
        $useralias = $userentity->get_table_alias('user');
        $username = $userentity->get_entity_name();
        $this->add_entity($userentity->add_join("LEFT JOIN {user} {$useralias} ON {$useralias}.id = {$alias}.userid"));

        $all = $this->get_parameter('all', false, PARAM_BOOL);
        if (!$all) {
            $this->add_base_condition_simple("{$alias}.status", claim::REVIEW);
        }

        $this->add_column_from_entity("{$username}:fullnamewithlink");
        $this->add_columns_from_entity($claimname);
        $this->set_initial_sort_column("{$claimname}:timecreated", SORT_DESC);

        $this->add_filter_from_entity("{$username}:userselect");
        $this->add_filters_from_entity($claimname, [], $all ? [] : ['status']);

        $this->add_action(new action(
            new url('/payment/gateway/transfer/review.php', ['id' => ':id']),
            new pix_icon('i/preview', ''),
            [],
            false,
            new lang_string('reviewclaim', 'paygw_transfer')
        ));
    }
}
