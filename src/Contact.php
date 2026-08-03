<?php

namespace GlpiPlugin\Digisac;

use CommonDBTM;

/**
 * Cache of Digisac contact <-> GLPI User matching, to avoid re-querying the
 * Digisac API / re-running the matching logic on every incoming message of
 * an already-known contact.
 */
class Contact extends CommonDBTM
{
    public const MATCH_PHONE = 'phone';
    public const MATCH_EMAIL = 'email';
    public const MATCH_MANUAL = 'manual';
    public const MATCH_NONE = 'none';

    public static $rightname = 'plugin_digisac_config';

    public static function getTable($classname = null)
    {
        return 'glpi_plugin_digisac_contacts';
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Digisac contact', 'Digisac contacts', $nb, 'digisac');
    }

    public static function getIcon()
    {
        return 'ti ti-address-book';
    }

    public static function getByDigisacContactId(string $digisacContactId): ?array
    {
        global $DB;

        $iterator = $DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => ['digisac_contact_id' => $digisacContactId],
            'LIMIT' => 1,
        ]);

        foreach ($iterator as $row) {
            return $row;
        }

        return null;
    }

    public static function canCreate(): bool
    {
        // Contacts are only ever created by ContactMatcher when an inbound
        // message is matched/cached, never manually by an admin.
        return false;
    }

    public function rawSearchOptions()
    {
        $tab = [];

        $tab[] = [
            'id'   => 'common',
            'name' => __('Characteristics', 'digisac'),
        ];

        $tab[] = [
            'id'            => '2',
            'table'         => $this->getTable(),
            'field'         => 'id',
            'name'          => __('ID'),
            'datatype'      => 'number',
            'massiveaction' => false,
        ];

        $tab[] = [
            'id'       => '1',
            'table'    => $this->getTable(),
            'field'    => 'digisac_contact_id',
            'name'     => __('Digisac contact ID', 'digisac'),
            'datatype' => 'string',
        ];

        $tab[] = [
            'id'       => '3',
            'table'    => $this->getTable(),
            'field'    => 'phone_number',
            'name'     => __('Phone number', 'digisac'),
            'datatype' => 'string',
        ];

        $tab[] = [
            'id'       => '4',
            'table'    => $this->getTable(),
            'field'    => 'email',
            'name'     => _n('Email', 'Emails', 1),
            'datatype' => 'string',
        ];

        $tab[] = [
            'id'       => '5',
            'table'    => 'glpi_users',
            'field'    => 'name',
            'name'     => __('Matched user', 'digisac'),
            'datatype' => 'dropdown',
        ];

        $tab[] = [
            'id'       => '6',
            'table'    => $this->getTable(),
            'field'    => 'match_method',
            'name'     => __('Match method', 'digisac'),
            'datatype' => 'specific',
        ];

        $tab[] = [
            'id'        => '7',
            'table'     => 'glpi_entities',
            'field'     => 'completename',
            'name'      => __('Entity override', 'digisac'),
            'datatype'  => 'dropdown',
            'linkfield' => 'entities_id_override',
        ];

        $tab[] = [
            'id'        => '8',
            'table'     => 'glpi_itilcategories',
            'field'     => 'completename',
            'name'      => __('Category override', 'digisac'),
            'datatype'  => 'dropdown',
            'linkfield' => 'itilcategories_id_override',
        ];

        $tab[] = [
            'id'            => '19',
            'table'         => $this->getTable(),
            'field'         => 'date_mod',
            'name'          => __('Last update'),
            'datatype'      => 'datetime',
            'massiveaction' => false,
        ];

        $tab[] = [
            'id'            => '121',
            'table'         => $this->getTable(),
            'field'         => 'date_creation',
            'name'          => __('Creation date'),
            'datatype'      => 'datetime',
            'massiveaction' => false,
        ];

        return $tab;
    }

    public static function getSpecificValueToDisplay($field, $values, array $options = [])
    {
        if (!is_array($values)) {
            $values = [$field => $values];
        }

        if ($field === 'match_method') {
            return match ($values[$field]) {
                self::MATCH_PHONE  => __('Phone', 'digisac'),
                self::MATCH_EMAIL  => __('Email', 'digisac'),
                self::MATCH_MANUAL => __('Manual', 'digisac'),
                self::MATCH_NONE   => __('None', 'digisac'),
                default            => $values[$field],
            };
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }
}
