<?php

/**
 * Public entrypoint called by Digisac on webhook events. Not session
 * authenticated (external server-to-server call) - authenticity is
 * verified inside WebhookController via the configured webhook secret.
 * The plugin declares itself 'csrf_compliant' in setup.php so GLPI does
 * not require a CSRF token here.
 */

use GlpiPlugin\Digisac\Config;
use GlpiPlugin\Digisac\Webhook\ApcuRateLimitStore;
use GlpiPlugin\Digisac\Webhook\Handlers\ConversationClosedHandler;
use GlpiPlugin\Digisac\Webhook\Handlers\MessageCreatedHandler;
use GlpiPlugin\Digisac\Webhook\PayloadValidator;
use GlpiPlugin\Digisac\Webhook\RateLimiter;
use GlpiPlugin\Digisac\Webhook\WebhookController;
use GlpiPlugin\Digisac\Sync\ContactMatcher;
use GlpiPlugin\Digisac\Sync\TicketCreator;

const PLUGIN_DIGISAC_WEBHOOK_MAX_BODY_BYTES = 262144; // 256KB

include('../../../inc/includes.php');

header('Content-Type: application/json');

$contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
if ($contentLength > PLUGIN_DIGISAC_WEBHOOK_MAX_BODY_BYTES) {
    http_response_code(413);
    echo json_encode(['message' => 'payload too large']);
    exit;
}

$rawBody = file_get_contents('php://input', false, null, 0, PLUGIN_DIGISAC_WEBHOOK_MAX_BODY_BYTES + 1) ?: '';
if (strlen($rawBody) > PLUGIN_DIGISAC_WEBHOOK_MAX_BODY_BYTES) {
    http_response_code(413);
    echo json_encode(['message' => 'payload too large']);
    exit;
}

$config = Config::getConfig();

if (empty($config['inbound_enabled'])) {
    // The plugin is configured to only send outbound notifications; ignore
    // inbound events silently so Digisac doesn't see an error/retry.
    http_response_code(200);
    echo json_encode(['message' => 'ok']);
    exit;
}

$controller = new WebhookController(
    new PayloadValidator($config['webhook_secret'] ?? ''),
    new MessageCreatedHandler(new TicketCreator(new ContactMatcher())),
    new ConversationClosedHandler(),
    new RateLimiter(new ApcuRateLimitStore(), 60, 60)
);

$headers = [];
foreach (getallheaders() ?: [] as $name => $value) {
    $headers[strtolower($name)] = $value;
}

$result = $controller->handle($rawBody, $headers, $_GET, $_SERVER['REMOTE_ADDR'] ?? 'unknown');

http_response_code($result['status']);
echo json_encode(['message' => $result['body']]);
