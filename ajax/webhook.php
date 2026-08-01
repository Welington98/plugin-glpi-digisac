<?php

/**
 * Public entrypoint called by Digisac on webhook events. Not session
 * authenticated (external server-to-server call) - authenticity is
 * verified inside WebhookController via the configured webhook secret.
 * The plugin declares itself 'csrf_compliant' in setup.php so GLPI does
 * not require a CSRF token here.
 */

use GlpiPlugin\Digisac\Config;
use GlpiPlugin\Digisac\Webhook\Handlers\ConversationClosedHandler;
use GlpiPlugin\Digisac\Webhook\Handlers\MessageCreatedHandler;
use GlpiPlugin\Digisac\Webhook\PayloadValidator;
use GlpiPlugin\Digisac\Webhook\WebhookController;
use GlpiPlugin\Digisac\Sync\ContactMatcher;
use GlpiPlugin\Digisac\Sync\TicketCreator;

include('../../../inc/includes.php');

header('Content-Type: application/json');

$config = Config::getConfig();

$controller = new WebhookController(
    new PayloadValidator($config['webhook_secret'] ?? ''),
    new MessageCreatedHandler(new TicketCreator(new ContactMatcher())),
    new ConversationClosedHandler()
);

$headers = [];
foreach (getallheaders() ?: [] as $name => $value) {
    $headers[strtolower($name)] = $value;
}

$result = $controller->handle(file_get_contents('php://input') ?: '', $headers, $_GET);

http_response_code($result['status']);
echo json_encode(['message' => $result['body']]);
