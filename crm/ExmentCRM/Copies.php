<?php

namespace App\Plugins\ExmentCRM;

/**
 * "New quote" and "New contract" on the page of a deal open Exment's screen to make one with
 * the deal, its customer (and for a contract its name and amount) already in it.
 *
 * Exment 7.3 makes a new record from a record of another table with a copy setting (Admin
 * setting → table → copy) turned on for the new-record form ("use_on_create"): the address
 * data/<table>/create?copy_from=<the setting>&copy_from_id=<the record> opens the form with the
 * values copied, and nothing is saved until the person saves. The setup makes two such settings,
 * deal → quote and deal → contract (once; an administrator may change or remove them later).
 * They also give the buttons of Exment's own screens: on a deal, and on the new-record form.
 *
 * Plain PHP here (the definitions and the address); CopiesData makes the settings.
 */
class Copies
{
    const KINDS = ['quote', 'contract'];

    /** A column of the deal ([type, name]) → a column of the new record. type: column or system. */
    public static function definitions(): array
    {
        return [
            'quote' => [
                'to' => Crm::T_QUOTE,
                'columns' => [
                    [['system', 'id'], 'deal'],
                    [['column', 'customer'], 'customer'],
                    [['column', 'deal_name'], 'quote_title'],
                ],
            ],
            'contract' => [
                'to' => Crm::T_CONTRACT,
                'columns' => [
                    [['system', 'id'], 'deal'],
                    [['column', 'customer'], 'customer'],
                    [['column', 'deal_name'], 'contract_name'],
                    [['column', 'expected_amount'], 'amount'],
                ],
            ],
        ];
    }

    /** The suuid of the setting of a kind: the same on every site, so the setup finds its own. */
    public static function suuid(string $kind): string
    {
        return substr(sha1('exment_crm:copy:deal:' . $kind), 0, 20);
    }

    /**
     * The query of Exment's new-record form that starts from the deal.
     *
     * @return array{copy_from: string, copy_from_id: string}
     */
    public static function query(string $kind, $dealId): array
    {
        return ['copy_from' => static::suuid($kind), 'copy_from_id' => strval($dealId)];
    }
}
