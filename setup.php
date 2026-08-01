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

use GlpiPlugin\Digisac\Conversation;
use GlpiPlugin\Digisac\Sync\OutboundNotifier;

define('PLUGIN_DIGISAC_VERSION', '0.1.0');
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

    if (!Plugin::isPluginActive('digisac')) {
        return;
    }

    $PLUGIN_HOOKS['config_page']['digisac'] = 'front/config.php';

    $PLUGIN_HOOKS['add_css']['digisac'] = ['public/digisac.css'];
    $PLUGIN_HOOKS['add_javascript']['digisac'] = ['public/digisac.js'];

    // Outbound flow (GLPI -> Digisac): direct hooks fallback.
    // NOTE: a custom Notification mode (NotificationTargetDigisac) is the
    // preferred, more idiomatic path but its registration API needs to be
    // validated against a real GLPI 11 core before being wired here.
    $PLUGIN_HOOKS['item_add']['digisac'] = [
        'Ticket'         => [OutboundNotifier::class, 'onTicketAdd'],
        'ITILFollowup'   => [OutboundNotifier::class, 'onFollowupAdd'],
    ];
    $PLUGIN_HOOKS['item_update']['digisac'] = [
        'Ticket' => [OutboundNotifier::class, 'onTicketUpdate'],
    ];

    Plugin::registerClass(Conversation::class, ['addtabon' => ['Ticket']]);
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
