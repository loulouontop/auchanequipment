<?php

/**
 * Generate service card PDF and attach to Computer documents.
 */

require_once dirname(__DIR__, 3) . '/inc/includes.php';

plugin_auchanequipment_bootstrap();

Session::checkLoginUser();

$computersId = (int) ($_GET['computers_id'] ?? $_GET['id'] ?? 0);
if ($computersId <= 0) {
    PluginAuchanequipmentPluginlog::warning('Service card export called without computers_id.');
    Html::displayErrorAndDie(__('Invalid item.', 'auchanequipment'));
}

$computer = new Computer();
if (!$computer->getFromDB($computersId) || !$computer->can($computersId, READ)) {
    PluginAuchanequipmentPluginlog::warning(sprintf('Service card export denied for computer #%d.', $computersId));
    Html::displayRightError();
}

try {
    $card = PluginAuchanequipmentServicecard::buildForComputer($computersId);
    if ($card === null) {
        throw new RuntimeException('Computer not found.');
    }

    $filename = PluginAuchanequipmentServicecardpdf::buildFilename($card);
    $filepath = PluginAuchanequipmentServicecardpdf::buildToTempFile($computersId, $filename);

    $docId = PluginAuchanequipmentServicecarddocument::attachToComputer($computer, $filepath, $filename);

    if ($docId > 0) {
        Session::addMessageAfterRedirect(
            __('Service card PDF generated and added to documents.', 'auchanequipment'),
            true,
            INFO
        );
        PluginAuchanequipmentPluginlog::info(
            sprintf('Service card export OK: document #%d for computer #%d.', $docId, $computersId)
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
