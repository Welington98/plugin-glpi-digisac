<?php

/**
 * -------------------------------------------------------------------------
 * Digisac plugin for GLPI - install/uninstall hooks
 * -------------------------------------------------------------------------
 */

use GlpiPlugin\Digisac\CronTask\RetrySender;

/**
 * Install hook: creates tables, profile rights and crontask.
 *
 * @return boolean
 */
function plugin_digisac_install()
{
    global $DB;

    $migration = new Migration(PLUGIN_DIGISAC_VERSION);
    $default_charset   = DBConnection::getDefaultCharset();
    $default_collation = DBConnection::getDefaultCollation();
    $default_key_sign  = DBConnection::getDefaultPrimaryKeySignOption();

    if (!$DB->tableExists('glpi_plugin_digisac_configs')) {
        $query = "CREATE TABLE `glpi_plugin_digisac_configs` (
            `id` int {$default_key_sign} NOT NULL AUTO_INCREMENT,
            `name` varchar(255) DEFAULT NULL,
            `entities_id` int {$default_key_sign} NOT NULL DEFAULT 0,
            `is_recursive` tinyint NOT NULL DEFAULT 0,
            `api_base_url` varchar(255) DEFAULT NULL,
            `api_token` text DEFAULT NULL,
            `webhook_secret` text DEFAULT NULL,
            `default_entities_id` int {$default_key_sign} NOT NULL DEFAULT 0,
            `default_itilcategories_id` int {$default_key_sign} NOT NULL DEFAULT 0,
            `default_type` tinyint NOT NULL DEFAULT 1,
            `requester_fallback_users_id` int {$default_key_sign} NOT NULL DEFAULT 0,
            `auto_create_user` tinyint NOT NULL DEFAULT 0,
            `notify_on_create` tinyint NOT NULL DEFAULT 1,
            `notify_on_followup` tinyint NOT NULL DEFAULT 1,
            `notify_on_solve` tinyint NOT NULL DEFAULT 1,
            `is_active` tinyint NOT NULL DEFAULT 0,
            `outbound_mode` varchar(20) NOT NULL DEFAULT 'hooks',
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `entities_id` (`entities_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC";
        $DB->doQuery($query) or die($DB->error());
    } elseif (!$DB->fieldExists('glpi_plugin_digisac_configs', 'outbound_mode')) {
        // Upgrade path for installs predating the outbound_mode toggle.
        $migration->addField(
            'glpi_plugin_digisac_configs',
            'outbound_mode',
            "varchar(20) NOT NULL DEFAULT 'hooks'"
        );
    }

    if (!$DB->tableExists('glpi_plugin_digisac_conversations')) {
        $query = "CREATE TABLE `glpi_plugin_digisac_conversations` (
            `id` int {$default_key_sign} NOT NULL AUTO_INCREMENT,
            `tickets_id` int {$default_key_sign} NOT NULL,
            `digisac_contact_id` varchar(64) DEFAULT NULL,
            `digisac_ticket_id` varchar(64) DEFAULT NULL,
            `digisac_connection_id` varchar(64) DEFAULT NULL,
            `phone_number` varchar(32) DEFAULT NULL,
            `contact_name` varchar(255) DEFAULT NULL,
            `users_id` int {$default_key_sign} NOT NULL DEFAULT 0,
            `status` varchar(20) NOT NULL DEFAULT 'open',
            `entities_id` int {$default_key_sign} NOT NULL DEFAULT 0,
            `last_message_at` timestamp NULL DEFAULT NULL,
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `tickets_id` (`tickets_id`),
            KEY `digisac_contact_id` (`digisac_contact_id`),
            KEY `phone_number` (`phone_number`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC";
        $DB->doQuery($query) or die($DB->error());
    }

    if (!$DB->tableExists('glpi_plugin_digisac_messages')) {
        $query = "CREATE TABLE `glpi_plugin_digisac_messages` (
            `id` int {$default_key_sign} NOT NULL AUTO_INCREMENT,
            `plugin_digisac_conversations_id` int {$default_key_sign} NOT NULL,
            `direction` varchar(10) NOT NULL,
            `digisac_message_id` varchar(128) DEFAULT NULL,
            `itemtype` varchar(100) DEFAULT NULL,
            `items_id` int {$default_key_sign} NOT NULL DEFAULT 0,
            `content` text DEFAULT NULL,
            `raw_payload` longtext DEFAULT NULL,
            `status` varchar(20) NOT NULL DEFAULT 'received',
            `error` text DEFAULT NULL,
            `date_creation` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `digisac_message_id` (`digisac_message_id`),
            KEY `plugin_digisac_conversations_id` (`plugin_digisac_conversations_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC";
        $DB->doQuery($query) or die($DB->error());
    }

    if (!$DB->tableExists('glpi_plugin_digisac_contacts')) {
        $query = "CREATE TABLE `glpi_plugin_digisac_contacts` (
            `id` int {$default_key_sign} NOT NULL AUTO_INCREMENT,
            `digisac_contact_id` varchar(64) NOT NULL,
            `phone_number` varchar(32) DEFAULT NULL,
            `email` varchar(255) DEFAULT NULL,
            `users_id` int {$default_key_sign} NOT NULL DEFAULT 0,
            `match_method` varchar(20) NOT NULL DEFAULT 'none',
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `digisac_contact_id` (`digisac_contact_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC";
        $DB->doQuery($query) or die($DB->error());
    }

    ProfileRight::addProfileRights(['plugin_digisac_config']);

    CronTask::register(
        RetrySender::class,
        'digisacretrysender',
        HOUR_TIMESTAMP,
        [
            'comment' => __('Retry sending failed outbound Digisac messages', 'digisac'),
            'mode'    => CronTask::MODE_EXTERNAL,
        ]
    );

    $migration->executeMigration();

    return true;
}

/**
 * Uninstall hook: drops tables, removes profile rights and crontask.
 *
 * @return boolean
 */
function plugin_digisac_uninstall()
{
    global $DB;

    $tables = [
        'glpi_plugin_digisac_configs',
        'glpi_plugin_digisac_conversations',
        'glpi_plugin_digisac_messages',
        'glpi_plugin_digisac_contacts',
    ];

    foreach ($tables as $table) {
        if ($DB->tableExists($table)) {
            $DB->doQuery("DROP TABLE `{$table}`") or die($DB->error());
        }
    }

    ProfileRight::deleteProfileRights(['plugin_digisac_config']);

    $cron = new CronTask();
    $cron->deleteByCriteria(['itemtype' => RetrySender::class]);

    return true;
}
