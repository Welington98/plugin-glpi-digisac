<?php

namespace GlpiPlugin\Digisac;

use CommonDBTM;
use Html;
use Ticket;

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

    public static function getIcon()
    {
        return 'ti ti-message-circle';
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

    public static function canCreate(): bool
    {
        // Messages are only ever created by TicketCreator / the webhook
        // handlers / RetrySender, never manually by an admin.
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
            'id'            => '1',
            'table'         => $this->getTable(),
            'field'         => 'direction',
            'name'          => __('Direction', 'digisac'),
            'datatype'      => 'specific',
            'massiveaction' => false,
        ];

        $tab[] = [
            'id'            => '12',
            'table'         => $this->getTable(),
            'field'         => 'status',
            'name'          => __('Status'),
            'datatype'      => 'specific',
            'massiveaction' => false,
        ];

        $tab[] = [
            'id'       => '21',
            'table'    => $this->getTable(),
            'field'    => 'content',
            'name'     => __('Content', 'digisac'),
            'datatype' => 'text',
        ];

        $tab[] = [
            'id'       => '10',
            'table'    => $this->getTable(),
            'field'    => 'digisac_message_id',
            'name'     => __('Digisac message ID', 'digisac'),
            'datatype' => 'string',
        ];

        $tab[] = [
            'id'            => '30',
            'table'         => $this->getTable(),
            'field'         => 'plugin_digisac_conversations_id',
            'name'          => __('Ticket', 'digisac'),
            'datatype'      => 'specific',
            'massiveaction' => false,
        ];

        $tab[] = [
            'id'            => '50',
            'table'         => $this->getTable(),
            'field'         => 'error',
            'name'          => __('Error', 'digisac'),
            'datatype'      => 'text',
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

        if ($field === 'direction') {
            return match ($values[$field]) {
                self::DIRECTION_IN  => __('Received', 'digisac'),
                self::DIRECTION_OUT => __('Sent', 'digisac'),
                default              => $values[$field],
            };
        }

        if ($field === 'status') {
            return match ($values[$field]) {
                self::STATUS_RECEIVED => __('Received', 'digisac'),
                self::STATUS_SENT     => __('Sent', 'digisac'),
                self::STATUS_FAILED   => __('Failed', 'digisac'),
                default                => $values[$field],
            };
        }

        if ($field === 'plugin_digisac_conversations_id') {
            $ticketsId = self::getTicketsIdForConversation((int) $values[$field]);
            if ($ticketsId === null) {
                return '-';
            }

            return Html::link('#' . $ticketsId, Ticket::getFormURLWithID($ticketsId));
        }

        return parent::getSpecificValueToDisplay($field, $values, $options);
    }

    private static function getTicketsIdForConversation(int $conversationId): ?int
    {
        global $DB;

        $iterator = $DB->request([
            'FROM'  => Conversation::getTable(),
            'WHERE' => ['id' => $conversationId],
            'LIMIT' => 1,
        ]);

        foreach ($iterator as $row) {
            return (int) $row['tickets_id'];
        }

        return null;
    }
}
