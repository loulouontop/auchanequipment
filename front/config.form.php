<?php



/**

 * Setup → Plugins → Auchan Equipment → Configure : FAR CSV import + SN categories.

 */



use Glpi\Application\View\TemplateRenderer;



require_once dirname(__DIR__, 3) . '/inc/includes.php';

require_once dirname(__DIR__) . '/inc/farcsvimport.class.php';



plugin_auchanequipment_bootstrap();



global $CFG_GLPI;



Session::checkRight('config', READ);



$can_write   = Session::haveRight('config', UPDATE);

$can_import  = PluginAuchanequipmentFarcsvconfig::canImportAssetType(
    PluginAuchanequipmentFarcsvconfig::getAssetType()
);

$config_url  = $CFG_GLPI['root_doc'] . '/plugins/auchanequipment/front/config.form.php';



if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!$can_write) {

        Html::displayRightError();

        exit;

    }



    if (isset($_POST['save_service_card_settings'])) {
        $threshold = (float) ($_POST['repair_cost_threshold_percent'] ?? 0);
        PluginAuchanequipmentPluginconfig::saveRepairThresholdPercent($threshold);
        Session::addMessageAfterRedirect(
            __('Service card settings saved.', 'auchanequipment'),
            true,
            INFO
        );
        Html::redirect($config_url);
        exit;
    }

    if (isset($_POST['save_category_managers'])) {
        $rows = isset($_POST['category_managers']) && is_array($_POST['category_managers'])
            ? $_POST['category_managers']
            : [];
        PluginAuchanequipmentCategorymanager::saveMappingsFromPost($rows);
        Session::addMessageAfterRedirect(
            __('Category manager notifications saved.', 'auchanequipment'),
            true,
            INFO
        );
        Html::redirect($config_url);
        exit;
    }

    if (isset($_POST['save_sn_categories'])) {

        $ids = isset($_POST['sn_categories']) && is_array($_POST['sn_categories'])

            ? $_POST['sn_categories']

            : [];

        PluginAuchanequipmentSncategory::saveMonitoredCategoryIds($ids);

        Session::addMessageAfterRedirect(

            __('Serial number categories saved.', 'auchanequipment'),

            true,

            INFO

        );

        Html::redirect($config_url);

        exit;

    }

    if (isset($_POST['load_default_replaced_parts'])) {
        $seed = PluginAuchanequipmentReplacedpart::loadDefaultParts(true);
        if (!$seed['table_exists']) {
            Session::addMessageAfterRedirect(
                __('Could not create the replaced parts table. Check plugin_auchanequipment.log.', 'auchanequipment'),
                false,
                ERROR
            );
        } elseif ($seed['inserted'] > 0) {
            Session::addMessageAfterRedirect(
                sprintf(
                    __('Default replaced parts loaded (%1$d added, %2$d total).', 'auchanequipment'),
                    $seed['inserted'],
                    $seed['after']
                ),
                true,
                INFO
            );
        } elseif ($seed['after'] > 0) {
            Session::addMessageAfterRedirect(
                __('Default replaced parts are already present.', 'auchanequipment'),
                true,
                INFO
            );
        } else {
            Session::addMessageAfterRedirect(
                __('Could not load default replaced parts. Check plugin_auchanequipment.log.', 'auchanequipment'),
                false,
                ERROR
            );
        }
        Html::redirect($config_url . '#auchan-replaced-parts-config');
        exit;
    }

    if (isset($_POST['add_replaced_part'])) {
        $name = trim((string) ($_POST['new_replaced_part_name'] ?? ''));
        if ($name === '') {
            Session::addMessageAfterRedirect(
                __('Please enter a part name.', 'auchanequipment'),
                false,
                ERROR
            );
        } else {
            $partId = PluginAuchanequipmentReplacedpart::addPartByName($name);
            Session::addMessageAfterRedirect(
                $partId > 0
                    ? __('Replaced part added.', 'auchanequipment')
                    : __('Could not add the replaced part.', 'auchanequipment'),
                true,
                $partId > 0 ? INFO : ERROR
            );
        }
        Html::redirect($config_url . '#auchan-replaced-parts-config');
        exit;
    }

    if (isset($_POST['update_replaced_part'])) {
        $partId = (int) ($_POST['replaced_part_id'] ?? 0);
        $name = trim((string) ($_POST['replaced_part_name'] ?? ''));
        if ($name === '') {
            Session::addMessageAfterRedirect(
                __('Please enter a part name.', 'auchanequipment'),
                false,
                ERROR
            );
        } else {
            $ok = PluginAuchanequipmentReplacedpart::renamePartById($partId, $name);
            Session::addMessageAfterRedirect(
                $ok
                    ? __('Replaced part updated.', 'auchanequipment')
                    : __('Could not update the replaced part.', 'auchanequipment'),
                true,
                $ok ? INFO : ERROR
            );
        }
        Html::redirect($config_url . '#auchan-replaced-parts-config');
        exit;
    }

    if (isset($_POST['delete_replaced_part'])) {
        $partId = (int) ($_POST['delete_replaced_part'] ?? 0);
        $ok = PluginAuchanequipmentReplacedpart::deletePartById($partId);
        Session::addMessageAfterRedirect(
            $ok
                ? __('Replaced part removed.', 'auchanequipment')
                : __('Could not remove the replaced part.', 'auchanequipment'),
            true,
            $ok ? INFO : ERROR
        );
        Html::redirect($config_url . '#auchan-replaced-parts-config');
        exit;
    }

    if (isset($_POST['save_category_replaced_parts'])) {
        $categoryId = (int) ($_POST['replaced_parts_category_id'] ?? 0);
        $partIds = isset($_POST['replaced_parts']) && is_array($_POST['replaced_parts'])
            ? $_POST['replaced_parts']
            : [];
        if ($categoryId <= 0) {
            Session::addMessageAfterRedirect(
                __('Please select a category.', 'auchanequipment'),
                false,
                ERROR
            );
        } else {
            PluginAuchanequipmentCategoryreplacedpart::savePartsForCategory($categoryId, $partIds);
            Session::addMessageAfterRedirect(
                __('Replaced parts for category saved.', 'auchanequipment'),
                true,
                INFO
            );
        }
        Html::redirect($config_url . '#auchan-replaced-parts-config');
        exit;
    }



    if (isset($_POST['save_far_csv_mappings'])) {
        $rows = isset($_POST['far_csv_mappings']) && is_array($_POST['far_csv_mappings'])
            ? $_POST['far_csv_mappings']
            : [];
        $assetType = (string) ($_POST['far_csv_asset_type'] ?? PluginAuchanequipmentFarcsvconfig::DEFAULT_ASSET_TYPE);
        PluginAuchanequipmentFarcsvconfig::saveImportSettingsFromPost($rows, $assetType);
        Session::addMessageAfterRedirect(
            __('FAR CSV field mappings saved.', 'auchanequipment'),
            true,
            INFO
        );
        Html::redirect($config_url);
        exit;
    }

    if (isset($_POST['import_far'])) {
        if (isset($_POST['far_csv_mappings']) && is_array($_POST['far_csv_mappings'])) {
            $assetType = (string) ($_POST['far_csv_asset_type'] ?? PluginAuchanequipmentFarcsvconfig::DEFAULT_ASSET_TYPE);
            PluginAuchanequipmentFarcsvconfig::saveImportSettingsFromPost($_POST['far_csv_mappings'], $assetType);
        }

        $importAssetType = PluginAuchanequipmentFarcsvconfig::getAssetType();
        if (!PluginAuchanequipmentFarcsvconfig::canImportAssetType($importAssetType)) {
            Html::displayRightError();
            exit;
        }

        if (!isset($_FILES['farcsv']) || !is_array($_FILES['farcsv']) || (int) ($_FILES['farcsv']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {

            Session::addMessageAfterRedirect(__('Please choose a CSV file.', 'auchanequipment'), false, ERROR);

            Html::redirect($config_url);

            exit;

        }



        $tmp    = (string) ($_FILES['farcsv']['tmp_name'] ?? '');

        $entity = PluginAuchanequipmentEntityhelper::resolveImportEntityId();



        $result = PluginAuchanequipmentFarCsvImport::importFromPath($tmp, $entity);

        $_SESSION['plugin_auchanequipment_last_import'] = $result;



        $summary = sprintf(
            __('Import finished. Created: %1$d, updated: %2$d, skipped: %3$d. New models: %4$d, new locations: %5$d.', 'auchanequipment'),
            $result['created'],
            $result['updated'],
            $result['skipped'],
            $result['models_created'] ?? 0,
            $result['locations_created'] ?? 0
        );
        if (!empty($result['errors'])) {
            $summary .= ' ' . implode(' ', array_slice($result['errors'], 0, 3));
        }

        Session::addMessageAfterRedirect(
            $summary,
            true,
            !empty($result['errors']) ? WARNING : INFO
        );

        Html::redirect($config_url);

        exit;

    }

}



Html::header(

    __('Auchan Equipment - configuration', 'auchanequipment'),

    $_SERVER['PHP_SELF'],

    'config',

    'plugins'

);



$monitored     = PluginAuchanequipmentSncategory::getMonitoredCategoryIds();

$allCategories = PluginAuchanequipmentSncategory::getAllItilCategories();

$lastImport    = $_SESSION['plugin_auchanequipment_last_import'] ?? null;

$importResult  = is_array($lastImport) ? $lastImport : null;

$activeEntityId   = PluginAuchanequipmentEntityhelper::resolveImportEntityId();
$activeEntityName = PluginAuchanequipmentEntityhelper::getEntityDisplayName($activeEntityId);

$configWarnings = [];

if ($monitored === []) {

    $configWarnings[] = __(

        'Serial number validation is disabled until you select at least one category below.',

        'auchanequipment'

    );

}

if ($can_write && !$can_import) {
    $configWarnings[] = sprintf(
        __('You do not have permission to create %s assets; FAR CSV import is disabled.', 'auchanequipment'),
        PluginAuchanequipmentFarcsvconfig::getAssetTypeChoices()[PluginAuchanequipmentFarcsvconfig::getAssetType()]
            ?? PluginAuchanequipmentFarcsvconfig::getAssetType()
    );
}

if (!PluginAuchanequipmentMailhelper::isSmtpConfigured()) {

    $configWarnings[] = sprintf(

        __(
            'SMTP is not configured in GLPI (Setup → Notifications → Email follow-ups). Manager notification emails are written to the log stub instead of being sent: %s',
            'auchanequipment'
        ),
        PluginAuchanequipmentMailhelper::getLogStubPath()
    );

}



echo '<div class="container-fluid pt-2 pb-3">';



PluginAuchanequipmentReplacedpart::ensureSchema();
$replacedPartsSeed = PluginAuchanequipmentReplacedpart::seedDefaults();
$allReplacedParts = PluginAuchanequipmentReplacedpart::getAllParts();
if ($allReplacedParts === [] && !empty($replacedPartsSeed['table_exists'])) {
    // Automatic empty-catalog seed failed; try forcing missing defaults once on page load.
    $replacedPartsSeed = PluginAuchanequipmentReplacedpart::loadDefaultParts(true);
    $allReplacedParts = PluginAuchanequipmentReplacedpart::getAllParts();
}
$replacedPartsByCategory = PluginAuchanequipmentCategoryreplacedpart::getMappingsForForm();
$selectedReplacedPartsCategory = 0;
if ($monitored !== []) {
    $selectedReplacedPartsCategory = (int) $monitored[0];
} elseif ($allCategories !== []) {
    $selectedReplacedPartsCategory = (int) array_key_first($allCategories);
}
if (empty($replacedPartsSeed['table_exists'])) {
    $configWarnings[] = __(
        'Replaced parts table is missing. Open this page again or click “Load default parts”. If it persists, check plugin_auchanequipment.log.',
        'auchanequipment'
    );
} elseif ($allReplacedParts === []) {
    $configWarnings[] = __(
        'No replaced parts found. Click “Load default parts” in the Replaced parts section.',
        'auchanequipment'
    );
}

TemplateRenderer::getInstance()->display('@auchanequipment/config.form.html.twig', [

    'missing_public_assets' => PluginAuchanequipmentPublicassets::getMissingFiles(),
    'misplaced_legacy_assets' => PluginAuchanequipmentPublicassets::getMisplacedLegacyFiles(),

    'can_write'          => $can_write,

    'can_import'         => $can_import,

    'service_card_action_url' => $config_url,

    'repair_threshold'        => PluginAuchanequipmentPluginconfig::getRepairThresholdPercent(),

    'service_card_csrf_token' => Session::getNewCSRFToken(),

    'sn_action_url'      => $config_url,

    'manager_action_url' => $config_url,

    'import_action_url'  => $config_url,

    'replaced_parts_action_url' => $config_url,

    'sn_csrf_token'      => Session::getNewCSRFToken(),

    'manager_csrf_token' => Session::getNewCSRFToken(),

    'import_csrf_token'  => Session::getNewCSRFToken(),

    'replaced_parts_csrf_token' => Session::getNewCSRFToken(),

    'monitored_ids'      => $monitored,

    'all_categories'     => $allCategories,

    'all_users'          => PluginAuchanequipmentCategorymanager::getActiveUsersWithEmail(),

    'manager_rows'       => PluginAuchanequipmentCategorymanager::getMappingsForForm(),

    'all_replaced_parts' => $allReplacedParts,

    'replaced_parts_by_category' => $replacedPartsByCategory,

    'selected_replaced_parts_category' => $selectedReplacedPartsCategory,

    'replaced_parts_table_exists' => !empty($replacedPartsSeed['table_exists']),

    'plugin_version' => PLUGIN_AUCHANEQUIPMENT_VERSION,

    'active_entity_id'   => $activeEntityId,
    'active_entity_name' => $activeEntityName,
    'far_csv_asset_type'        => PluginAuchanequipmentFarcsvconfig::getAssetType(),
    'far_csv_asset_type_choices'=> PluginAuchanequipmentFarcsvconfig::getAssetTypeChoices(),
    'far_csv_field_choices'     => PluginAuchanequipmentFarcsvconfig::getAssetFieldChoices(),
    'far_csv_choices_by_type'   => PluginAuchanequipmentFarcsvconfig::getAllAssetFieldChoices(),
    'far_csv_mapping_rows'      => PluginAuchanequipmentFarcsvconfig::getMappingsForForm(),

    'config_warnings'    => $configWarnings,

    'smtp_configured'    => PluginAuchanequipmentMailhelper::isSmtpConfigured(),

    'mail_log_stub_path' => PluginAuchanequipmentMailhelper::getLogStubPath(),

    'import_result'      => $importResult,

]);



echo '</div>';



Html::footer();


