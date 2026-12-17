<?php

function plugin_auchanequipment_install(array $params = []): bool

{

    global $DB;



    $sqlFile = __DIR__ . '/install/install.sql';

    if (is_readable($sqlFile)) {

        foreach (explode(';', (string) file_get_contents($sqlFile)) as $query) {

            $query = trim($query);

            if ($query !== '') {

                $DB->doQuery($query);

            }

        }

    }



    if (function_exists('plugin_auchanequipment_load_dropdownseed')
        && plugin_auchanequipment_load_dropdownseed()) {
        PluginAuchanequipmentDropdownseed::seedDefaults();
    }

    if (is_readable(__DIR__ . '/inc/pluginconfig.class.php')) {
        require_once __DIR__ . '/inc/pluginconfig.class.php';
        PluginAuchanequipmentPluginconfig::seedDefaults();
    }

    foreach (['replacedpart', 'categoryreplacedpart', 'ticketreplacedpart'] as $file) {
        $path = __DIR__ . '/inc/' . $file . '.class.php';
        if (is_readable($path)) {
            require_once $path;
        }
    }
    if (class_exists('PluginAuchanequipmentReplacedpart', false)) {
        PluginAuchanequipmentReplacedpart::ensureSchema();
        PluginAuchanequipmentReplacedpart::seedDefaults();
    }

    plugin_auchanequipment_clear_translation_cache();

    if (is_readable(__DIR__ . '/inc/publicassets.class.php')) {
        require_once __DIR__ . '/inc/publicassets.class.php';
        if (class_exists('PluginAuchanequipmentPublicassets', false)) {
            PluginAuchanequipmentPublicassets::syncLegacyAssetsToPublic();
        }
    }

    if (defined('PLUGIN_AUCHANEQUIPMENT_VERSION') && $DB->tableExists('glpi_plugins')) {
        $DB->updateOrInsert(
            'glpi_plugins',
            [
                'version' => PLUGIN_AUCHANEQUIPMENT_VERSION,
            ],
            [
                'directory' => 'auchanequipment',
            ]
        );
    }

    return true;

}

function plugin_auchanequipment_upgrade($version): bool
{
    global $DB;

    if (defined('PLUGIN_AUCHANEQUIPMENT_VERSION') && $DB->tableExists('glpi_plugins')) {
        $DB->updateOrInsert(
            'glpi_plugins',
            [
                'version' => PLUGIN_AUCHANEQUIPMENT_VERSION,
                'state'   => 1,
            ],
            [
                'directory' => 'auchanequipment',
            ]
        );
    }

    if (is_readable(__DIR__ . '/install/install.sql')) {
        foreach (explode(';', (string) file_get_contents(__DIR__ . '/install/install.sql')) as $query) {
            $query = trim($query);
            if ($query !== '') {
                $DB->doQuery($query);
            }
        }
    }

    if (function_exists('plugin_auchanequipment_load_dropdownseed')
        && plugin_auchanequipment_load_dropdownseed()) {
        PluginAuchanequipmentDropdownseed::seedDefaults();
    }

    if (is_readable(__DIR__ . '/inc/pluginconfig.class.php')) {
        require_once __DIR__ . '/inc/pluginconfig.class.php';
        if (class_exists('PluginAuchanequipmentPluginconfig', false)) {
            PluginAuchanequipmentPluginconfig::seedDefaults();
        }
    }

    if (is_readable(__DIR__ . '/inc/computerfield.class.php')) {
        require_once __DIR__ . '/inc/computerfield.class.php';
        if (class_exists('PluginAuchanequipmentComputerfield', false)
            && $DB->tableExists('glpi_plugin_auchanequipment_computerfields')) {
            PluginAuchanequipmentComputerfield::ensureSchema();
        }
    }

    if (is_readable(__DIR__ . '/inc/ticketintervention.class.php')) {
        require_once __DIR__ . '/inc/ticketintervention.class.php';
        if (class_exists('PluginAuchanequipmentTicketintervention', false)
            && $DB->tableExists('glpi_plugin_auchanequipment_ticketinterventions')) {
            PluginAuchanequipmentTicketintervention::ensureSchema();
        }
    }

    foreach (['replacedpart', 'categoryreplacedpart', 'ticketreplacedpart'] as $file) {
        $path = __DIR__ . '/inc/' . $file . '.class.php';
        if (is_readable($path)) {
            require_once $path;
        }
    }
    if (class_exists('PluginAuchanequipmentReplacedpart', false)) {
        PluginAuchanequipmentReplacedpart::ensureSchema();
        PluginAuchanequipmentReplacedpart::seedDefaults();
    }

    if (is_readable(__DIR__ . '/inc/computerstatus.class.php')) {
        require_once __DIR__ . '/inc/computerstatus.class.php';
        if (class_exists('PluginAuchanequipmentComputerstatus', false)) {
            PluginAuchanequipmentComputerstatus::syncManagedStateVisibilities();
        }
    }

    plugin_auchanequipment_clear_translation_cache();

    if (is_readable(__DIR__ . '/inc/publicassets.class.php')) {
        require_once __DIR__ . '/inc/publicassets.class.php';
        if (class_exists('PluginAuchanequipmentPublicassets', false)) {
            PluginAuchanequipmentPublicassets::syncLegacyAssetsToPublic();
        }
    }

    return true;
}

function plugin_auchanequipment_clear_translation_cache(): void
{
    if (!class_exists(\Glpi\Cache\CacheManager::class, false)) {
        return;
    }

    try {
        (new \Glpi\Cache\CacheManager())->getTranslationsCacheInstance()->clear();
    } catch (Throwable) {
        // Ignore cache backend issues during upgrade.
    }
}

function plugin_auchanequipment_uninstall(): bool
{
    // Intentionally keep all tables and data intact so reinstallation or upgrade preserves existing records.
    plugin_auchanequipment_clear_translation_cache();
    return true;
}



function plugin_auchanequipment_getDatabaseRelations(): array
{
    // Do not list 1:1 plugin tables here: GLPI would set FK to 0 on delete and hit UNIQUE(computers_id).
    return [];
}

