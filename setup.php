<?php

/**
 * -------------------------------------------------------------------------
 * Digisac plugin for GLPI
 *
 * Integrates GLPI with Digisac (multichannel customer service platform:
 * WhatsApp, Instagram, Messenger, Telegram, webchat) via REST API and
 * webhooks.
 *
 * @license GPL-3.0-or-later
 * -------------------------------------------------------------------------
 */

use GlpiPlugin\Digisac\Config;
use GlpiPlugin\Digisac\Contact;
use GlpiPlugin\Digisac\Conversation;
use GlpiPlugin\Digisac\Message;
use GlpiPlugin\Digisac\Sync\OutboundNotifier;
use Glpi\Http\Firewall;
use Glpi\Http\SessionManager;
use Glpi\Plugin\Hooks;

define('PLUGIN_DIGISAC_VERSION', '1.0.1');
define('PLUGIN_DIGISAC_MIN_GLPI', '11.0.0');
define('PLUGIN_DIGISAC_MAX_GLPI', '11.99.99');

/**
 * Init hooks of the plugin.
 * REQUIRED
 */
function plugin_init_digisac()
{
    global $PLUGIN_HOOKS;

    $PLUGIN_HOOKS['csrf_compliant']['digisac'] = true;

    // Both endpoints authenticate the caller themselves (a shared secret in
    // the request, checked in PHP - see ajax/webhook.php/PayloadValidator
    // and front/embed_contact.php) instead of a GLPI session, since neither
    // caller (Digisac's webhook delivery, Digisac's own embedded iframe)
    // ever has one. Without this, GLPI 11's Firewall defaults every legacy
    // plugin script to requiring a logged-in session and rejects them with
    // 403/redirect-to-login before our own code ever runs.
    Firewall::addPluginStrategyForLegacyScripts(
        'digisac',
        '#^/(ajax/webhook\.php|front/embed_contact\.php)$#',
        Firewall::STRATEGY_NO_CHECK
    );
    // Also skips the separate CSRF-token check applied to POST requests
    // (CheckCsrfListener) and avoids starting/writing a session cookie for
    // these anonymous callers - without it, ajax/webhook.php's POST from
    // Digisac's servers is rejected before WebhookController ever runs,
    // regardless of the Firewall strategy above.
    SessionManager::registerPluginStatelessPath(
        'digisac',
        '#^/(ajax/webhook\.php|front/embed_contact\.php)$#'
    );

    if (!Plugin::isPluginActive('digisac')) {
        return;
    }

    $PLUGIN_HOOKS['config_page']['digisac'] = 'front/config.php';

    $PLUGIN_HOOKS['add_css']['digisac'] = ['public/digisac.css'];
    $PLUGIN_HOOKS['add_javascript']['digisac'] = ['public/digisac.js'];

    // Outbound flow (GLPI -> Digisac), "hooks" mode (default - see
    // Config::getConfig()['outbound_mode']). OutboundNotifier itself checks
    // outbound_mode and stands down when 'notification' mode is selected.
    $PLUGIN_HOOKS['item_add']['digisac'] = [
        'Ticket'         => [OutboundNotifier::class, 'onTicketAdd'],
        'ITILFollowup'   => [OutboundNotifier::class, 'onFollowupAdd'],
    ];
    $PLUGIN_HOOKS['item_update']['digisac'] = [
        'Ticket' => [OutboundNotifier::class, 'onTicketUpdate'],
    ];

    // Outbound flow, "notification" mode (experimental, opt-in): registers
    // a "WhatsApp (Digisac)" mode selectable from GLPI's native Setup >
    // Notifications screen. Loaded lazily (not via composer autoload) so
    // NotificationInterface/NotificationEventAbstract are guaranteed to
    // already exist - see src/Legacy/notification_event_digisac.php.
    if (!class_exists('PluginDigisacNotificationEventDigisac')) {
        require_once __DIR__ . '/src/Legacy/notification_event_digisac.php';
    }
    Notification_NotificationTemplate::registerMode(
        'digisac',
        __('WhatsApp (Digisac)', 'digisac'),
        'digisac'
    );

    Plugin::registerClass(Conversation::class, ['addtabon' => ['Ticket']]);
    Plugin::registerClass(Config::class, ['addtabon' => ['Profile']]);

    // Admin-facing "activity" views: message log (with failed-send status)
    // and matched-contact list (where per-contact entity/category overrides
    // are set via the native massive-action "Update").
    $PLUGIN_HOOKS[Hooks::MENU_TOADD]['digisac'] = ['tools' => [Message::class, Contact::class]];
}

/**
 * Get the name and the version of the plugin.
 * REQUIRED
 *
 * @return array
 */
function plugin_version_digisac()
{
    return [
        'name'           => 'Digisac Connector',
        'version'        => PLUGIN_DIGISAC_VERSION,
        'author'         => 'Welington',
        'license'        => 'GPLv3+',
        'homepage'       => '',
        'requirements'   => [
            'glpi' => [
                'min' => PLUGIN_DIGISAC_MIN_GLPI,
                'max' => PLUGIN_DIGISAC_MAX_GLPI,
            ],
            'php' => [
                'min' => '8.2',
            ],
        ],
    ];
}

/**
 * Check pre-requisites before install.
 * OPTIONAL, but recommended
 *
 * @return boolean
 */
function plugin_digisac_check_prerequisites()
{
    return true;
}

/**
 * Check configuration process.
 *
 * @param bool $verbose Whether to display message on failure
 *
 * @return boolean
 */
function plugin_digisac_check_config($verbose = false)
{
    if (class_exists(GlpiPlugin\Digisac\Config::class)) {
        $config = GlpiPlugin\Digisac\Config::getConfig();
        if (empty($config['api_base_url']) || empty($config['api_token'])) {
            if ($verbose) {
                echo __('Digisac plugin is not configured yet.', 'digisac');
            }
        }
    }

    // Never block activation: configuration is done after activation,
    // from the plugin's config page.
    return true;
}
