<?php

/**
 * Public, session-less page meant to be loaded inside an iframe by Digisac's
 * own "Contato - barra lateral" integration (Setup > Integrações on the
 * Digisac side), showing this contact's GLPI tickets next to the
 * conversation. Digisac substitutes {{contactId}}/{{userId}} with the real
 * Digisac contact/agent ids before loading the URL - see front/config.php
 * for the exact URL template to register there.
 *
 * Not GLPI-session authenticated (the operator's browser has no GLPI
 * session): guarded by a shared secret in the query string, same model as
 * ajax/webhook.php's webhook_secret. Mostly read-only - the one write action
 * is the manual "Criar chamado" button, shown only when the contact has no
 * ticket at all yet.
 *
 * Feedback for the manual-create action is rendered inline (not via
 * Session::addMessageAfterRedirect + redirect) because this page is loaded
 * as a third-party iframe from Digisac's own origin - browsers increasingly
 * block third-party cookies, so a PHP session can't be relied on to survive
 * a redirect back into the same iframe.
 */

use GlpiPlugin\Digisac\Client\DigisacApiException;
use GlpiPlugin\Digisac\Client\DigisacClient;
use GlpiPlugin\Digisac\Config;
use GlpiPlugin\Digisac\Contact;
use GlpiPlugin\Digisac\Conversation;
use GlpiPlugin\Digisac\Sync\ContactMatcher;
use GlpiPlugin\Digisac\Sync\TicketCreator;

include('../../../inc/includes.php');

$config = Config::getConfig();
$secret = $_GET['secret'] ?? '';
if ($config['embed_secret'] === '' || !hash_equals($config['embed_secret'], $secret)) {
    http_response_code(403);
    exit;
}

$digisacContactId = $_GET['contact_id'] ?? '';
$digisacUserId = $_GET['user_id'] ?? '';

$flashMessage = null;
$flashIsError = false;

if (isset($_POST['create_ticket']) && $digisacContactId !== '') {
    $description = trim($_POST['description'] ?? '');
    if ($description === '') {
        $flashMessage = __('Please describe the ticket before creating it.', 'digisac');
        $flashIsError = true;
    } elseif ($digisacUserId === '') {
        $flashMessage = __('Could not identify the Digisac agent (missing user_id).', 'digisac');
        $flashIsError = true;
    } else {
        try {
            $client = new DigisacClient($config['api_base_url'], $config['api_token']);
            $digisacContact = $client->getContact($digisacContactId);
            $phone = $digisacContact['data']['number'] ?? $digisacContact['number'] ?? null;
            $name = $digisacContact['name'] ?? null;
            $connectionId = $digisacContact['serviceId'] ?? $config['service_id'];

            $ticketsId = (new TicketCreator(new ContactMatcher()))->createManualTicket(
                $digisacContactId,
                $description,
                $phone,
                null,
                $name,
                $connectionId,
                $digisacUserId
            );

            $flashMessage = sprintf(__('Ticket #%d created.', 'digisac'), $ticketsId);
        } catch (DigisacApiException $e) {
            $flashMessage = sprintf(__('Digisac API error: %s', 'digisac'), $e->getMessage());
            $flashIsError = true;
        }
    }
}

// Removes GLPI's normal X-Frame-Options: SAMEORIGIN (Html::includeHeader()),
// which would otherwise block Digisac (a different origin) from framing
// this page. Documented by GLPI core as the sanctioned mechanism for
// exactly this use case (@since 10.0.7).
Html::zeroSecurityIframedHeader(__('Digisac', 'digisac'));

$conversations = $digisacContactId !== '' ? Conversation::getAllByContactId($digisacContactId) : [];
$contactCache = $digisacContactId !== '' ? Contact::getByDigisacContactId($digisacContactId) : null;
$contactName = $conversations[0]['contact_name'] ?? null;

// Who is this, in GLPI? Every Conversation/Contact row already carries the
// matched users_id (set by ContactMatcher when the contact first messaged
// in, or by OutboundNotifier's phone lookup on outbound-only tickets) - no
// need to search again.
$usersId = 0;
foreach ($conversations as $conversation) {
    if (!empty($conversation['users_id'])) {
        $usersId = (int) $conversation['users_id'];
        break;
    }
}
if ($usersId === 0 && $contactCache !== null && !empty($contactCache['users_id'])) {
    $usersId = (int) $contactCache['users_id'];
}

// Cold contact: never interacted with this plugin before (no Conversation,
// no Contact cache) - look their phone number up live from Digisac and try
// to match it to a GLPI user, same logic used for inbound messages. This
// also caches the result (ContactMatcher::match() writes to Contact), so
// this live API call only happens once per contact.
if ($usersId === 0 && $conversations === [] && $contactCache === null && $digisacContactId !== '') {
    try {
        $client = new DigisacClient($config['api_base_url'], $config['api_token']);
        $digisacContact = $client->getContact($digisacContactId);
        $phone = $digisacContact['data']['number'] ?? $digisacContact['number'] ?? null;
        $contactName = $digisacContact['name'] ?? $contactName;

        $match = (new ContactMatcher())->match($digisacContactId, $phone, null);
        if (!empty($match['users_id'])) {
            $usersId = (int) $match['users_id'];
        }
    } catch (DigisacApiException $e) {
        // Digisac unreachable/misconfigured: fall through with no match -
        // the page still renders, just finds nothing.
    }
}

