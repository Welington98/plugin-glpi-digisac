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
            `service_id` varchar(64) DEFAULT NULL,
            `webhook_secret` text DEFAULT NULL,
            `embed_secret` text DEFAULT NULL,
            `department_filter_enabled` tinyint NOT NULL DEFAULT 0,
            `allowed_department_ids` text DEFAULT NULL,
            `default_entities_id` int {$default_key_sign} NOT NULL DEFAULT 0,
            `default_itilcategories_id` int {$default_key_sign} NOT NULL DEFAULT 0,
            `default_type` tinyint NOT NULL DEFAULT 1,
            `requester_fallback_users_id` int {$default_key_sign} NOT NULL DEFAULT 0,
            `auto_create_user` tinyint NOT NULL DEFAULT 0,
            `notify_on_create` tinyint NOT NULL DEFAULT 1,
            `notify_on_followup` tinyint NOT NULL DEFAULT 1,
            `notify_on_solve` tinyint NOT NULL DEFAULT 1,
            `is_active` tinyint NOT NULL DEFAULT 0,
            `inbound_enabled` tinyint NOT NULL DEFAULT 1,
            `outbound_mode` varchar(20) NOT NULL DEFAULT 'notification',
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `entities_id` (`entities_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC";
        $DB->doQuery($query) or die($DB->error());
    } else {
        // Upgrade path for installs predating the outbound_mode toggle.
        if (!$DB->fieldExists('glpi_plugin_digisac_configs', 'outbound_mode')) {
            $migration->addField(
                'glpi_plugin_digisac_configs',
                'outbound_mode',
                "varchar(20) NOT NULL DEFAULT 'hooks'"
            );
        }
        // Upgrade path for installs predating the "receive messages" toggle
        // (default enabled, matching the always-on behavior before this
        // field existed).
        if (!$DB->fieldExists('glpi_plugin_digisac_configs', 'inbound_enabled')) {
            $migration->addField(
                'glpi_plugin_digisac_configs',
                'inbound_enabled',
                "tinyint NOT NULL DEFAULT 1"
            );
        }
        // Upgrade path for installs predating the service_id field, needed
        // to search contacts by phone number and to send messages by phone
        // number (Digisac's API scopes both to a specific WhatsApp
        // connection - see DigisacClient::findContactByPhone()).
        if (!$DB->fieldExists('glpi_plugin_digisac_configs', 'service_id')) {
            $migration->addField(
                'glpi_plugin_digisac_configs',
                'service_id',
                'varchar(64) DEFAULT NULL'
            );
        }
        // Upgrade path for installs predating the embedded sidebar view
        // (front/embed_contact.php) - guards that public, session-less
        // endpoint the same way webhook_secret guards ajax/webhook.php.
        if (!$DB->fieldExists('glpi_plugin_digisac_configs', 'embed_secret')) {
            $migration->addField(
                'glpi_plugin_digisac_configs',
                'embed_secret',
                'text DEFAULT NULL'
            );
        }
        // Upgrade path for installs predating the optional per-department
        // filter on automatic ticket creation.
        if (!$DB->fieldExists('glpi_plugin_digisac_configs', 'department_filter_enabled')) {
            $migration->addField(
                'glpi_plugin_digisac_configs',
                'department_filter_enabled',
                'tinyint NOT NULL DEFAULT 0'
            );
        }
        if (!$DB->fieldExists('glpi_plugin_digisac_configs', 'allowed_department_ids')) {
            $migration->addField(
                'glpi_plugin_digisac_configs',
                'allowed_department_ids',
                'text DEFAULT NULL'
            );
        }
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
            `opened_by_digisac_user_id` varchar(64) DEFAULT NULL,
            `last_message_at` timestamp NULL DEFAULT NULL,
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `tickets_id` (`tickets_id`),
            KEY `digisac_contact_id` (`digisac_contact_id`),
            KEY `phone_number` (`phone_number`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC";
        $DB->doQuery($query) or die($DB->error());
    } else {
        // Upgrade path for installs predating the manual "create ticket"
        // button on the sidebar embed (front/embed_contact.php) - NULL means
        // the ticket was created by the normal automatic/inbound flow.
        if (!$DB->fieldExists('glpi_plugin_digisac_conversations', 'opened_by_digisac_user_id')) {
            $migration->addField(
                'glpi_plugin_digisac_conversations',
                'opened_by_digisac_user_id',
                'varchar(64) DEFAULT NULL'
            );
        }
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
            `entities_id_override` int {$default_key_sign} DEFAULT NULL,
            `itilcategories_id_override` int {$default_key_sign} DEFAULT NULL,
            `date_creation` timestamp NULL DEFAULT NULL,
            `date_mod` timestamp NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `digisac_contact_id` (`digisac_contact_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC";
        $DB->doQuery($query) or die($DB->error());
    } else {
        // Upgrade path for installs predating per-contact entity/category overrides.
        if (!$DB->fieldExists('glpi_plugin_digisac_contacts', 'entities_id_override')) {
            $migration->addField(
                'glpi_plugin_digisac_contacts',
                'entities_id_override',
                "int {$default_key_sign} DEFAULT NULL",
                ['null' => true]
            );
        }
        if (!$DB->fieldExists('glpi_plugin_digisac_contacts', 'itilcategories_id_override')) {
            $migration->addField(
                'glpi_plugin_digisac_contacts',
                'itilcategories_id_override',
                "int {$default_key_sign} DEFAULT NULL",
                ['null' => true]
            );
        }
    }

    if (!countElementsInTable('glpi_profilerights', ['name' => 'plugin_digisac_config'])) {
        ProfileRight::addProfileRights(['plugin_digisac_config']);
    }

    CronTask::register(
        RetrySender::class,
        'digisacretrysender',
        HOUR_TIMESTAMP,
        [
            'comment' => __('Retry sending failed outbound Digisac messages', 'digisac'),
            'mode'    => CronTask::MODE_EXTERNAL,
        ]
    );

    // Required for the native "notification" outbound mode: without this,
    // NotificationEventAbstract::raise() bails out on its very first check
    // ($CFG_GLPI['notifications_digisac']) and the mode never fires, even
    // though it's registered - see src/Legacy/notification_event_digisac.php.
    Config::setConfigurationValues('core', ['notifications_digisac' => 1]);

    // Also required for that same mode: GLPI only raises a mode for a
    // Ticket event when a Notification + NotificationTemplate actually
    // uses it (Setup > Notifications) - registering the mode alone isn't
    // enough. Admins can freely edit wording/targets afterward from there.
    plugin_digisac_createNotificationTemplates();

    $migration->executeMigration();

    return true;
}

