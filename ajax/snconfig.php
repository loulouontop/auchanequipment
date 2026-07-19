<?php

/**
 * JSON config for GLPI Forms serial-number UI.
 */

include('../../../inc/includes.php');

plugin_auchanequipment_bootstrap();

Session::checkLoginUser();

header('Content-Type: application/json; charset=utf-8');

$formsId = (int) ($_REQUEST['forms_id'] ?? 0);

echo json_encode(
    PluginAuchanequipmentFormsn::getClientConfig($formsId),
    JSON_UNESCAPED_UNICODE
);
