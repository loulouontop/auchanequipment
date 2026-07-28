<?php

/**
 * JSON deployment diagnostics for plugin public assets.
 * URL: /plugins/auchanequipment/debug-assets.php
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

Session::checkRight('config', READ);

header('Content-Type: application/json; charset=utf-8');

$copied = PluginAuchanequipmentPublicassets::syncLegacyAssetsToPublic();

echo json_encode([
    'ok'       => true,
    'copied'   => $copied,
    'report'   => PluginAuchanequipmentPublicassets::buildDiagnosticReport(),
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
