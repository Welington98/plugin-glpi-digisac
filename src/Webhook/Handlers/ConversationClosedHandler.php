<?php

namespace GlpiPlugin\Digisac\Webhook\Handlers;

use GlpiPlugin\Digisac\Conversation;

/**
 * Handles a "conversation/service closed" webhook event from Digisac:
 * marks the linked conversation as closed. Does not close the GLPI Ticket
 * automatically (left as a future config toggle - closing a ticket is a
 * product decision, not an automatic side effect of the chat ending).
 */
class ConversationClosedHandler
{
    public function handle(array $payload): void
    {
        $contactId = $this->extractString($payload, ['data.contact.id', 'data.contactId', 'contact.id', 'contactId']);
        if ($contactId === null) {
            return;
        }

        $conversation = Conversation::getOpenByContactId($contactId);
        if ($conversation === null) {
            return;
        }

        $entity = new Conversation();
        $entity->update([
            'id'     => $conversation['id'],
            'status' => Conversation::STATUS_CLOSED,
        ]);
    }

    private function extractString(array $payload, array $paths): ?string
    {
        foreach ($paths as $path) {
            $current = $payload;
            foreach (explode('.', $path) as $key) {
                if (!is_array($current) || !array_key_exists($key, $current)) {
                    continue 2;
                }
                $current = $current[$key];
            }
            if (is_string($current) && $current !== '') {
                return $current;
            }
        }

        return null;
    }
}
