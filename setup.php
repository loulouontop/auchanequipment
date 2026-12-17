<?php
/**
 * Auchan Equipment Management plugin for GLPI 11.0.2.
 *
 * Week 2: FAR CSV import (Computers) from Setup → Plugins → Configure.
 *
 * @author    Lokmane Benaziza
 * @copyright 2026 Auchan Romania
 */

define('PLUGIN_AUCHANEQUIPMENT_VERSION', '2.0.10');
define('PLUGIN_AUCHANEQUIPMENT_MIN_GLPI', '11.0.0');
define('PLUGIN_AUCHANEQUIPMENT_MAX_GLPI', '11.9.99');

/**
 * Run install/seed/schema/state sync once per session (and after version bumps).
 * Avoids multi-query overhead on every ticket list/form page load.
 */
function plugin_auchanequipment_run_maintenance_once(): void
{
    global $DB;

    $key = 'plugin_auchanequipment_maint_' . PLUGIN_AUCHANEQUIPMENT_VERSION;
    if (!empty($_SESSION[$key])) {
        return;
    }
    $_SESSION[$key] = 1;

    if ((!$DB->tableExists('glpi_plugin_auchanequipment_computerfields')
            || !$DB->tableExists('glpi_plugin_auchanequipment_positions')
            || !$DB->tableExists('glpi_plugin_auchanequipment_resolutiontypes')
            || !$DB->tableExists('glpi_plugin_auchanequipment_sncategories')
            || !$DB->tableExists('glpi_plugin_auchanequipment_categorymanagers')
            || !$DB->tableExists('glpi_plugin_auchanequipment_pluginconfig'))
        && is_readable(__DIR__ . '/install/install.sql')) {
        plugin_auchanequipment_install();
    } elseif ($DB->tableExists('glpi_plugin_auchanequipment_labourtypes')
        && plugin_auchanequipment_load_dropdownseed()) {
        PluginAuchanequipmentDropdownseed::seedDefaults();
    }

    if ($DB->tableExists('glpi_plugin_auchanequipment_pluginconfig')) {
        PluginAuchanequipmentPluginconfig::seedDefaults();
    }
    if ($DB->tableExists('glpi_plugin_auchanequipment_computerfields')) {
        PluginAuchanequipmentComputerfield::ensureSchema();
    }
    if ($DB->tableExists('glpi_plugin_auchanequipment_ticketinterventions')) {
        PluginAuchanequipmentTicketintervention::ensureSchema();
    }
    if (class_exists('PluginAuchanequipmentReplacedpart', false)) {
        PluginAuchanequipmentReplacedpart::ensureSchema();
        PluginAuchanequipmentReplacedpart::seedDefaults();
    }

    if (class_exists('PluginAuchanequipmentPublicassets', false)
        && PluginAuchanequipmentPublicassets::getMisplacedLegacyFiles() !== []) {
        PluginAuchanequipmentPublicassets::syncLegacyAssetsToPublic();
    }

    if (class_exists('PluginAuchanequipmentComputerstatus', false)) {
        PluginAuchanequipmentComputerstatus::syncManagedStateVisibilities();
    }
}

