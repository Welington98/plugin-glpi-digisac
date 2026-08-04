<?php

/**
 * Digisac plugin - configuration page.
 */

use GlpiPlugin\Digisac\Client\DigisacApiException;
use GlpiPlugin\Digisac\Client\DigisacClient;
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
    if (empty($input['api_token'])) {
        // Password-style field is always rendered blank ("Leave empty to
        // keep current value"); don't let an empty submit wipe the stored
        // token on every unrelated settings save.
        unset($input['api_token']);
    }
    // Html::showCheckbox() always emits a same-name hidden "0" fallback
    // ahead of the actual checkbox, so isset($_POST[...]) is always true
    // whether checked or not - the checkbox's own value only shows up if
    // it was checked (the browser omits unchecked checkboxes), and PHP
    // keeps the last of two same-name fields, so $_POST[...] itself already
    // holds the correct "0"/"1" string. Check its value, not just isset().
    $input['is_active'] = !empty($_POST['is_active']) ? 1 : 0;
    $input['inbound_enabled'] = !empty($_POST['inbound_enabled']) ? 1 : 0;
    $input['department_filter_enabled'] = !empty($_POST['department_filter_enabled']) ? 1 : 0;
    // Dropdown::showFromArray(..., ['multiple' => true]) emits a same-name
    // hidden "" fallback ahead of the <select multiple>, same trick as
    // checkboxes above - when nothing is selected, $_POST[...] is the
    // string "" rather than an array, so it must be normalized here too.
    $input['allowed_department_ids'] = is_array($_POST['allowed_department_ids'] ?? null)
        ? $_POST['allowed_department_ids']
        : [];
    $input['auto_create_user'] = !empty($_POST['auto_create_user']) ? 1 : 0;
    $input['notify_on_create'] = !empty($_POST['notify_on_create']) ? 1 : 0;
    $input['notify_on_followup'] = !empty($_POST['notify_on_followup']) ? 1 : 0;
    $input['notify_on_solve'] = !empty($_POST['notify_on_solve']) ? 1 : 0;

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
$embed_url = trim($CFG_GLPI['url_base'] ?? '', '/') . '/plugins/digisac/front/embed_contact.php?secret='
    . $config['embed_secret'] . '&contact_id={{contactId}}&user_id={{userId}}';

echo "<div class='center'>";
// $_SERVER['PHP_SELF'] resolves to the wrong path under GLPI 11's
// Symfony-based routing (legacy front files are require()'d dynamically,
// not executed as the literal requested script), which silently posted
// this form to "/" instead of back to this page. Use a fixed, known-good
// path instead.
echo "<form name='form' method='post' action='/plugins/digisac/front/config.php'>";
echo "<table class='tab_cadre_fixe'>";
echo "<tr><th colspan='2'>" . __('Digisac configuration', 'digisac') . "</th></tr>";

echo "<tr class='tab_bg_1'><td>" . __('Active', 'digisac') . "</td><td>";
Html::showCheckbox(['name' => 'is_active', 'checked' => (bool) $config['is_active']]);
echo "</td></tr>";

echo "<tr class='tab_bg_1'><td>" . __('Receive and process incoming messages', 'digisac') . "</td><td>";
Html::showCheckbox(['name' => 'inbound_enabled', 'checked' => (bool) $config['inbound_enabled']]);
// phpcs:ignore Generic.Files.LineLength -- translatable string, kept as a single literal for gettext
$inboundHint = __('Turn off to use this plugin only to send GLPI notifications via WhatsApp, without creating tickets from incoming messages.', 'digisac');
echo "<p class='b'>{$inboundHint}</p>";
echo "</td></tr>";

echo "<tr class='tab_bg_1'><td>" . __('Digisac API base URL', 'digisac') . "</td><td>";
echo Html::input('api_base_url', ['value' => $config['api_base_url'], 'size' => 60]);
echo "</td></tr>";

echo "<tr class='tab_bg_1'><td>" . __('API token', 'digisac') . "</td><td>";
echo Html::input('api_token', ['type' => 'password', 'value' => '', 'size' => 60,
    'placeholder' => empty($config['api_token']) ? '' : __('Leave empty to keep current value', 'digisac')]);
echo "</td></tr>";

echo "<tr class='tab_bg_1'><td>" . __('Digisac connection (service) ID', 'digisac') . "</td><td>";
echo Html::input('service_id', ['value' => $config['service_id'], 'size' => 60]);
// phpcs:ignore Generic.Files.LineLength -- translatable string, kept as a single literal for gettext
$serviceIdHint = __('Required to look up contacts by phone number and to send messages. Found in Digisac under the WhatsApp connection/channel settings.', 'digisac');
echo "<p class='b'>{$serviceIdHint}</p>";
echo "</td></tr>";

echo "<tr class='tab_bg_1'><td>" . __('Filter automatic ticket creation by department', 'digisac') . "</td><td>";
Html::showCheckbox([
    'name'    => 'department_filter_enabled',
    'checked' => (bool) $config['department_filter_enabled'],
]);
// phpcs:ignore Generic.Files.LineLength -- translatable string, kept as a single literal for gettext
$departmentFilterHint = __('When enabled, only messages from the departments selected below automatically create a ticket. Others can still be created manually from the sidebar embed.', 'digisac');
echo "<p class='b'>{$departmentFilterHint}</p>";

try {
    $client = new DigisacClient($config['api_base_url'], $config['api_token']);
    $departments = $client->getDepartments();
    $departments = $departments['data'] ?? $departments;
} catch (DigisacApiException $e) {
    $departments = [];
}

if (empty($departments)) {
    // phpcs:ignore Generic.Files.LineLength -- translatable string, kept as a single literal for gettext
    echo "<p class='b'>" . __('Could not load departments from Digisac. Save your API settings first.', 'digisac') . "</p>";
} else {
    $departmentOptions = [];
    foreach ($departments as $department) {
        $departmentId = $department['id'] ?? $department['departmentId'] ?? null;
        if ($departmentId === null) {
            continue;
        }
        $departmentOptions[$departmentId] = $department['name'] ?? $department['departmentName'] ?? $departmentId;
    }

    Dropdown::showFromArray('allowed_department_ids', $departmentOptions, [
        'values'   => $config['allowed_department_ids'],
        'multiple' => true,
        'width'    => '100%',
    ]);
}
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

echo "<tr class='tab_bg_1'><td>" . __('Embed secret', 'digisac') . "</td><td>";
echo Html::input('embed_secret', ['type' => 'text', 'value' => $config['embed_secret'], 'size' => 60,
    'readonly' => 'readonly']);
echo "</td></tr>";

echo "<tr class='tab_bg_1'><td>" . __('Sidebar embed URL to register in Digisac', 'digisac') . "</td><td>";
echo Html::input('embed_url', ['value' => $embed_url, 'size' => 60, 'readonly' => 'readonly']);
// phpcs:ignore Generic.Files.LineLength -- translatable string, kept as a single literal for gettext
$embedUrlHint = __('Register this URL under Digisac\'s "Contato - barra lateral" (Contact - sidebar) integration to show the contact GLPI tickets next to the conversation.', 'digisac');
echo "<p class='b'>{$embedUrlHint}</p>";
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
