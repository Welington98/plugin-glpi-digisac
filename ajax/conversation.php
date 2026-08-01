<?php

/**
 * Polling endpoint used by the Ticket "Digisac" tab to fetch messages
 * added since the last one the browser already displayed.
 */

use GlpiPlugin\Digisac\Conversation;
use GlpiPlugin\Digisac\Message;

include('../../../inc/includes.php');

header('Content-Type: application/json');

global $DB;

$ticketsId = (int) ($_GET['tickets_id'] ?? 0);
$sinceId = (int) ($_GET['since_id'] ?? 0);

$ticket = new Ticket();
if ($ticketsId <= 0 || !$ticket->getFromDB($ticketsId) || !$ticket->canViewItem()) {
    http_response_code(403);
    echo json_encode(['error' => 'forbidden']);
    exit;
}

$conversation = Conversation::getByTicketId($ticketsId);
if ($conversation === null) {
    echo json_encode(['messages' => []]);
    exit;
}

$iterator = $DB->request([
    'FROM'  => Message::getTable(),
    'WHERE' => [
        'plugin_digisac_conversations_id' => $conversation['id'],
        'id'                               => ['>', $sinceId],
    ],
    'ORDER' => 'id ASC',
]);

$messages = [];
foreach ($iterator as $row) {
    $messages[] = [
        'id'        => (int) $row['id'],
        'direction' => $row['direction'],
        'content'   => $row['content'],
        'date'      => $row['date_creation'],
    ];
}

echo json_encode(['messages' => $messages]);
