<?php

/**
 * Digisac plugin - native notification mode settings page
 * (Setup > Notifications > Digisac), reachable via CommonDBTM::getFormURL()
 * on PluginDigisacNotificationDigisacSetting.
 */

use GlpiPlugin\Digisac\Client\DigisacApiException;
use GlpiPlugin\Digisac\Client\DigisacClient;
use GlpiPlugin\Digisac\Config;
use GlpiPlugin\Digisac\Util\PhoneNumber;

include('../../../inc/includes.php');

Session::checkRight('config', UPDATE);

Html::header(
    PluginDigisacNotificationDigisacSetting::getTypeName(),
    $_SERVER['PHP_SELF'],
    'config',
    'notification'
);

if (!empty($_POST['test_send'])) {
    $config = Config::getConfig();
    try {
        if (empty($config['service_id'])) {
            throw new DigisacApiException(
                __('Digisac connection (service) ID is not configured.', 'digisac')
            );
        }
        $client = new DigisacClient($config['api_base_url'], $config['api_token']);
        $phone = PhoneNumber::normalize($_POST['test_phone']);
        $contact = $client->findContactByPhone($phone, $config['service_id']);
        if ($contact !== null && !empty($contact['id'])) {
            $client->sendTextMessage($contact['id'], __('Digisac test message from GLPI.', 'digisac'));
        } else {
            // No existing Digisac contact for this number yet (it never
            // messaged this connection before) - send straight by phone
            // number instead of failing the test.
            $client->sendTextMessageToNumber(
                $config['service_id'],
                $phone,
                __('Digisac test message from GLPI.', 'digisac')
            );
        }
        Session::addMessageAfterRedirect(__('Test message sent successfully.', 'digisac'));
    } catch (DigisacApiException $e) {
        Session::addMessageAfterRedirect(
            sprintf(__('Digisac API test failed: %s', 'digisac'), $e->getMessage()),
            true,
            ERROR
        );
    }
    Html::back();
}

$config = Config::getConfig();

echo "<div class='center'>";
// Fixed action path: $_SERVER['PHP_SELF'] resolves wrong under GLPI 11's
// Symfony-based routing for legacy plugin front files (see front/config.php).
echo "<form name='form' method='post' action='/plugins/digisac/front/notificationdigisacsetting.form.php'>";
echo "<table class='tab_cadre_fixe'>";
echo "<tr><th colspan='2'>" . PluginDigisacNotificationDigisacSetting::getTypeName() . "</th></tr>";

echo "<tr class='tab_bg_1'><td>" . __('Active', 'digisac') . "</td><td>" .
    ($config['is_active'] ? __('Yes') : __('No')) . "</td></tr>";
echo "<tr class='tab_bg_1'><td>" . __('Digisac API base URL', 'digisac') . "</td><td>" .
    Html::entities_deep($config['api_base_url']) . "</td></tr>";
echo "<tr class='tab_bg_2'><td colspan='2' class='center'>" .
    "<a href='" . Plugin::getWebDir('digisac') . "/front/config.php'>" .
    __('Edit Digisac plugin configuration', 'digisac') . "</a></td></tr>";

echo "<tr><th colspan='2'>" . __('Send a test WhatsApp message', 'digisac') . "</th></tr>";
echo "<tr class='tab_bg_1'><td>" . __('Phone number', 'digisac') . "</td><td>";
echo Html::input('test_phone', ['value' => '']);
echo "</td></tr>";
echo "<tr class='tab_bg_2'><td colspan='2' class='center'>";
echo Html::submit(__('Send test', 'digisac'), ['name' => 'test_send']);
echo "</td></tr>";

echo "</table>";
Html::closeForm();
echo "</div>";

Html::footer();
