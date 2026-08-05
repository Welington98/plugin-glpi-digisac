<?php

namespace GlpiPlugin\Digisac;

use CommonDBTM;
use CommonGLPI;
use Html;
use Session;
use Ticket;

/**
 * Links a Digisac conversation (contact/phone) to a GLPI Ticket, and
 * displays the exchanged messages as a custom Ticket tab.
 */
class Conversation extends CommonDBTM
{
    public const STATUS_OPEN = 'open';
    public const STATUS_CLOSED = 'closed';

    public static $rightname = 'ticket';

    public static function getTable($classname = null)
    {
        return 'glpi_plugin_digisac_conversations';
    }

    public static function getTypeName($nb = 0)
    {
        return _n('Digisac conversation', 'Digisac conversations', $nb, 'digisac');
    }

    public static function getIcon()
    {
        return 'ti ti-brand-whatsapp';
    }

    public static function getByTicketId(int $ticketsId): ?array
    {
        global $DB;

        $iterator = $DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => ['tickets_id' => $ticketsId],
            'LIMIT' => 1,
        ]);

        foreach ($iterator as $row) {
            return $row;
        }

        return null;
    }

    /**
     * Find the currently open conversation for a Digisac contact, if any.
     */
    public static function getOpenByContactId(string $digisacContactId): ?array
    {
        global $DB;

        $iterator = $DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => [
                'digisac_contact_id' => $digisacContactId,
                'status'             => self::STATUS_OPEN,
            ],
            'ORDER' => 'id DESC',
            'LIMIT' => 1,
        ]);

        foreach ($iterator as $row) {
            return $row;
        }

        return null;
    }

    /**
     * All conversations (any status) for a Digisac contact, most recent
     * first. Used by front/embed_contact.php to list a contact's tickets
     * in the sidebar embedded inside Digisac's own chat UI.
     */
    public static function getAllByContactId(string $digisacContactId, int $limit = 10): array
    {
        global $DB;

        $iterator = $DB->request([
            'FROM'  => self::getTable(),
            'WHERE' => ['digisac_contact_id' => $digisacContactId],
            'ORDER' => 'id DESC',
            'LIMIT' => $limit,
        ]);

        return iterator_to_array($iterator);
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item::class !== Ticket::class || !$item->canViewItem()) {
            return '';
        }

        global $DB;
        $count = countElementsInTable(self::getTable(), ['tickets_id' => $item->getID()]);

        return self::createTabEntry(__('Digisac', 'digisac'), $count);
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tab = '', $withtemplate = 0)
    {
        if ($item::class === Ticket::class) {
            self::showForTicket($item);
        }

        return true;
    }

    public static function showForTicket(Ticket $ticket): void
    {
        $conversation = self::getByTicketId($ticket->getID());

        if ($conversation === null) {
            echo "<div class='center b'>" . __('No Digisac conversation linked to this ticket.', 'digisac') . "</div>";
            return;
        }

        global $DB;
        $messages = $DB->request([
            'FROM'  => Message::getTable(),
            'WHERE' => ['plugin_digisac_conversations_id' => $conversation['id']],
            'ORDER' => 'id ASC',
        ]);

        echo "<div class='digisac-conversation' data-ticket-id='" . (int) $ticket->getID() . "'>";
        echo "<div class='digisac-messages'>";
        foreach ($messages as $message) {
            $direction = $message['direction'] === Message::DIRECTION_OUT ? 'out' : 'in';
            $messageId = (int) $message['id'];
            echo "<div class='digisac-message digisac-message-{$direction}' data-message-id='{$messageId}'>";
            $content = nl2br(Html::entities_deep($message['content'] ?? ''));
            echo "<div class='digisac-message-content'>{$content}</div>";
            echo "<div class='digisac-message-date'>" . Html::convDateTime($message['date_creation']) . "</div>";
            echo "</div>";
        }
        echo "</div>";

        if ($ticket->canUpdateItem()) {
            echo "<form class='digisac-reply-form' data-ticket-id='" . (int) $ticket->getID() . "'>";
            echo Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]);
            echo "<textarea name='content' rows='3' style='width:100%'></textarea>";
            echo Html::submit(__('Send via WhatsApp', 'digisac'), ['name' => 'send']);
            echo "</form>";
        }

        echo "</div>";
    }
}
