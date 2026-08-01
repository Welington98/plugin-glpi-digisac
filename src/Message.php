<?php

namespace GlpiPlugin\Digisac;

use CommonDBTM;

/**
 * A single inbound or outbound message exchanged with Digisac, linked to a
 * Conversation. The unique `digisac_message_id` is the idempotency key used
 * both to ignore duplicate webhook deliveries and to detect echoes of
 * messages the plugin itself just sent (anti feedback-loop).
 */
class Message extends CommonDBTM
{
    public const DIRECTION_IN = 'in';
    public const DIRECTION_OUT = 'out';

    public const STATUS_RECEIVED = 'received';
    public const STATUS_SENT = 'sent';
    public const STATUS_FAILED = 'failed';

    public static $rightname = 'plugin_digisac_config';

    public static function getTable($classname = null)
    {
        return 'glpi_plugin_digisac_messages';
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Digisac message', 'Digisac messages', $nb, 'digisac');
    }

    /**
     * @return bool true if a message with this Digisac id was already
     *              recorded (inbound duplicate, or an outbound echo).
     */
    public static function existsByDigisacId(string $digisacMessageId): bool
    {
        return (bool) self::getIdByDigisacId($digisacMessageId);
    }

    public static function getIdByDigisacId(string $digisacMessageId): ?int
    {
        global $DB;

        $iterator = $DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => ['digisac_message_id' => $digisacMessageId],
            'LIMIT' => 1,
        ]);

        foreach ($iterator as $row) {
            return (int) $row['id'];
        }

        return null;
    }
}