function plugin_auchanequipment_bootstrap(): void
{
    static $loaded = false;
    if ($loaded) {
        return;
    }
    foreach ([
        'assetregistry',
        'computerfield',
        'entityhelper',
        'farcsvconfig',
        'position',
        'resolutiontype',
        'labourtype',
        'warrantyanswer',
        'replacedpart',
        'categoryreplacedpart',
        'ticketreplacedpart',
        'formui',
        'dropdownseed',
        'ticketintervention',
        'formhook',
        'formsn',
        'sncategory',
        'computersn',
        'tickethook',
        'computerstatus',
        'categorymanager',
        'urlhelper',
        'mailhelper',
        'managermailtemplate',
        'categorymanagernotify',
        'pluginconfig',
        'pluginlog',
        'publicassets',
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

/**
 * Load dropdown seed helper and its CommonDropdown dependencies (explicit require for UAT/Linux deploys).
 */
function plugin_auchanequipment_load_dropdownseed(): bool
{
    foreach (['labourtype', 'warrantyanswer', 'dropdownseed'] as $file) {
        $path = __DIR__ . '/inc/' . $file . '.class.php';
        if (!is_file($path)) {
            return false;
        }
        require_once $path;
    }

    return class_exists('PluginAuchanequipmentDropdownseed', false);
}

/**
 * Load Romanian (and other) PHP translation catalogs after GLPI loads plugin MO files.
 */
function plugin_auchanequipment_load_translations(): void
{
    global $TRANSLATE;

    $lang = (string) ($_SESSION['glpilanguage'] ?? 'en_GB');
    if ($lang === '') {
        $lang = 'en_GB';
    }

    if (isset($TRANSLATE) && !str_starts_with($lang, 'en')) {
        $phpfile = __DIR__ . '/locales/' . $lang . '.php';
        if (is_readable($phpfile)) {
            $TRANSLATE->addTranslationFile('phparray', $phpfile, 'auchanequipment', $lang);
        }
    }

    // Only rewrite seeded dropdown labels when the UI language changes.
    $syncedLang = (string) ($_SESSION['plugin_auchanequipment_dropdown_lang'] ?? '');
    if ($syncedLang === $lang) {
        return;
    }
    if (function_exists('plugin_auchanequipment_load_dropdownseed')
        && plugin_auchanequipment_load_dropdownseed()) {
        PluginAuchanequipmentDropdownseed::syncTranslatedLabels();
        $_SESSION['plugin_auchanequipment_dropdown_lang'] = $lang;
    }
}

function plugin_auchanequipment_post_init(): void
{
    plugin_auchanequipment_load_translations();
    plugin_auchanequipment_register_asset_hooks();
}

function plugin_auchanequipment_register_asset_hooks(): void
{
    global $PLUGIN_HOOKS;

    if (!Session::getLoginUserID()) {
        return;
    }

    plugin_auchanequipment_bootstrap();

    foreach (PluginAuchanequipmentComputerfield::getSupportedItemtypes() as $assetType) {
        if (isset($PLUGIN_HOOKS['item_add']['auchanequipment'][$assetType])) {
            continue;
        }

        $PLUGIN_HOOKS['pre_item_add']['auchanequipment'][$assetType]    = ['PluginAuchanequipmentFormhook', 'preAssetAdd'];
        $PLUGIN_HOOKS['pre_item_update']['auchanequipment'][$assetType] = ['PluginAuchanequipmentFormhook', 'preAssetUpdate'];
        $PLUGIN_HOOKS['item_add']['auchanequipment'][$assetType]       = ['PluginAuchanequipmentFormhook', 'postAssetAdd'];
        $PLUGIN_HOOKS['item_update']['auchanequipment'][$assetType]    = ['PluginAuchanequipmentFormhook', 'postAssetUpdate'];
        $PLUGIN_HOOKS['item_delete']['auchanequipment'][$assetType]    = ['PluginAuchanequipmentComputerfield', 'deleteForItem'];
        $PLUGIN_HOOKS['item_purge']['auchanequipment'][$assetType]     = ['PluginAuchanequipmentComputerfield', 'deleteForItem'];
    }

    Plugin::registerClass('PluginAuchanequipmentServicecard', [
        'addtabon' => PluginAuchanequipmentComputerfield::getSupportedItemtypes(),
    ]);
}

function plugin_init_auchanequipment(): void
{
    global $PLUGIN_HOOKS;

    $PLUGIN_HOOKS['csrf_compliant']['auchanequipment'] = true;
    $PLUGIN_HOOKS['post_init']['auchanequipment'] = 'plugin_auchanequipment_post_init';

    if (!Session::getLoginUserID()) {
        return;
    }

    plugin_auchanequipment_bootstrap();
    plugin_auchanequipment_run_maintenance_once();

    Plugin::registerClass('PluginAuchanequipmentPosition');
    Plugin::registerClass('PluginAuchanequipmentManagermailtemplate');
    Plugin::registerClass('PluginAuchanequipmentLabourtype');
    Plugin::registerClass('PluginAuchanequipmentWarrantyanswer');
    Plugin::registerClass('PluginAuchanequipmentResolutiontype');
    Plugin::registerClass('PluginAuchanequipmentReplacedpart');

    $PLUGIN_HOOKS['pre_item_form']['auchanequipment'] = [
        'PluginAuchanequipmentFormhook',
        'preItemForm',
    ];
    $PLUGIN_HOOKS['post_item_form']['auchanequipment'] = [
        'PluginAuchanequipmentFormhook',
        'postItemForm',
    ];

    $PLUGIN_HOOKS['pre_item_add']['auchanequipment'] = [
        'Ticket'       => ['PluginAuchanequipmentFormhook', 'preTicketAdd'],
        'ITILSolution' => ['PluginAuchanequipmentFormhook', 'preItilSolutionAdd'],
    ];
    $PLUGIN_HOOKS['pre_item_update']['auchanequipment'] = [
        'Ticket' => ['PluginAuchanequipmentFormhook', 'preTicketUpdate'],
    ];
    $PLUGIN_HOOKS['item_add']['auchanequipment'] = [
        'Ticket'      => ['PluginAuchanequipmentFormhook', 'postTicketAdd'],
        'Item_Ticket' => ['PluginAuchanequipmentFormhook', 'postItemTicketAdd'],
    ];
    $PLUGIN_HOOKS['item_update']['auchanequipment'] = [
        'Ticket' => ['PluginAuchanequipmentFormhook', 'postTicketUpdate'],
    ];
    $PLUGIN_HOOKS['item_delete']['auchanequipment'] = [
        'Ticket' => ['PluginAuchanequipmentTicketintervention', 'deleteForTicket'],
    ];
    $PLUGIN_HOOKS['item_purge']['auchanequipment'] = [
        'Ticket' => ['PluginAuchanequipmentTicketintervention', 'deleteForTicket'],
    ];

    // GLPI 11: hook paths are relative to plugin public/ (see PluginAuchanequipmentPublicassets).
    foreach (PluginAuchanequipmentPublicassets::getRegisteredAssets() as $asset) {
        if ($asset['type'] === 'js') {
            $PLUGIN_HOOKS['add_javascript']['auchanequipment'][] = $asset['hook'];
        } else {
            $PLUGIN_HOOKS['add_css']['auchanequipment'][] = $asset['hook'];
        }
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
        'author'         => 'Lokmane BENAZIZA',
        'license'        => 'Auchan RO',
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
    if (!class_exists('PluginAuchanequipmentPublicassets', false)) {
        $path = __DIR__ . '/inc/publicassets.class.php';
        if (is_readable($path)) {
            require_once $path;
        }
    }

    if (!class_exists('PluginAuchanequipmentPublicassets', false)) {
        return true;
    }

    $missing = PluginAuchanequipmentPublicassets::getMissingFiles();
    if ($missing === []) {
        return true;
    }

    $misplaced = PluginAuchanequipmentPublicassets::getMisplacedLegacyFiles();

    if ($verbose) {
        echo '<div class="alert alert-danger">';
        echo '<strong>' . htmlescape(__('Plugin public assets are missing on the server.', 'auchanequipment')) . '</strong><br>';
        if ($misplaced !== []) {
            echo htmlescape(
                __('Files were found in old js/ or css/ folders but GLPI 11 only serves public/js and public/css. Move or sync them, then open Asset deployment diagnostics.', 'auchanequipment')
            );
            echo '<ul class="mb-2 mt-2">';
            foreach ($misplaced as $file) {
                echo '<li><code>' . htmlescape($file) . '</code></li>';
            }
            echo '</ul>';
        } else {
            echo htmlescape(
                __('Copy the entire plugin public/ folder to the server. GLPI 11 serves JS/CSS from plugins/auchanequipment/public/.', 'auchanequipment')
            );
        }
        echo '<ul class="mb-0 mt-2">';
        foreach ($missing as $file) {
            echo '<li><code>' . htmlescape($file) . '</code></li>';
        }
        echo '</ul></div>';
    }

    return false;
}

if (is_readable(__DIR__ . '/hook.php')) {
    require_once __DIR__ . '/hook.php';
}
