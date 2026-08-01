<?php

/**
 * Digisac plugin - configuration page.
 */

use GlpiPlugin\Digisac\Config;

include('../../../inc/includes.php');

Session::checkRight('plugin_digisac_config', UPDATE);

Html::header(
    __('Digisac configuration', 'digisac'),
    $_SERVER['PHP_SELF'],
    'config',
    'plugins'
);

if (isset($_POST['update'])) {
    $config = new Config();
    $input = $_POST;
    $input['is_active'] = isset($_POST['is_active']) ? 1 : 0;
    $input['auto_create_user'] = isset($_POST['auto_create_user']) ? 1 : 0;
    $input['notify_on_create'] = isset($_POST['notify_on_create']) ? 1 : 0;
    $input['notify_on_followup'] = isset($_POST['notify_on_followup']) ? 1 : 0;
    $input['notify_on_solve'] = isset($_POST['notify_on_solve']) ? 1 : 0;

    if (!empty($input['id'])) {
        $config->update($input);
    } else {
        $input['name'] = 'default';
        $config->add($input);
    }

    Html::back();
}

$config = Config::getConfig();
$webhook_url = trim($CFG_GLPI['url_base'] ?? '', '/') . '/plugins/digisac/ajax/webhook.php';

echo "<div class='center'>";
echo "<form name='form' method='post' action='" . $_SERVER['PHP_SELF'] . "'>";
echo "<table class='tab_cadre_fixe'>";
echo "<tr><th colspan='2'>" . __('Digisac configuration', 'digisac') . "</th></tr>";

echo "<tr class='tab_bg_1'><td>" . __('Active', 'digisac') . "</td><td>";
Html::showCheckbox(['name' => 'is_active', 'checked' => (bool) $config['is_active']]);
echo "</td></tr>";

echo "<tr class='tab_bg_1'><td>" . __('Digisac API base URL', 'digisac') . "</td><td>";
echo Html::input('api_base_url', ['value' => $config['api_base_url'], 'size' => 60]);
echo "</td></tr>";

echo "<tr class='tab_bg_1'><td>" . __('API token', 'digisac') . "</td><td>";
echo Html::input('api_token', ['type' => 'password', 'value' => '', 'size' => 60,
    'placeholder' => empty($config['api_token']) ? '' : __('Leave empty to keep current value', 'digisac')]);
echo "</td></tr>";

echo "<tr class='tab_bg_1'><td>" . __('Webhook secret', 'digisac') . "</td><td>";
echo Html::input('webhook_secret', ['type' => 'text', 'value' => $config['webhook_secret'], 'size' => 60,
    'readonly' => 'readonly']);
$webhookSecretHint = __('Configure this exact value as the webhook token/secret on the Digisac side.', 'digisac');
echo "<p class='b'>{$webhookSecretHint}</p>";
echo "</td></tr>";

echo "<tr class='tab_bg_1'><td>" . __('Webhook URL to register in Digisac', 'digisac') . "</td><td>";
echo Html::input('webhook_url', ['value' => $webhook_url, 'size' => 60, 'readonly' => 'readonly']);
echo "</td></tr>";

echo "<tr class='tab_bg_1'><td>" . __('Default entity for created tickets', 'digisac') . "</td><td>";
Dropdown::show('Entity', ['name' => 'default_entities_id', 'value' => $config['default_entities_id']]);
echo "</td></tr>";

echo "<tr class='tab_bg_1'><td>" . __('Default category for created tickets', 'digisac') . "</td><td>";
Dropdown::show('ITILCategory', [
    'name'  => 'default_itilcategories_id',
    'value' => $config['default_itilcategories_id'],
]);
echo "</td></tr>";

$autoCreateUserLabel = __('Automatically create GLPI users for unmatched contacts', 'digisac');
echo "<tr class='tab_bg_1'><td>{$autoCreateUserLabel}</td><td>";
Html::showCheckbox(['name' => 'auto_create_user', 'checked' => (bool) $config['auto_create_user']]);
echo "</td></tr>";

echo "<tr class='tab_bg_1'><td>" . __('Notify via WhatsApp when a ticket is created', 'digisac') . "</td><td>";
Html::showCheckbox(['name' => 'notify_on_create', 'checked' => (bool) $config['notify_on_create']]);
echo "</td></tr>";

echo "<tr class='tab_bg_1'><td>" . __('Notify via WhatsApp on new followups', 'digisac') . "</td><td>";
Html::showCheckbox(['name' => 'notify_on_followup', 'checked' => (bool) $config['notify_on_followup']]);
echo "</td></tr>";

echo "<tr class='tab_bg_1'><td>" . __('Notify via WhatsApp when a ticket is solved', 'digisac') . "</td><td>";
Html::showCheckbox(['name' => 'notify_on_solve', 'checked' => (bool) $config['notify_on_solve']]);
echo "</td></tr>";

$outboundModeLabel = __('Outbound sending mechanism', 'digisac');
echo "<tr class='tab_bg_1'><td>{$outboundModeLabel}</td><td>";
Dropdown::showFromArray('outbound_mode', [
    'hooks'        => __('Direct hooks (default, already validated)', 'digisac'),
    'notification' => __('Native GLPI notification mode (experimental)', 'digisac'),
], ['value' => $config['outbound_mode']]);
echo "</td></tr>";

echo "<tr class='tab_bg_2'><td colspan='2' class='center'>";
echo Html::hidden('id', ['value' => $config['id']]);
echo Html::submit(__('Save', 'digisac'), ['name' => 'update']);
echo "</td></tr>";

echo "</table>";
Html::closeForm();
echo "</div>";

Html::footer();
