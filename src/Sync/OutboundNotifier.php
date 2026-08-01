<?php

namespace GlpiPlugin\Digisac\Sync;

use GlpiPlugin\Digisac\Client\DigisacApiException;
use GlpiPlugin\Digisac\Client\DigisacClient;
use GlpiPlugin\Digisac\Config;
use GlpiPlugin\Digisac\Conversation;
use GlpiPlugin\Digisac\Message;
use GlpiPlugin\Digisac\Util\PhoneNumber;
use ITILFollowup;
use Ticket;
use Ticket_User;
use Toolbox;
use User;

/**
 * GLPI -> Digisac outbound notifications, wired via direct item_add /
 * item_update hooks (see setup.php). This is the "hooks" outbound mode
 * (Config::getConfig()['outbound_mode'] === 'hooks', the default). The
 * alternative "notification" mode reuses GLPI's native notification system
 * instead (see src/Legacy/notification_event_digisac.php); when it's
 * selected, these hooks stand down so messages aren't sent twice - the
 * actual sending logic is shared via self::sendToConversation().
 */
class OutboundNotifier
{
    public static function onTicketAdd(Ticket $item): void
    {
        if (TicketCreator::$creating) {
            // Ticket created from an inbound Digisac message: the
            // requester just wrote it themselves, nothing to notify.
            return;
        }

        $config = Config::getConfig();
        if (!self::hooksModeActive($config) || !$config['notify_on_create']) {
            return;
        }

        $conversation = self::ensureConversationForTicket($item, $config);
        if ($conversation === null) {
            return;
        }

        self::sendToConversation(
            $conversation,
            sprintf(__('Your ticket #%d has been created: %s', 'digisac'), $item->getID(), $item->fields['name'] ?? ''),
            Ticket::class,
            (int) $item->getID()
        );
    }

    public static function onFollowupAdd(ITILFollowup $item): void
    {
        if (TicketCreator::$creating) {
            return;
        }

        if (!empty($item->fields['is_private'])) {
            return;
        }

        $config = Config::getConfig();
        if (!self::hooksModeActive($config) || !$config['notify_on_followup']) {
            return;
        }

        $conversation = Conversation::getByTicketId((int) $item->fields['items_id']);
        if ($conversation === null) {
            return;
        }

        self::sendToConversation(
            $conversation,
            $item->fields['content'] ?? '',
            ITILFollowup::class,
            (int) $item->getID()
        );
    }

    public static function onTicketUpdate(Ticket $item): void
    {
        if (!in_array('status', array_keys($item->oldvalues ?? []), true)) {
            return;
        }

        if (!in_array((int) $item->fields['status'], [Ticket::SOLVED, Ticket::CLOSED], true)) {
            return;
        }

        $config = Config::getConfig();
        if (!self::hooksModeActive($config) || !$config['notify_on_solve']) {
            return;
        }

        $conversation = Conversation::getByTicketId((int) $item->getID());
        if ($conversation === null) {
            return;
        }

        self::sendToConversation(
            $conversation,
            sprintf(__('Your ticket #%d has been resolved.', 'digisac'), $item->getID()),
            Ticket::class,
            (int) $item->getID()
        );
    }

    private static function hooksModeActive(array $config): bool
    {
        return (bool) $config['is_active'] && ($config['outbound_mode'] ?? 'hooks') === 'hooks';
    }

    /**
     * Find or lazily create the Digisac conversation link for a ticket
     * created directly in GLPI (not originated from a Digisac message),
     * by matching the requester's phone number against Digisac contacts.
     */
    private static function ensureConversationForTicket(Ticket $item, array $config): ?array
    {
        $existing = Conversation::getByTicketId((int) $item->getID());
        if ($existing !== null) {
            return $existing;
        }

        $ticketUser = new Ticket_User();
        $requesters = $ticketUser->find([
            'tickets_id' => $item->getID(),
            'type'       => \CommonITILActor::REQUESTER,
        ]);
        $requester = reset($requesters);
        if ($requester === false || empty($requester['users_id'])) {
            return null;
        }

        $user = new User();
        if (!$user->getFromDB($requester['users_id'])) {
            return null;
        }

        $phone = $user->fields['mobile'] ?: $user->fields['phone'];
        if (empty($phone)) {
            return null;
        }

        try {
            $client = self::getClient($config);
            $contact = $client->findContactByPhone(PhoneNumber::normalize($phone));
        } catch (DigisacApiException $e) {
            Toolbox::logInFile('digisac', 'Outbound: failed to look up Digisac contact: ' . $e->getMessage() . "\n");
            return null;
        }

        if ($contact === null || empty($contact['id'])) {
            return null;
        }

        $conversationEntity = new Conversation();
        $conversationId = $conversationEntity->add([
            'tickets_id'         => $item->getID(),
            'digisac_contact_id' => $contact['id'],
            'phone_number'       => PhoneNumber::normalize($phone),
            'contact_name'       => $user->getName(),
            'users_id'           => (int) $user->getID(),
            'status'             => Conversation::STATUS_OPEN,
            'entities_id'        => $item->fields['entities_id'],
        ]);

        return Conversation::getByTicketId((int) $item->getID()) ?? [
            'id'                 => $conversationId,
            'digisac_contact_id' => $contact['id'],
        ];
    }

    /**
     * Sends $text to the Digisac contact linked to $conversation and logs
     * it as an outbound Message. Shared by both outbound modes: the direct
     * hooks above and PluginDigisacNotificationEventDigisac::send()
     * (src/Legacy/notification_event_digisac.php).
     */
    public static function sendToConversation(array $conversation, string $text, string $itemtype, int $itemsId): void
    {
        if ($text === '') {
            return;
        }

        $config = Config::getConfig();

        try {
            $client = self::getClient($config);
            $response = $client->sendTextMessage($conversation['digisac_contact_id'], $text);
        } catch (DigisacApiException $e) {
            Toolbox::logInFile('digisac', 'Outbound: failed to send Digisac message: ' . $e->getMessage() . "\n");
            $status = Message::STATUS_FAILED;
            $response = [];
        }

        $message = new Message();
        $message->add([
            'plugin_digisac_conversations_id' => $conversation['id'],
            'direction'                        => Message::DIRECTION_OUT,
            'digisac_message_id'               => $response['id'] ?? ('out-' . uniqid('', true)),
            'itemtype'                          => $itemtype,
            'items_id'                          => $itemsId,
            'content'                           => $text,
            'status'                            => $status ?? Message::STATUS_SENT,
        ]);
    }

    private static function getClient(array $config): DigisacClient
    {
        return new DigisacClient($config['api_base_url'], $config['api_token']);
    }
}
