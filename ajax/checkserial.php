<?php

/**
 * AJAX: validate serial number against GLPI Computers (helpdesk / Phase 2).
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

$computer = PluginAuchanequipmentComputersn::findComputerBySerial($sn, $entityId);
if ($computer === null) {
    echo json_encode([
        'ok'      => false,
        'reason'  => 'not_found',
        'message' => PluginAuchanequipmentComputersn::getNotFoundMessage(),
    ]);
    exit;
}

echo json_encode([
    'ok'       => true,
    'computer' => PluginAuchanequipmentComputersn::buildAutofillPayload($computer),
]);