// A matched user's own requested tickets are a superset of whatever
// Conversation rows exist (every ticket TicketCreator/OutboundNotifier
// creates already sets that same user as requester) and also picks up
// tickets that never involved Digisac at all (opened by phone, or manually
// by an agent) - which is the whole point of resolving $usersId above.
$ticketIds = [];
if ($usersId > 0) {
    global $DB;
    $iterator = $DB->request([
        'SELECT'     => ['glpi_tickets.id'],
        'FROM'       => 'glpi_tickets_users',
        'INNER JOIN' => [
            'glpi_tickets' => [
                'ON' => ['glpi_tickets_users' => 'tickets_id', 'glpi_tickets' => 'id'],
            ],
        ],
        'WHERE' => [
            'glpi_tickets_users.users_id' => $usersId,
            'glpi_tickets_users.type'     => CommonITILActor::REQUESTER,
        ],
        'ORDER' => 'glpi_tickets.date_mod DESC',
        'LIMIT' => 15,
    ]);
    foreach ($iterator as $row) {
        $ticketIds[] = (int) $row['id'];
    }
} else {
    // No matched GLPI user (anonymous requester, e.g. auto_create_user is
    // off): fall back to whatever tickets were directly linked via Digisac.
    foreach ($conversations as $conversation) {
        $ticketIds[] = (int) $conversation['tickets_id'];
    }
    $ticketIds = array_unique($ticketIds);
}

$urlBase = trim($CFG_GLPI['url_base'] ?? '', '/');

echo "<style>
body { font-family: sans-serif; font-size: 13px; margin: 0; padding: 12px; }
h3 { margin: 0 0 8px; font-size: 14px; }
ul { list-style: none; margin: 0; padding: 0; }
li { padding: 8px 0; border-bottom: 1px solid #eee; }
a { color: #1259a4; text-decoration: none; }
a:hover { text-decoration: underline; }
.badge {
    display: inline-block; padding: 1px 6px; border-radius: 3px;
    font-size: 11px; color: #fff; background: #6c757d;
}
.date { color: #777; font-size: 11px; }
.empty { color: #777; }
.flash { padding: 6px 8px; border-radius: 3px; margin-bottom: 10px; }
.flash-ok { background: #d4edda; color: #155724; }
.flash-error { background: #f8d7da; color: #721c24; }
textarea { width: 100%; box-sizing: border-box; }
</style>";

echo "<h3>" . Html::entities_deep($contactName ?? __('Digisac', 'digisac')) . "</h3>";

if ($flashMessage !== null) {
    $flashClass = $flashIsError ? 'flash-error' : 'flash-ok';
    echo "<div class='flash {$flashClass}'>" . Html::entities_deep($flashMessage) . "</div>";
}

if (empty($ticketIds)) {
    echo "<p class='empty'>" . __('No tickets found for this contact.', 'digisac') . "</p>";

    $formAction = "{$urlBase}/plugins/digisac/front/embed_contact.php?secret=" . urlencode($secret)
        . "&contact_id=" . urlencode($digisacContactId) . "&user_id=" . urlencode($digisacUserId);
    echo "<form method='post' action='" . Html::entities_deep($formAction) . "'>";
    echo "<textarea name='description' rows='3' placeholder='"
        . Html::entities_deep(__('Describe the ticket...', 'digisac')) . "'></textarea>";
    echo "<button type='submit' name='create_ticket' value='1'>" . __('Create ticket', 'digisac') . "</button>";
    echo "</form>";
} else {
    echo "<ul>";
    foreach ($ticketIds as $ticketId) {
        $ticket = new Ticket();
        if (!$ticket->getFromDB($ticketId)) {
            continue;
        }

        $statusLabel = Ticket::getStatus($ticket->fields['status']);
        $ticketUrl = "{$urlBase}/front/ticket.form.php?id=" . (int) $ticket->getID();

        echo "<li>";
        echo "<a href='" . Html::entities_deep($ticketUrl) . "' target='_blank' rel='noopener'>#"
            . (int) $ticket->getID() . " - " . Html::entities_deep($ticket->fields['name'] ?? '') . "</a><br>";
        echo "<span class='badge'>" . Html::entities_deep($statusLabel) . "</span> ";
        echo "<span class='date'>" . Html::convDateTime($ticket->fields['date_mod']) . "</span>";
        echo "</li>";
    }
    echo "</ul>";
}

// Plain close instead of Html::popFooter(): this page has no rich-text
// editor, uploads, or toasts, so there's no need for GLPI's full client JS
// bundle (~15 scripts) inside what's meant to be a small sidebar iframe.
echo "</div></body></html>";
