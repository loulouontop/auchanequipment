<?php

/**
 * AJAX: validate serial number against supported GLPI asset types.
 * Public URL: /plugins/auchanequipment/sncheck.php
 */

$includes = dirname(__DIR__, 3) . '/inc/includes.php';
if (!is_readable($includes)) {
    header('HTTP/1.1 500 Internal Server Error');
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'reason' => 'bootstrap_failed']);
    exit;
}

include $includes;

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
