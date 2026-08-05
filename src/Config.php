<?php

namespace GlpiPlugin\Digisac;

use CommonDBTM;
use CommonGLPI;
use GlpiPlugin\Digisac\Util\Secret;
use GlpiPlugin\Digisac\Util\UrlValidator;
use Html;
use Profile;
use Session;

/**
 * Digisac plugin configuration (connection settings, default entity /
 * category / type for auto-created tickets, notification toggles).
 */
class Config extends CommonDBTM
{
    public static $rightname = 'plugin_digisac_config';

    public static function getTable($classname = null)
    {
        return 'glpi_plugin_digisac_configs';
    }

    public static function getTypeName($nb = 0)
    {
        return __('Digisac configuration', 'digisac');
    }

    public static function getIcon()
    {
        return 'ti ti-settings';
    }

    public static function canCreate(): bool
    {
        return static::canUpdate();
    }

    /**
     * Exposes the "plugin_digisac_config" right on a "Digisac" tab of the
     * Profile edit form (Administration > Profiles), since plugin rights
     * are not part of GLPI's core rights matrix.
     */
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if ($item::class !== Profile::class || !Profile::canView()) {
            return '';
        }

        return self::createTabEntry(__('Digisac', 'digisac'));
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tab = '', $withtemplate = 0)
    {
        if ($item::class !== Profile::class) {
            return true;
        }

        $canedit = Session::haveRightsOr('profile', [CREATE, UPDATE, PURGE]);

        if ($canedit) {
            echo "<form method='post' action='" . htmlescape(Profile::getFormURL()) . "'>";
            echo Html::hidden('id', ['value' => $item->getID()]);
            echo Html::hidden('_glpi_csrf_token', ['value' => Session::getNewCSRFToken()]);
        }

        $item->displayRightsChoiceMatrix(
            [
                [
                    'itemtype' => self::class,
                    'label'    => __('Digisac configuration', 'digisac'),
                    'field'    => self::$rightname,
                ],
            ],
            [
                'canedit' => $canedit,
                'title'   => __('Digisac', 'digisac'),
            ]
        );

        if ($canedit) {
            echo "<div class='card-body d-flex flex-row-reverse'>";
            echo Html::submit(_x('button', 'Save'), ['name' => 'update']);
            echo "</div>";
            echo "</form>";
        }

        return true;
    }

    /**
     * Fetch the (single, MVP) configuration row, creating a default one
     * on first access, with secrets decrypted.
     *
     * @return array
     */
    public static function getConfig(): array
    {
        global $DB;

        $iterator = $DB->request(['FROM' => self::getTable(), 'LIMIT' => 1]);

        if (count($iterator) === 0) {
            return self::getDefaults();
        }

        $config = $iterator->current();
        $config['api_token'] = Secret::decrypt($config['api_token'] ?? null);
        $config['webhook_secret'] = Secret::decrypt($config['webhook_secret'] ?? null);
        $config['embed_secret'] = Secret::decrypt($config['embed_secret'] ?? null);
        $decodedDepartments = json_decode($config['allowed_department_ids'] ?? '', true);
        $config['allowed_department_ids'] = is_array($decodedDepartments) ? $decodedDepartments : [];

        return $config;
    }

    private static function getDefaults(): array
    {
        return [
            'id'                          => 0,
            'name'                        => 'default',
            'entities_id'                 => 0,
            'is_recursive'                => 1,
            'api_base_url'                => '',
            'api_token'                   => '',
            'service_id'                  => '',
            'webhook_secret'              => '',
            'embed_secret'                => '',
            'department_filter_enabled'   => 0,
            'allowed_department_ids'      => [],
            'default_entities_id'         => 0,
            'default_itilcategories_id'   => 0,
            'default_type'                => 1,
            'requester_fallback_users_id' => 0,
            'auto_create_user'            => 0,
            'notify_on_create'            => 1,
            'notify_on_followup'          => 1,
            'notify_on_solve'             => 1,
            'is_active'                   => 0,
            'inbound_enabled'             => 1,
            'outbound_mode'               => 'notification',
        ];
    }

    /**
     * @return array|false false aborts the add/update (e.g. unsafe URL).
     */
    public function prepareInputForAdd($input)
    {
        return $this->prepareInput($input);
    }

    /**
     * @return array|false false aborts the add/update (e.g. unsafe URL).
     */
    public function prepareInputForUpdate($input)
    {
        return $this->prepareInput($input);
    }

    private function prepareInput(array $input): array|false
    {
        if (!empty($input['api_base_url']) && !UrlValidator::isSafeHttpsUrl($input['api_base_url'])) {
            Session::addMessageAfterRedirect(
                __('Digisac API base URL must be a public, resolvable HTTPS address.', 'digisac'),
                false,
                ERROR
            );
            return false;
        }

        if (isset($input['allowed_department_ids']) && is_array($input['allowed_department_ids'])) {
            $input['allowed_department_ids'] = json_encode(array_values($input['allowed_department_ids']));
        }

        return $this->encryptSecrets($input);
    }

    private function encryptSecrets(array $input): array
    {
        if (isset($input['api_token']) && $input['api_token'] !== '') {
            $input['api_token'] = Secret::encrypt($input['api_token']);
        }

        if (isset($input['webhook_secret'])) {
            if ($input['webhook_secret'] === '') {
                // Auto-generate a secret the first time it's left empty.
                $input['webhook_secret'] = bin2hex(random_bytes(32));
            }
            $input['webhook_secret'] = Secret::encrypt($input['webhook_secret']);
        }

        if (isset($input['embed_secret'])) {
            if ($input['embed_secret'] === '') {
                // Auto-generate a secret the first time it's left empty.
                $input['embed_secret'] = bin2hex(random_bytes(32));
            }
            $input['embed_secret'] = Secret::encrypt($input['embed_secret']);
        }

        return $input;
    }
}
