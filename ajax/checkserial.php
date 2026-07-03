<?php

/**
 * AJAX: validate serial number against all supported GLPI asset types.
 */

include('../../../inc/includes.php');

plugin_auchanequipment_bootstrap();

Session::checkLoginUser();

header('Content-Type: application/json; charset=utf-8');

$sn = trim((string) ($_REQUEST['sn'] ?? ''));
if ($sn === '') {
    echo json_encode(['ok' => false, 'reason' => 'empty']);
    exit;
}

$entityId = (int) ($_REQUEST['entities_id'] ?? ($_SESSION['glpiactive_entity'] ?? 0));

$asset = PluginAuchanequipmentComputersn::findAssetBySerial($sn, $entityId);
if ($asset === null) {
    echo json_encode([
        'ok'      => false,
        'reason'  => 'not_found',
        'message' => PluginAuchanequipmentComputersn::getNotFoundMessage(),
    ]);
    exit;
}

$payload = PluginAuchanequipmentComputersn::buildAutofillPayload($asset);

echo json_encode([
    'ok'       => true,
    'asset'    => $payload,
    'computer' => $payload,
]);
