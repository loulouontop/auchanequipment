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

    plugin_auchanequipment_clear_translation_cache();

    if (is_readable(__DIR__ . '/inc/publicassets.class.php')) {
        require_once __DIR__ . '/inc/publicassets.class.php';
        if (class_exists('PluginAuchanequipmentPublicassets', false)) {
            PluginAuchanequipmentPublicassets::syncLegacyAssetsToPublic();
        }
    }

    return true;

}

function plugin_auchanequipment_upgrade($version): bool
{
    global $DB;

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

    global $DB;



    foreach ([

        'glpi_plugin_auchanequipment_ticketinterventions',

        'glpi_plugin_auchanequipment_computerfields',

        'glpi_plugin_auchanequipment_warrantyanswers',

        'glpi_plugin_auchanequipment_labourtypes',

        'glpi_plugin_auchanequipment_solutiontypes',

        'glpi_plugin_auchanequipment_positions',

        'glpi_plugin_auchanequipment_ticketfields',

        'glpi_plugin_auchanequipment_managernotifications',
        'glpi_plugin_auchanequipment_categorymanagers',
        'glpi_plugin_auchanequipment_sncategories',
        'glpi_plugin_auchanequipment_pluginconfig',

    ] as $table) {

        if ($DB->tableExists($table)) {

            $DB->dropTable($table, true);

        }

    }



    return true;

}



function plugin_auchanequipment_getDatabaseRelations(): array
{
    // Do not list 1:1 plugin tables here: GLPI would set FK to 0 on delete and hit UNIQUE(computers_id).
    return [];
}

