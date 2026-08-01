<?php

/**
 * Reply to a Digisac conversation from the Ticket's "Digisac" tab.
 * Session-authenticated; reuses the standard ITILFollowup creation flow so
 * the existing OutboundNotifier::onFollowupAdd hook takes care of actually
 * sending the message to Digisac.
 */

use GlpiPlugin\Digisac\Conversation;

include('../../../inc/includes.php');

header('Content-Type: application/json');

Session::checkCSRF($_POST);

$ticketsId = (int) ($_POST['tickets_id'] ?? 0);
$content = trim($_POST['content'] ?? '');

$ticket = new Ticket();
if ($ticketsId <= 0 || !$ticket->getFromDB($ticketsId) || !$ticket->canUpdateItem()) {
    http_response_code(403);
    echo json_encode(['error' => 'forbidden']);
    exit;
}

if ($content === '') {
    http_response_code(400);
    echo json_encode(['error' => 'empty content']);
    exit;
}

if (Conversation::getByTicketId($ticketsId) === null) {
    http_response_code(409);
    echo json_encode(['error' => 'no linked digisac conversation']);
    exit;
}

$followup = new ITILFollowup();
$followupId = $followup->add([
    'itemtype'   => Ticket::class,
    'items_id'   => $ticketsId,
    'content'    => $content,
    'is_private' => 0,
]);

echo json_encode(['id' => $followupId]);
