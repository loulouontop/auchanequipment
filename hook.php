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



    if (is_readable(__DIR__ . '/inc/dropdownseed.class.php')) {

        require_once __DIR__ . '/inc/dropdownseed.class.php';

        PluginAuchanequipmentDropdownseed::seedDefaults();

    }

    if (is_readable(__DIR__ . '/inc/pluginconfig.class.php')) {
        require_once __DIR__ . '/inc/pluginconfig.class.php';
        PluginAuchanequipmentPluginconfig::seedDefaults();
    }

    return true;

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

