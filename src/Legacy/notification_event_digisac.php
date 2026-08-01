<?php

/**
 * Classes for the "digisac" GLPI native notification mode (experimental,
 * opt-in via Config::getConfig()['outbound_mode'] === 'notification').
 *
 * These MUST be in the global namespace: GLPI core builds the class names
 * for a registered notification mode dynamically as
 * 'Plugin' . ucfirst($from) . 'Notification' . ucfirst($mode) and
 * 'Plugin' . ucfirst($from) . 'NotificationEvent' . ucfirst($mode)
 * (see Notification_NotificationTemplate::getModeClass() in GLPI core),
 * which is the legacy pre-PSR4 plugin class naming convention - different
 * from the GlpiPlugin\Digisac\ namespace used by the rest of this plugin.
 * That's why this file is kept isolated in its own directory and loaded
 * with a plain require_once from plugin_init_digisac() (setup.php) instead
 * of composer PSR-4/files autoloading: composer's "files" autoload type is
 * eager (required immediately when the plugin's vendor/autoload.php loads),
 * which would try to resolve NotificationInterface/NotificationEventAbstract
 * before GLPI core is necessarily done bootstrapping. Loading it lazily
 * from plugin_init_digisac() guarantees GLPI core is already fully loaded.
 *
 * Confirmed against glpi-project/glpi core source (main branch):
 * - Notification_NotificationTemplate::registerMode() registers the mode
 *   (called from plugin_init_digisac() in setup.php).
 * - The "Notification<Mode>" class implements NotificationInterface.
 * - The "NotificationEvent<Mode>" class extends NotificationEventAbstract,
 *   which already implements raise() itself and only expects subclasses to
 *   override the protected extraRaise($params) hook.
 *
 * NOT independently verified against a running GLPI 11 instance (no such
 * instance was available while writing this): the exact shape of $params
 * in extraRaise(), and whether NotificationInterface::sendNotification()
 * is ever actually invoked for a mode that has no per-recipient settings
 * screen. Smoke-test this on a real GLPI 11 before relying on it -
 * that's exactly why outbound_mode defaults to 'hooks' (the code path
 * already covered by unit tests and not depending on any of this).
 */

use GlpiPlugin\Digisac\Conversation;
use GlpiPlugin\Digisac\Sync\OutboundNotifier;

class PluginDigisacNotificationDigisac implements NotificationInterface
{
    public function sendNotification($options = [])
    {
        return true;
    }

    public static function check($value, $options = [])
    {
        return true;
    }

    public static function testNotification()
    {
        return true;
    }
}

class PluginDigisacNotificationEventDigisac extends NotificationEventAbstract
{
    protected static function extraRaise($params)
    {
        $notificationtarget = $params['notificationtarget'] ?? null;
        if (!($notificationtarget instanceof NotificationTarget)) {
            return;
        }

        $ticket = $notificationtarget->obj ?? null;
        if (!($ticket instanceof Ticket)) {
            return;
        }

        $conversation = Conversation::getByTicketId((int) $ticket->getID());
        if ($conversation === null) {
            return;
        }

        $text = sprintf(
            __('GLPI notification (%1$s) for ticket #%2$d: %3$s', 'digisac'),
            $params['event'] ?? '',
            $ticket->getID(),
            $ticket->fields['name'] ?? ''
        );

        OutboundNotifier::sendToConversation($conversation, $text, Ticket::class, (int) $ticket->getID());
    }
}
