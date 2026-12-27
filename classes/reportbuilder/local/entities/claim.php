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

namespace paygw_transfer\reportbuilder\local\entities;

use core\context\system;
use core\lang_string;
use core_reportbuilder\local\filters\date;
use core_reportbuilder\local\filters\number;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\filters\text;
use core_reportbuilder\local\helpers\database;
use core_reportbuilder\local\helpers\format;
use core_reportbuilder\local\report\column;
use core_reportbuilder\local\report\filter;
use paygw_transfer\local\claims\claim as transfer_claim;
use stdClass;

/**
 * The transfer request entity.
 *
 * @package    paygw_transfer
 * @copyright  2026 Mohammad Farouk <phun.for.physics@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class claim extends \core_reportbuilder\local\entities\base {
    #[\Override()]
    protected function get_default_entity_title(): lang_string {
        return new lang_string('claims', 'paygw_transfer');
    }

    #[\Override()]
    protected function get_default_tables(): array {
        return [transfer_claim::TABLE];
    }

    #[\Override()]
    public function initialise(): self {
        $alias = $this->get_table_alias(transfer_claim::TABLE);

        $this->add_column(
            $this->make_column('amount', 'amount', column::TYPE_FLOAT)
                ->add_callback(fn($value): string => $value === null ? '' : format_float((float)$value, 2))
        );
        $this->add_column(
            $this->make_column('sender', 'sender', column::TYPE_TEXT)
                ->add_callback(fn($value): string => s((string)$value))
        );
        $this->add_column(
            $this->make_column('day', 'transferday', column::TYPE_TIMESTAMP)
                ->add_callback([format::class, 'userdate'], get_string('strftimedate', 'langconfig'))
        );
        $this->add_column(
            $this->make_column('status', 'status', column::TYPE_TEXT)
                ->add_callback(fn($value): string => (string)$value === ''
                    ? '' : get_string("claimstatus_$value", 'paygw_transfer'))
        );
        // It is a code while the request waits for a review, and a text after it is refused.
        $this->add_column(
            $this->make_column('reason', 'claimreason', column::TYPE_TEXT)
                ->add_field("{$alias}.status")
                ->add_callback(function ($value, stdClass $row): string {
                    if ((string)$value === '') {
                        return '';
                    }
                    if ($row->status === transfer_claim::REVIEW && \in_array($value, transfer_claim::REASONS, true)) {
                        return get_string("claimreason_$value", 'paygw_transfer');
                    }
                    return s($value);
                })
        );

        [$sql, $params] = $this->has_proof_sql();
        $this->add_column(
            (new column('hasproof', new lang_string('proof', 'paygw_transfer'), $this->get_entity_name()))
                ->add_joins($this->get_joins())
                ->add_field($sql, 'hasproof', $params)
                ->set_type(column::TYPE_BOOLEAN)
                ->set_is_sortable(true)
                ->add_callback([format::class, 'boolean_as_text'])
        );

        foreach (['timecreated', 'timemodified'] as $field) {
            $this->add_column(
                $this->make_column($field, $field, column::TYPE_TIMESTAMP)
                    ->add_callback([format::class, 'userdate'])
            );
        }

        $statuses = [];
        foreach (transfer_claim::STATUSES as $status) {
            $statuses[$status] = new lang_string("claimstatus_$status", 'paygw_transfer');
        }
        $this->add_filter($this->make_filter(select::class, 'status', 'status')->set_options($statuses));
        $this->add_filter($this->make_filter(text::class, 'sender', 'sender'));
        $this->add_filter($this->make_filter(number::class, 'amount', 'amount'));
        $this->add_filter($this->make_filter(date::class, 'day', 'transferday'));
        $this->add_filter($this->make_filter(date::class, 'timecreated', 'timecreated'));

        return $this;
    }

    /**
     * Get the SQL that tells if a request has a screenshot.
     * @return array{0: string, 1: array}
     */
    protected function has_proof_sql(): array {
        $alias = $this->get_table_alias(transfer_claim::TABLE);
        $context = database::generate_param_name();
        $component = database::generate_param_name();
        $area = database::generate_param_name();
        $directory = database::generate_param_name();
        $files = database::generate_alias();

        $sql = "CASE WHEN EXISTS (SELECT 1
                                    FROM {files} {$files}
                                   WHERE {$files}.contextid = :{$context}
                                     AND {$files}.component = :{$component}
                                     AND {$files}.filearea = :{$area}
                                     AND {$files}.itemid = {$alias}.id
                                     AND {$files}.filename <> :{$directory})
                     THEN 1 ELSE 0 END";

        return [$sql, [
            $context => system::instance()->id,
            $component => 'paygw_transfer',
            $area => transfer_claim::FILEAREA,
            $directory => '.',
        ]];
    }

    /**
     * Generate a column of a field.
     * @param string $field
     * @param string $identifier the string of the title.
     * @param int $type
     * @return column
     */
    private function make_column(string $field, string $identifier, int $type): column {
        $alias = $this->get_table_alias(transfer_claim::TABLE);

        return (new column($field, new lang_string($identifier, 'paygw_transfer'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->add_field("{$alias}.{$field}")
            ->set_type($type)
            ->set_is_sortable(true);
    }

    /**
     * Generate a filter of a field.
     * @param string $class
     * @param string $field
     * @param string $identifier the string of the title.
     * @return filter
     */
    private function make_filter(string $class, string $field, string $identifier): filter {
        $alias = $this->get_table_alias(transfer_claim::TABLE);

        return (new filter(
            $class,
            $field,
            new lang_string($identifier, 'paygw_transfer'),
            $this->get_entity_name(),
            "{$alias}.{$field}"
        ))->add_joins($this->get_joins());
    }
}
