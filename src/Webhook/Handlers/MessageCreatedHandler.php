<?php

namespace GlpiPlugin\Digisac\Webhook\Handlers;

use GlpiPlugin\Digisac\Sync\TicketCreator;

/**
 * Handles a "new message" webhook event from Digisac: normalizes the
 * payload and delegates ticket/followup creation to TicketCreator.
 *
 * Field paths below are best-effort guesses at Digisac's payload shape
 * (its public webhook docs don't detail the schema). This is why every
 * inbound raw payload is persisted regardless (see WebhookController) -
 * the Fase 1 spike replaces these guesses with confirmed field names once
 * a real webhook delivery has been captured.
 */
class MessageCreatedHandler
{
    public function __construct(private TicketCreator $ticketCreator)
    {
    }

    public function handle(array $payload, string $rawBody): void
    {
        // Ignore messages sent by the account itself (echoes of our own
        // outbound sends), when the payload marks them as such.
        if ($this->extractBool($payload, ['data.fromMe', 'fromMe', 'message.fromMe']) === true) {
            return;
        }

        $text = $this->extractString($payload, ['data.text', 'data.message.text', 'message.text', 'text']);
        if ($text === null || $text === '') {
            return;
        }

        $messageId = $this->extractString($payload, ['data.id', 'data.message.id', 'message.id', 'id']);
        $contactId = $this->extractString($payload, ['data.contact.id', 'data.contactId', 'contact.id', 'contactId']);

        if ($messageId === null || $contactId === null) {
            return;
        }

        $this->ticketCreator->handleIncomingMessage([
            'digisac_message_id'    => $messageId,
            'digisac_contact_id'    => $contactId,
            'digisac_connection_id' => $this->extractString(
                $payload,
                ['data.serviceId', 'data.connectionId', 'serviceId']
            ),
            'phone'                 => $this->extractString(
                $payload,
                ['data.contact.number', 'data.contact.phone', 'contact.number']
            ),
            'email'                 => $this->extractString($payload, ['data.contact.email', 'contact.email']),
            'contact_name'          => $this->extractString($payload, ['data.contact.name', 'contact.name']),
            'digisac_department_id' => $this->extractString(
                $payload,
                ['data.ticketDepartmentId', 'data.departmentId', 'data.ticket.departmentId']
            ),
            'text'                  => $text,
            'raw_payload'           => $rawBody,
        ]);
    }

    private function extractString(array $payload, array $paths): ?string
    {
        foreach ($paths as $path) {
            $value = $this->dig($payload, $path);
            if (is_string($value) && $value !== '') {
                return $value;
            }
            if (is_numeric($value)) {
                return (string) $value;
            }
        }

        return null;
    }

    private function extractBool(array $payload, array $paths): ?bool
    {
        foreach ($paths as $path) {
            $value = $this->dig($payload, $path);
            if (is_bool($value)) {
                return $value;
            }
        }

        return null;
    }

    private function dig(array $payload, string $dottedPath): mixed
    {
        $current = $payload;
        foreach (explode('.', $dottedPath) as $key) {
            if (!is_array($current) || !array_key_exists($key, $current)) {
                return null;
            }
            $current = $current[$key];
        }

        return $current;
    }
}
