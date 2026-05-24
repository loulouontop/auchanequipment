<?php
/**
 * Auchan Equipment Management plugin for GLPI 11.0.2.
 *
 * Week 2: FAR CSV import (Computers) from Setup → Plugins → Configure.
 *
 * @author    Lokmane Benaziza
 * @copyright 2026 Auchan Romania
 */

define('PLUGIN_AUCHANEQUIPMENT_VERSION', '1.0.0');
define('PLUGIN_AUCHANEQUIPMENT_MIN_GLPI', '11.0.0');
define('PLUGIN_AUCHANEQUIPMENT_MAX_GLPI', '11.9.99');

function plugin_auchanequipment_bootstrap(): void
{
    static $loaded = false;
    if ($loaded) {
        return;
    }
    foreach ([
        'formui',
        'entityhelper',
        'farcsvconfig',
        'position',
        'solutiontype',
        'labourtype',
        'warrantyanswer',
        'dropdownseed',
        'computerfield',
        'ticketintervention',
        'formhook',
        'sncategory',
        'computersn',
        'helpdesktickethook',
        'formconfig',
        'formanswerhook',
        'computerstatus',
        'categorymanager',
        'urlhelper',
        'categorymanagernotify',
        'mailhelper',
        'pluginconfig',
        'pluginlog',
        'servicecard',
        'servicecardpdf',
        'servicecarddocument',
    ] as $file) {
        $path = __DIR__ . '/inc/' . $file . '.class.php';
        if (is_readable($path)) {
            require_once $path;
        }
    }
    $loaded = true;
}

function plugin_init_auchanequipment(): void
{
    global $PLUGIN_HOOKS, $DB;

    $PLUGIN_HOOKS['csrf_compliant']['auchanequipment'] = true;

    if (!Session::getLoginUserID()) {
        return;
    }

    plugin_auchanequipment_bootstrap();

    if ((!$DB->tableExists('glpi_plugin_auchanequipment_computerfields')
            || !$DB->tableExists('glpi_plugin_auchanequipment_positions')
            || !$DB->tableExists('glpi_plugin_auchanequipment_solutiontypes')
            || !$DB->tableExists('glpi_plugin_auchanequipment_sncategories')
            || !$DB->tableExists('glpi_plugin_auchanequipment_categorymanagers')
            || !$DB->tableExists('glpi_plugin_auchanequipment_pluginconfig'))
        && is_readable(__DIR__ . '/install/install.sql')) {
        plugin_auchanequipment_install();
    } elseif ($DB->tableExists('glpi_plugin_auchanequipment_solutiontypes')) {
        PluginAuchanequipmentDropdownseed::seedDefaults();
    }

    if ($DB->tableExists('glpi_plugin_auchanequipment_pluginconfig')) {
        PluginAuchanequipmentPluginconfig::seedDefaults();
    }

    Plugin::registerClass('PluginAuchanequipmentPosition');
    Plugin::registerClass('PluginAuchanequipmentServicecard', ['addtabon' => ['Computer']]);
    Plugin::registerClass('PluginAuchanequipmentSolutiontype');
    Plugin::registerClass('PluginAuchanequipmentLabourtype');
    Plugin::registerClass('PluginAuchanequipmentWarrantyanswer');

    $PLUGIN_HOOKS['post_item_form']['auchanequipment'] = [
        'PluginAuchanequipmentFormhook',
        'postItemForm',
    ];

    $PLUGIN_HOOKS['pre_item_add']['auchanequipment'] = [
        'Computer' => ['PluginAuchanequipmentFormhook', 'preComputerAdd'],
        'Ticket'   => ['PluginAuchanequipmentFormhook', 'preTicketAdd'],
    ];
    $PLUGIN_HOOKS['pre_item_update']['auchanequipment'] = [
        'Computer' => ['PluginAuchanequipmentFormhook', 'preComputerUpdate'],
        'Ticket'   => ['PluginAuchanequipmentFormhook', 'preTicketUpdate'],
    ];
    $PLUGIN_HOOKS['item_add']['auchanequipment'] = [
        'Computer'    => ['PluginAuchanequipmentFormhook', 'postComputerAdd'],
        'Ticket'      => ['PluginAuchanequipmentFormhook', 'postTicketAdd'],
        'Item_Ticket' => ['PluginAuchanequipmentFormhook', 'postItemTicketAdd'],
    ];
    if (class_exists(\Glpi\Form\AnswersSet::class)) {
        $PLUGIN_HOOKS['item_add']['auchanequipment'][\Glpi\Form\AnswersSet::class] = [
            'PluginAuchanequipmentComputerstatus',
            'postAnswerSetAdd',
        ];
    }
    $PLUGIN_HOOKS['item_update']['auchanequipment'] = [
        'Computer' => ['PluginAuchanequipmentFormhook', 'postComputerUpdate'],
        'Ticket'   => ['PluginAuchanequipmentFormhook', 'postTicketUpdate'],
    ];
    $PLUGIN_HOOKS['item_delete']['auchanequipment'] = [
        'Computer' => ['PluginAuchanequipmentComputerfield', 'deleteForComputer'],
        'Ticket'   => ['PluginAuchanequipmentTicketintervention', 'deleteForTicket'],
    ];
    $PLUGIN_HOOKS['item_purge']['auchanequipment'] = [
        'Computer' => ['PluginAuchanequipmentComputerfield', 'deleteForComputer'],
        'Ticket'   => ['PluginAuchanequipmentTicketintervention', 'deleteForTicket'],
    ];

    if (Session::getCurrentInterface() === 'central') {
        $PLUGIN_HOOKS['add_javascript']['auchanequipment'][] = 'js/custom-fields.js';
        $PLUGIN_HOOKS['add_css']['auchanequipment'][] = 'css/custom-fields.css';
    }
    if (Session::haveRight('config', UPDATE)) {
        $PLUGIN_HOOKS['config_page']['auchanequipment'] = 'front/config.form.php';
    }

    if (Session::haveRight('config', READ) && is_readable(__DIR__ . '/inc/menu.class.php')) {
        require_once __DIR__ . '/inc/menu.class.php';
        $PLUGIN_HOOKS['menu_toadd']['auchanequipment'] = [
            'config' => PluginAuchanequipmentMenu::class,
        ];
    }

}

function plugin_version_auchanequipment(): array
{
    return [
        'name'           => 'Auchan Equipment Management',
        'version'        => PLUGIN_AUCHANEQUIPMENT_VERSION,
        'author'         => 'Lokmane Benaziza',
        'license'        => 'Proprietary',
        'homepage'       => '',
        'minGlpiVersion' => PLUGIN_AUCHANEQUIPMENT_MIN_GLPI,
        'requirements'   => [
            'glpi' => [
                'min' => PLUGIN_AUCHANEQUIPMENT_MIN_GLPI,
                'max' => PLUGIN_AUCHANEQUIPMENT_MAX_GLPI,
            ],
            'php' => ['min' => '8.1'],
        ],
    ];
}

function plugin_auchanequipment_check_prerequisites(): bool
{
    if (version_compare(GLPI_VERSION, PLUGIN_AUCHANEQUIPMENT_MIN_GLPI, 'lt')) {
        echo 'GLPI ' . PLUGIN_AUCHANEQUIPMENT_MIN_GLPI . ' or higher is required.';
        return false;
    }
    return true;
}

function plugin_auchanequipment_check_config(bool $verbose = false): bool
{
    return true;
}

if (is_readable(__DIR__ . '/hook.php')) {
    require_once __DIR__ . '/hook.php';
}
