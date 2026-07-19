<?php

/**
 * Inline client config for GLPI Forms serial-number UI.
 * Served from public/ as /plugins/auchanequipment/js/form-sn-config.php
 */

$includes = dirname(__DIR__, 4) . '/inc/includes.php';
if (!is_readable($includes)) {
    header('HTTP/1.1 500 Internal Server Error');
    header('Content-Type: application/javascript; charset=utf-8');
    echo 'window.AUCHAN_FORM_SN = {enabled:false,monitoredIds:[],forcedShow:false};';
    exit;
}

include $includes;

header('Content-Type: application/javascript; charset=utf-8');

if (!Session::getLoginUserID()) {
    echo 'window.AUCHAN_FORM_SN = {enabled:false,monitoredIds:[],forcedShow:false};';
    exit;
}

plugin_auchanequipment_bootstrap();

$formsId = 0;
if (!empty($_SERVER['HTTP_REFERER']) && preg_match('#Form/Render/(\d+)#i', (string) $_SERVER['HTTP_REFERER'], $m)) {
    $formsId = (int) $m[1];
} elseif (!empty($_SERVER['REQUEST_URI']) && preg_match('#Form/Render/(\d+)#i', (string) $_SERVER['REQUEST_URI'], $m)) {
    $formsId = (int) $m[1];
}

echo 'window.AUCHAN_FORM_SN = ' . json_encode(
    PluginAuchanequipmentFormsn::getClientConfig($formsId),
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) . ';';
