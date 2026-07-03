<?php

/**
 * Generate service card PDF and attach to asset documents.
 */

require_once dirname(__DIR__, 3) . '/inc/includes.php';

plugin_auchanequipment_bootstrap();

Session::checkLoginUser();

$itemtype = trim((string) ($_GET['itemtype'] ?? ''));
$itemsId  = (int) ($_GET['items_id'] ?? $_GET['computers_id'] ?? $_GET['id'] ?? 0);

if ($itemtype === '' && $itemsId > 0) {
    $itemtype = 'Computer';
}

if ($itemsId <= 0 || $itemtype === '') {
    PluginAuchanequipmentPluginlog::warning('Service card export called without itemtype/items_id.');
    Html::displayErrorAndDie(__('Invalid item.', 'auchanequipment'));
}

$asset = PluginAuchanequipmentTickethook::loadAsset($itemtype, $itemsId);
if ($asset === null || !$asset->can($itemsId, READ)) {
    PluginAuchanequipmentPluginlog::warning(
        sprintf('Service card export denied for asset %s #%d.', $itemtype, $itemsId)
    );
    Html::displayRightError();
}

try {
    $resolved = PluginAuchanequipmentAssetregistry::resolveItemtype($itemtype) ?? $itemtype;
    $card = PluginAuchanequipmentServicecard::buildForAsset($resolved, $itemsId);
    if ($card === null) {
        throw new RuntimeException('Asset not found.');
    }

    $filename = PluginAuchanequipmentServicecardpdf::buildFilename($card);
    $filepath = PluginAuchanequipmentServicecardpdf::buildToTempFile($resolved, $itemsId, $filename);

    $docId = PluginAuchanequipmentServicecarddocument::attachToAsset($asset, $filepath, $filename);

    if ($docId > 0) {
        Session::addMessageAfterRedirect(
            __('Service card PDF generated and added to documents.', 'auchanequipment'),
            true,
            INFO
        );
        PluginAuchanequipmentPluginlog::info(
            sprintf('Service card export OK: document #%d for asset %s #%d.', $docId, $resolved, $itemsId)
        );
    } else {
        Session::addMessageAfterRedirect(
            __('Service card PDF was created but could not be attached to documents. See plugin_auchanequipment.log.',
                'auchanequipment'),
            false,
            WARNING
        );
    }

    @unlink($filepath);
} catch (Throwable $e) {
    PluginAuchanequipmentPluginlog::exception($e, 'Service card export');
    Session::addMessageAfterRedirect(
        __('Service card export failed. See plugin_auchanequipment.log for details.', 'auchanequipment'),
        false,
        ERROR
    );
}

Html::back();
