<?php

namespace GlpiPlugin\Digisac\Sync;

use GlpiPlugin\Digisac\Config;
use GlpiPlugin\Digisac\Contact;
use GlpiPlugin\Digisac\Conversation;
use GlpiPlugin\Digisac\Message;
use ITILFollowup;
use Ticket;
use Toolbox;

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
     *   digisac_department_id:?string,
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

        $config = Config::getConfig();
        if (
            $config['department_filter_enabled']
            && !in_array($normalized['digisac_department_id'] ?? null, $config['allowed_department_ids'], true)
        ) {
            // Department not on the allow-list (or Digisac didn't tell us
            // which department this message belongs to): don't auto-create
            // a ticket. Nothing is persisted here on purpose - a technician
            // can still open one manually from the sidebar embed
            // (front/embed_contact.php), which resolves the contact fresh
            // from the Digisac API rather than from our own tables.
            Toolbox::logInFile(
                'digisac',
                sprintf(
                    "Skipped auto ticket creation for contact %s: department %s not allowed\n",
                    $normalized['digisac_contact_id'],
                    $normalized['digisac_department_id'] ?? 'unknown'
                )
            );
            return;
        }

        $this->createTicket($normalized);
    }

    /**
     * Creates a ticket directly from the sidebar embed's manual "Criar
     * chamado" button (front/embed_contact.php), bypassing the department
     * filter entirely - a technician explicitly asking for it is the
     * override. Unlike handleIncomingMessage(), there's no real Digisac
     * message behind this, so no Message row is logged.
     *
     * @return int The new ticket's id.
     */
    public function createManualTicket(
        string $digisacContactId,
        string $text,
        ?string $phone,
        ?string $email,
        ?string $contactName,
        ?string $connectionId,
        string $openedByDigisacUserId
    ): int {
        return $this->createTicket([
            'digisac_contact_id'    => $digisacContactId,
            'digisac_connection_id' => $connectionId,
            'phone'                 => $phone,
            'email'                 => $email,
            'contact_name'          => $contactName,
            'text'                  => $text,
        ], $openedByDigisacUserId);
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

    private function createTicket(array $normalized, ?string $openedByDigisacUserId = null): int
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

        $content = $normalized['text'];
        if ($openedByDigisacUserId !== null) {
            $content .= "\n\n" . sprintf(
                __('Manually opened from the Digisac sidebar by agent ID %s.', 'digisac'),
                $openedByDigisacUserId
            );
        }

        self::$creating = true;

        $ticket = new Ticket();
        $ticketsId = $ticket->add([
            'name'              => mb_strimwidth($normalized['text'], 0, 100, '...'),
            'content'           => $content,
            'entities_id'       => $entitiesId,
            'itilcategories_id' => $itilcategoriesId,
            'type'              => $config['default_type'],
            '_actors'           => ['requester' => [$requesterActor]],
        ]);

        self::$creating = false;

        $conversationEntity = new Conversation();
        $conversationId = $conversationEntity->add([
            'tickets_id'                => $ticketsId,
            'digisac_contact_id'        => $normalized['digisac_contact_id'],
            'digisac_connection_id'     => $normalized['digisac_connection_id'] ?? null,
            'phone_number'              => $normalized['phone'] ?? null,
            'contact_name'              => $normalized['contact_name'] ?? null,
            'users_id'                  => $match['users_id'],
            'status'                    => Conversation::STATUS_OPEN,
            'entities_id'               => $entitiesId,
            'opened_by_digisac_user_id' => $openedByDigisacUserId,
            'last_message_at'           => date('Y-m-d H:i:s'),
        ]);

        // No Message row for manually-created tickets: there's no real
        // Digisac message behind them, just an agent-typed description.
        if (isset($normalized['digisac_message_id'])) {
            $this->logMessage((int) $conversationId, $normalized, Ticket::class, (int) $ticketsId);
        }

        return (int) $ticketsId;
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
