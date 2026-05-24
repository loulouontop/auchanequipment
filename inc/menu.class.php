<?php

/**
 * Setup → Configuration → Auchan Equipment (FAR import).
 */

class PluginAuchanequipmentMenu extends CommonGLPI
{
    public static $rightname = 'config';

    public static function getIcon(): string
    {
        return 'ti ti-file-upload';
    }

    public static function getMenuName(): string
    {
        return __('Auchan Equipment', 'auchanequipment');
    }

    public static function getMenuContent(): array|false
    {
        global $CFG_GLPI;

        if (!Session::haveRight(self::$rightname, READ)) {
            return false;
        }

        return [
            'title' => self::getMenuName(),
            'page'  => $CFG_GLPI['root_doc'] . '/plugins/auchanequipment/front/config.form.php',
            'icon'  => self::getIcon(),
        ];
    }
}
