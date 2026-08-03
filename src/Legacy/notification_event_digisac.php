<?php

/**
 * -------------------------------------------------------------------------
 * Classes for the "digisac" GLPI native notification mode
 * (Config::getConfig()['outbound_mode'] === 'notification', the default).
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
 * How this actually gets invoked (verified live against GLPI 11):
 * - Notification_NotificationTemplate::registerMode() registers the mode
 *   (called from plugin_init_digisac() in setup.php).
 * - GLPI core also requires the mode to be flagged active via
 *   Config::setConfigurationValues('core', ['notifications_digisac' => 1])
 *   (done in hook.php's plugin_digisac_install()) - without it,
 *   NotificationEventAbstract::raise() bails out on its very first check
 *   ($CFG_GLPI['notifications_digisac']) and nothing below ever runs.
 * - raise() (inherited, unmodified) queues one glpi_queuednotifications row
 *   per target via Notification::send() - same as the "mailing" mode.
 * - GLPI's queue cron later calls self::send($data) with the batch of due
 *   rows for this mode; that's where the actual Digisac API call happens
 *   (below), reusing OutboundNotifier's ticket -> Digisac contact
 *   resolution so this mode and the "hooks" mode share the exact same
 *   send-side logic and never duplicate a send.
 * -------------------------------------------------------------------------
 */

use GlpiPlugin\Digisac\Config;
use GlpiPlugin\Digisac\Sync\OutboundNotifier;

class PluginDigisacNotificationDigisac implements NotificationInterface
{
    /**
     * Called by Notification::send() (no 'event' extratype) for each
     * target resolved by the inherited NotificationEventAbstract::raise().
     * Mirrors NotificationMailing::sendNotification(): just queue the row
     * into glpi_queuednotifications - the actual Digisac API call happens
     * later, when GLPI's queue cron calls
     * PluginDigisacNotificationEventDigisac::send() below.
     *
     * $options['to']/['toname'] are NOT a phone number here: this mode's
     * getTargetFieldName() is 'users_id' (see below), so 'to' is the GLPI
     * user id - only kept for display in the native queue detail screen.
     * The real recipient is re-resolved from the ticket in send().
     */
    public function sendNotification($options = [])
    {
        $data = [
            'itemtype'                 => $options['_itemtype'] ?? '',
            'items_id'                 => $options['_items_id'] ?? 0,
            'notificationtemplates_id' => $options['_notificationtemplates_id'] ?? 0,
            'entities_id'               => $options['_entities_id'] ?? 0,
            'sender'                    => $options['from'] ?? '',
            'sendername'                => $options['fromname'] ?? '',
            'name'                      => $options['subject'] ?? '',
            'body_text'                 => $options['content_text'] ?? '',
            'recipient'                 => $options['to'] ?? '',
            'recipientname'             => $options['toname'] ?? '',
            'event'                     => $options['event'] ?? null,
            'itemtype_trigger'          => $options['itemtype_trigger'] ?? null,
            'items_id_trigger'          => $options['items_id_trigger'] ?? 0,
            'mode'                      => 'digisac',
        ];

        $queue = new QueuedNotification();

        return (bool) $queue->add($data);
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

/**
 * Settings class for the "digisac" mode's row in Setup > Notifications
 * (Notification_NotificationTemplate::getModeClass($mode, 'setting')).
 * Without this class, GLPI core throws a RuntimeException when rendering
 * that screen and the mode never appears as its own row there.
 */
class PluginDigisacNotificationDigisacSetting extends NotificationSetting
{
    public static function getTypeName($nb = 0)
    {
        return __('Digisac notification settings', 'digisac');
    }

    public function getEnableLabel()
    {
        return __('WhatsApp via Digisac (native notification)', 'digisac');
    }

    public static function getMode()
    {
        return 'digisac';
    }

    public static function getIcon()
    {
        return 'ti ti-brand-whatsapp';
    }

    protected function showFormConfig()
    {
        // Not used: front/notificationdigisacsetting.form.php renders the
        // settings page directly instead of going through ->display().
    }
}

class PluginDigisacNotificationEventDigisac extends NotificationEventAbstract
{
    public static function getTargetFieldName()
    {
        return 'users_id';
    }

    public static function getTargetField(&$data)
    {
        $field = self::getTargetFieldName();

        if (!isset($data[$field])) {
            $data[$field] = null;
        }

        return $field;
    }

    public static function canCron()
    {
        // Sending happens when GLPI's queue cron calls self::send() below.
        return true;
    }

    public static function getAdminData()
    {
        return [];
    }

    public static function getEntityAdminsData($entity)
    {
        return [];
    }

    /**
     * Called by GLPI's notification queue cron (QueuedNotification) with
     * the batch of rows due for this mode. Each row corresponds to one
     * Ticket event (creation/followup/solve); resolve that ticket's
     * Digisac contact the same way OutboundNotifier does for the "hooks"
     * mode and send through it.
     */
    public static function send(array $data)
    {
        $config = Config::getConfig();
        $sent = 0;

        foreach ($data as $row) {
            $itemtype = $row['itemtype'] ?? null;
            $itemsId  = (int) ($row['items_id'] ?? 0);

            if ($itemtype === Ticket::class && $itemsId > 0) {
                $ticket = new Ticket();
                if ($ticket->getFromDB($itemsId)) {
                    $conversation = OutboundNotifier::ensureConversationForTicket($ticket, $config);
                    if ($conversation !== null) {
                        OutboundNotifier::sendToConversation(
                            $conversation,
                            $row['body_text'] ?? '',
                            $itemtype,
                            $itemsId
                        );
                        $sent++;
                    }
                }
            }

            // Not retried via GLPI's own queue mechanism: RetrySender (this
            // plugin's own cron, see src/CronTask/RetrySender.php) already
            // retries failed outbound sends based on Message::STATUS_FAILED,
            // so drop the queued row either way instead of leaving two
            // separate retry systems fighting over the same send.
            $current = new QueuedNotification();
            $current->delete(['id' => $row['id']]);
        }

        return $sent;
    }
}