/**
 * Seeds the Notification / NotificationTemplate rows that make the
 * "digisac" native notification mode actually fire for Ticket
 * created / followup added / solved / closed events. Idempotent: skips
 * entirely if any digisac-mode notification already exists.
 */
function plugin_digisac_createNotificationTemplates()
{
    if (countElementsInTable('glpi_notifications_notificationtemplates', ['mode' => 'digisac'])) {
        return;
    }

    $templates = [
        'new'          => [
            'name'         => 'Digisac: novo chamado',
            'subject'      => __('Ticket ##ticket.id## created', 'digisac'),
            'content_text' => "##ticket.title##\n\n##ticket.content##\n\n"
                . __('Track it at:', 'digisac') . " ##ticket.url##",
        ],
        'add_followup' => [
            'name'         => 'Digisac: novo acompanhamento',
            'subject'      => __('New followup on ticket ##ticket.id##', 'digisac'),
            'content_text' => "##FOREACHfollowups####followup.description##\n##ENDFOREACHfollowups##\n\n"
                . __('Track it at:', 'digisac') . " ##ticket.url##",
        ],
        'solved'       => [
            'name'         => 'Digisac: chamado solucionado',
            'subject'      => __('Ticket ##ticket.id## solved', 'digisac'),
            'content_text' => "##ticket.solution.description##",
        ],
        'closed'       => [
            'name'         => 'Digisac: chamado encerrado',
            'subject'      => __('Ticket ##ticket.id## closed', 'digisac'),
            'content_text' => __('Thank you for using our support.', 'digisac'),
        ],
    ];

    foreach ($templates as $event => $tpl) {
        $template = new NotificationTemplate();
        $templatesId = $template->add([
            'name'     => $tpl['name'],
            'itemtype' => 'Ticket',
        ]);

        $translation = new NotificationTemplateTranslation();
        $translation->add([
            'notificationtemplates_id' => $templatesId,
            'language'                 => '',
            'subject'                  => $tpl['subject'],
            'content_text'             => $tpl['content_text'],
            'content_html'             => '',
        ]);

        $notification = new Notification();
        $notificationsId = $notification->add([
            'name'         => $tpl['name'],
            'itemtype'     => 'Ticket',
            'event'        => $event,
            'entities_id'  => 0,
            'is_recursive' => 1,
            'is_active'    => 1,
        ]);

        $target = new NotificationTarget();
        $target->add([
            'items_id'         => Notification::AUTHOR,
            'type'             => Notification::USER_TYPE,
            'notifications_id' => $notificationsId,
        ]);

        $link = new Notification_NotificationTemplate();
        $link->add([
            'notifications_id'         => $notificationsId,
            'notificationtemplates_id' => $templatesId,
            'mode'                     => 'digisac',
        ]);
    }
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

    $config = new Config();
    $config->deleteConfigurationValues('core', ['notifications_digisac']);

    $notificationIds = [];
    $templateIds = [];
    $iterator = $DB->request([
        'SELECT' => ['notifications_id', 'notificationtemplates_id'],
        'FROM'   => 'glpi_notifications_notificationtemplates',
        'WHERE'  => ['mode' => 'digisac'],
    ]);
    foreach ($iterator as $row) {
        $notificationIds[] = $row['notifications_id'];
        $templateIds[] = $row['notificationtemplates_id'];
    }
    if ($notificationIds !== []) {
        $DB->delete('glpi_notificationtargets', ['notifications_id' => $notificationIds]);
        $DB->delete('glpi_notifications_notificationtemplates', ['mode' => 'digisac']);
        $DB->delete('glpi_notificationtemplatetranslations', ['notificationtemplates_id' => $templateIds]);
        $DB->delete('glpi_notificationtemplates', ['id' => $templateIds]);
        $DB->delete('glpi_notifications', ['id' => $notificationIds]);
    }

    return true;
}
