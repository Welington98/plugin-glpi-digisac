<?php

namespace GlpiPlugin\Digisac\Sync;

use GlpiPlugin\Digisac\Config;
use GlpiPlugin\Digisac\Contact;
use GlpiPlugin\Digisac\Conversation;
use GlpiPlugin\Digisac\Message;
use ITILFollowup;
use Ticket;

/**
 * Creates a GLPI Ticket (or adds a followup to an already open conversation)
 * from a normalized inbound Digisac message.
 */
class TicketCreator
{
    /**
     * Set while a Ticket/ITILFollowup is being created from an inbound
     * webhook, so OutboundNotifier can skip re-notifying the very same
     * event back to Digisac (the requester already knows, they just wrote
     * the message themselves).
     */
    public static bool $creating = false;

    public function __construct(private ContactMatcher $matcher)
    {
    }

    /**
     * @param array{
     *   digisac_message_id:string,
     *   digisac_contact_id:string,
     *   digisac_connection_id:?string,
     *   phone:?string,
     *   email:?string,
     *   contact_name:?string,
     *   text:string,
     * } $normalized
     */
    public function handleIncomingMessage(array $normalized): void
    {
        $conversation = Conversation::getOpenByContactId($normalized['digisac_contact_id']);

        if ($conversation !== null) {
            $this->appendFollowup($conversation, $normalized);
            return;
        }

        $this->createTicket($normalized);
    }

    private function appendFollowup(array $conversation, array $normalized): void
    {
        self::$creating = true;

        $followup = new ITILFollowup();
        $followupId = $followup->add([
            'itemtype'      => Ticket::class,
            'items_id'      => $conversation['tickets_id'],
            'content'       => $normalized['text'],
            'is_private'    => 0,
            '_disablenotif' => false,
        ]);

        self::$creating = false;

        $this->logMessage($conversation['id'], $normalized, ITILFollowup::class, (int) $followupId);
        $this->touchConversation((int) $conversation['id']);
    }

    private function createTicket(array $normalized): void
    {
        $config = Config::getConfig();
        $match = $this->matcher->match(
            $normalized['digisac_contact_id'],
            $normalized['phone'] ?? null,
            $normalized['email'] ?? null
        );

        $requesterActor = [
            'itemtype' => 'User',
            'items_id' => $match['users_id'],
        ];
        if ($match['users_id'] === 0) {
            $requesterActor['alternative_email'] = $normalized['email']
                ?? (($normalized['phone'] ?? 'unknown') . '@digisac.invalid');
        }

        // Entity resolution, highest priority first: (1) a per-contact
        // override set by an admin via front/contact.php, (2) the matched
        // GLPI user's own default entity (when the contact matched an
        // existing user), (3) the plugin's global default.
        $entitiesId = $match['entities_id_override'] ?? $match['users_entities_id'] ?? $config['default_entities_id'];
        $itilcategoriesId = $match['itilcategories_id_override'] ?? $config['default_itilcategories_id'];

        self::$creating = true;

        $ticket = new Ticket();
        $ticketsId = $ticket->add([
            'name'              => mb_strimwidth($normalized['text'], 0, 100, '...'),
            'content'           => $normalized['text'],
            'entities_id'       => $entitiesId,
            'itilcategories_id' => $itilcategoriesId,
            'type'              => $config['default_type'],
            '_actors'           => ['requester' => [$requesterActor]],
        ]);

        self::$creating = false;

        $conversationEntity = new Conversation();
        $conversationId = $conversationEntity->add([
            'tickets_id'            => $ticketsId,
            'digisac_contact_id'    => $normalized['digisac_contact_id'],
            'digisac_connection_id' => $normalized['digisac_connection_id'] ?? null,
            'phone_number'          => $normalized['phone'] ?? null,
            'contact_name'          => $normalized['contact_name'] ?? null,
            'users_id'              => $match['users_id'],
            'status'                => Conversation::STATUS_OPEN,
            'entities_id'           => $entitiesId,
            'last_message_at'       => date('Y-m-d H:i:s'),
        ]);

        $this->logMessage((int) $conversationId, $normalized, Ticket::class, (int) $ticketsId);
    }

    private function logMessage(int $conversationId, array $normalized, string $itemtype, int $itemsId): void
    {
        $message = new Message();
        $message->add([
            'plugin_digisac_conversations_id' => $conversationId,
            'direction'                        => Message::DIRECTION_IN,
            'digisac_message_id'               => $normalized['digisac_message_id'],
            'itemtype'                          => $itemtype,
            'items_id'                          => $itemsId,
            'content'                           => $normalized['text'],
            'raw_payload'                       => $normalized['raw_payload'] ?? null,
            'status'                            => Message::STATUS_RECEIVED,
        ]);
    }

    private function touchConversation(int $conversationId): void
    {
        $conversation = new Conversation();
        $conversation->update([
            'id'              => $conversationId,
            'last_message_at' => date('Y-m-d H:i:s'),
        ]);
    }
}
