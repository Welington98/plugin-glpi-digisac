<?php

namespace GlpiPlugin\Digisac\Client;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Toolbox;

/**
 * Thin wrapper around the Digisac REST API.
 *
 * Endpoint paths below follow Digisac's publicly documented "/api/v1"
 * convention (Bearer token auth), but were not validated end-to-end against
 * a live account in this session (Digisac's public API reference is sparse).
 * The Fase 1 "spike" task is to confirm the exact paths/payload shapes
 * against the user's real Digisac instance and adjust this class if needed.
 */
class DigisacClient
{
    private ClientInterface $http;
    private string $baseUrl;
    private string $token;

    public function __construct(string $baseUrl, string $token, ?ClientInterface $http = null)
    {
        $baseUrl = rtrim($baseUrl, '/');
        // Every request path below already includes "/api/v1" itself, but
        // Digisac's own docs present the full versioned URL (already
        // ending in "/api/v1") as "the" base URL, which people naturally
        // paste into the config as-is - strip it here so both forms work,
        // instead of silently 404ing on a doubled "/api/v1/api/v1/...".
        if (str_ends_with($baseUrl, '/api/v1')) {
            $baseUrl = substr($baseUrl, 0, -strlen('/api/v1'));
        }
        $this->baseUrl = $baseUrl;
        $this->token = $token;
        $this->http = $http ?? new Client([
            'timeout'         => 10,
            'connect_timeout' => 5,
            'verify'          => true,
            'allow_redirects' => false,
        ]);
    }

    public function getContact(string $contactId): array
    {
        return $this->request('GET', "/api/v1/contacts/{$contactId}");
    }

    /**
     * List of departments for the account (id + name), used to populate the
     * department filter checkboxes in front/config.php. Undocumented
     * endpoint (not in Digisac's public API reference, which only lists a
     * real-time summary without ids at /api/v1/now/departments-resume) but
     * confirmed live: follows the same REST convention as /api/v1/contacts
     * and returns ids matching the department ids seen on ticket/message
     * payloads elsewhere in this class.
     */
    public function getDepartments(): array
    {
        return $this->request('GET', '/api/v1/departments');
    }

    /**
     * Digisac's contact search is scoped to a WhatsApp connection
     * ("serviceId") and uses a Sequelize-style filter, not a plain "number"
     * query param - confirmed against Digisac's own API reference
     * ("Buscar contato por número de uma conexão específica"):
     * GET /api/v1/contacts?where[data.number][$iLike]=%<number>%&where[serviceId]=<serviceId>
     */
    public function findContactByPhone(string $phoneE164, string $serviceId): ?array
    {
        $result = $this->request('GET', '/api/v1/contacts', [
            'query' => [
                'where' => [
                    'data.number' => ['$iLike' => '%' . $phoneE164 . '%'],
                    'serviceId'   => $serviceId,
                ],
            ],
        ]);

        $data = $result['data'] ?? $result;

        return $data[0] ?? null;
    }

    /**
     * Send a plain-text message to a Digisac contact/conversation.
     * "origin: bot" + "dontOpenTicket: true" (per Digisac's API reference,
     * "Enviar mensagem SEM abrir o chamado") keep these automated GLPI
     * notifications from opening a live attendance ticket on Digisac's side.
     *
     * @return array Response payload, expected to contain the created
     *               message id (used for outbound idempotency).
     */
    public function sendTextMessage(string $contactId, string $text): array
    {
        return $this->request('POST', '/api/v1/messages', [
            'json' => [
                'contactId'      => $contactId,
                'type'           => 'chat',
                'text'           => $text,
                'origin'         => 'bot',
                'dontOpenTicket' => true,
            ],
        ]);
    }

    /**
     * Send a plain-text message straight to a phone number, without an
     * existing Digisac contact - per Digisac's API reference ("Enviar de
     * mensagem usando bot e sem abrir chamado"). Digisac only has a contact
     * record for numbers that have interacted with a connection before, so
     * this is the fallback for a brand-new number found via findContactByPhone()
     * returning null - it also implicitly creates the contact on Digisac's side.
     */
    public function sendTextMessageToNumber(string $serviceId, string $phoneE164, string $text): array
    {
        return $this->request('POST', '/api/v1/messages', [
            'json' => [
                'text'           => $text,
                'number'         => $phoneE164,
                'serviceId'      => $serviceId,
                'origin'         => 'bot',
                'dontOpenticket' => true,
            ],
        ]);
    }

    public function getConversationMessages(string $conversationId, array $opts = []): array
    {
        return $this->request('GET', "/api/v1/services/{$conversationId}/messages", [
            'query' => $opts,
        ]);
    }

    /**
     * @throws DigisacApiException
     */
    private function request(string $method, string $path, array $options = []): array
    {
        $options['headers'] = ($options['headers'] ?? []) + [
            'Authorization' => 'Bearer ' . $this->token,
            'Accept'        => 'application/json',
        ];

        try {
            $response = $this->http->request($method, $this->baseUrl . $path, $options);
        } catch (GuzzleException $e) {
            Toolbox::logInFile('digisac', sprintf(
                "Digisac API request failed [%s %s]: %s\n",
                $method,
                $path,
                $e->getMessage()
            ));
            throw new DigisacApiException('Digisac API request failed: ' . $e->getMessage(), 0, $e);
        }

        $body = (string) $response->getBody();
        $decoded = json_decode($body, true);

        return is_array($decoded) ? $decoded : [];
    }
}
