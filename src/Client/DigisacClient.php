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
        $this->baseUrl = rtrim($baseUrl, '/');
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

    public function findContactByPhone(string $phoneE164): ?array
    {
        $result = $this->request('GET', '/api/v1/contacts', [
            'query' => ['number' => $phoneE164],
        ]);

        $data = $result['data'] ?? $result;

        return $data[0] ?? null;
    }

    /**
     * Send a plain-text message to a Digisac contact/conversation.
     *
     * @return array Response payload, expected to contain the created
     *               message id (used for outbound idempotency).
     */
    public function sendTextMessage(string $contactId, string $text): array
    {
        return $this->request('POST', '/api/v1/messages', [
            'json' => [
                'contactId' => $contactId,
                'type'      => 'chat',
                'text'      => $text,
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
