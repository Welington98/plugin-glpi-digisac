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
}
