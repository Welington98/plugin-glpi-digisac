<?php

namespace GlpiPlugin\Digisac\Webhook;

use GlpiPlugin\Digisac\Message;
use GlpiPlugin\Digisac\Webhook\Handlers\ConversationClosedHandler;
use GlpiPlugin\Digisac\Webhook\Handlers\MessageCreatedHandler;
use Toolbox;

/**
 * Orchestrates an incoming Digisac webhook call: validate -> log raw
 * payload -> idempotency check -> dispatch to the matching event handler.
 */
class WebhookController
{
    public function __construct(
        private PayloadValidator $validator,
        private MessageCreatedHandler $messageCreatedHandler,
        private ConversationClosedHandler $conversationClosedHandler,
        private RateLimiter $rateLimiter
    ) {
    }

    /**
     * @param string   $rawBody Raw HTTP request body
     * @param array    $headers Request headers (lower-cased keys)
     * @param array    $query   Query string parameters
     * @param string   $clientIp Remote address, used as the rate-limit key
     *
     * @return array{status:int, body:string}
     */
    public function handle(string $rawBody, array $headers, array $query, string $clientIp): array
    {
        if (!$this->rateLimiter->allow($clientIp)) {
            Toolbox::logInFile('digisac', "Webhook rejected: rate limit exceeded for {$clientIp}\n");
            return ['status' => 429, 'body' => 'too many requests'];
        }

        $bearer = null;
        if (isset($headers['authorization']) && str_starts_with($headers['authorization'], 'Bearer ')) {
            $bearer = substr($headers['authorization'], 7);
        }

        $valid = $this->validator->isValid(
            $bearer,
            $headers['x-digisac-token'] ?? null,
            $query['token'] ?? null
        );

        if (!$valid) {
            Toolbox::logInFile('digisac', "Webhook rejected: invalid/missing token\n");
            return ['status' => 401, 'body' => 'unauthorized'];
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            Toolbox::logInFile('digisac', "Webhook rejected: invalid JSON payload\n");
            return ['status' => 400, 'body' => 'invalid payload'];
        }

        // Always capture the raw payload while the exact Digisac schema is
        // being confirmed against the user's real account (Fase 1 spike).
        Toolbox::logInFile('digisac_webhook_capture', $rawBody . "\n");

        $messageId = $this->extractEventId($payload);
        if ($messageId !== null && Message::existsByDigisacId($messageId)) {
            return ['status' => 200, 'body' => 'duplicate'];
        }

        $event = $this->extractEventName($payload);

        if ($event !== null && str_contains(strtolower($event), 'clos')) {
            $this->conversationClosedHandler->handle($payload);
        } else {
            $this->messageCreatedHandler->handle($payload, $rawBody);
        }

        return ['status' => 200, 'body' => 'ok'];
    }

    private function extractEventName(array $payload): ?string
    {
        foreach (['event', 'type', 'action'] as $key) {
            if (isset($payload[$key]) && is_string($payload[$key])) {
                return $payload[$key];
            }
        }

        return null;
    }

    private function extractEventId(array $payload): ?string
    {
        foreach (['data.id', 'data.message.id', 'message.id', 'id'] as $path) {
            $current = $payload;
            foreach (explode('.', $path) as $key) {
                if (!is_array($current) || !array_key_exists($key, $current)) {
                    continue 2;
                }
                $current = $current[$key];
            }
            if (is_string($current) || is_numeric($current)) {
                return (string) $current;
            }
        }

        return null;
    }
}
