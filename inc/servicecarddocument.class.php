<?php

/**
 * Attach generated service card PDF files to GLPI Documents and link them to assets.
 */
class PluginAuchanequipmentServicecarddocument
{
    public static function attachToAsset(CommonDBTM $asset, string $filepath, string $displayName): int
    {
        if (!is_readable($filepath)) {
            PluginAuchanequipmentPluginlog::error('attachToAsset: file not readable: ' . $filepath);
            return 0;
        }

        $basename = PluginAuchanequipmentServicecardpdf::sanitizeUploadBasename($displayName);
        $tmpPath  = GLPI_TMP_DIR . DIRECTORY_SEPARATOR . $basename;

        if (!self::stagePdfInTmpDir($filepath, $tmpPath)) {
            PluginAuchanequipmentPluginlog::error('attachToAsset: failed to stage PDF in GLPI_TMP_DIR.');
            return 0;
        }

        $entityId = (int) ($asset->fields['entities_id'] ?? ($_SESSION['glpiactive_entity'] ?? 0));
        $document = new Document();
        $input    = [
            'name'        => $basename,
            'entities_id' => $entityId,
            '_filename'   => [$basename],
            'itemtype'    => $asset::getType(),
            'items_id'    => (int) $asset->getID(),
        ];

        PluginAuchanequipmentPluginlog::info(
            sprintf(
                'Attaching service card PDF to asset %s #%d (%s, %d bytes)',
                $asset::getType(),
                (int) $asset->getID(),
                $basename,
                (int) filesize($tmpPath)
            )
        );

        if (!$document->add($input)) {
            PluginAuchanequipmentPluginlog::error('Document::add failed for service card PDF.');
            @unlink($tmpPath);

            return 0;
        }

        $documentsId = (int) $document->getID();
        if ($documentsId <= 0) {
            PluginAuchanequipmentPluginlog::error('Document created but has no ID.');
            return 0;
        }

        PluginAuchanequipmentPluginlog::info(
            sprintf(
                'Service card document #%d linked to asset %s #%d.',
                $documentsId,
                $asset::getType(),
                (int) $asset->getID()
            )
        );

        return $documentsId;
    }

    /** @deprecated Use attachToAsset() */
    public static function attachToComputer(Computer $computer, string $filepath, string $displayName): int
    {
        return self::attachToAsset($computer, $filepath, $displayName);
    }

    /**
     * GLPI expects the upload in GLPI_TMP_DIR under a safe basename.
     * Skip copy when the PDF was already written there (same path).
     */
    private static function stagePdfInTmpDir(string $sourcePath, string $tmpPath): bool
    {
        if (!is_readable($sourcePath)) {
            return false;
        }

        $sourceReal = realpath($sourcePath);
        $tmpReal    = is_file($tmpPath) ? realpath($tmpPath) : false;

        if ($sourceReal !== false && $tmpReal !== false && $sourceReal === $tmpReal) {
            return true;
        }

        if (is_file($tmpPath)) {
            @unlink($tmpPath);
        }

        return copy($sourcePath, $tmpPath) && is_readable($tmpPath);
    }

    public static function getDownloadUrl(int $documentsId): string
    {
        global $CFG_GLPI;

        return rtrim((string) ($CFG_GLPI['root_doc'] ?? ''), '/')
            . '/front/document.send.php?docid=' . $documentsId;
    }

    /**
     * @return array<int, array{id: int, name: string, date: string, url: string, download_url: string}>
     */
    public static function getServiceCardDocumentsForAsset(string $itemtype, int $itemsId): array
    {
        global $DB;

        $resolved = PluginAuchanequipmentAssetregistry::resolveItemtype($itemtype);
        if ($resolved === null || $itemsId <= 0 || !$DB->tableExists(Document::getTable())) {
            return [];
        }

        $def = PluginAuchanequipmentFarcsvconfig::getAssetDefinition($resolved);
        $hookItemtype = (string) ($def['itemtype'] ?? $resolved);

        $rows = [];

        foreach ($DB->request([
            'SELECT' => [
                'glpi_documents.id',
                'glpi_documents.name',
                'glpi_documents.date_creation',
                'glpi_documents.filename',
            ],
            'FROM'   => 'glpi_documents_items',
            'INNER JOIN' => [
                'glpi_documents' => [
                    'ON' => [
                        'glpi_documents_items' => 'documents_id',
                        'glpi_documents'       => 'id',
                    ],
                ],
            ],
            'WHERE'  => [
                'glpi_documents_items.itemtype' => $hookItemtype,
                'glpi_documents_items.items_id' => $itemsId,
                ['OR' => [
                    ['glpi_documents.name' => ['LIKE', 'ServiceCard_%']],
                    ['glpi_documents.name' => ['LIKE', 'Service_card_%']],
                ]],
            ],
            'ORDER'  => ['glpi_documents.date_creation DESC'],
            'LIMIT'  => 20,
        ]) as $row) {
            $id = (int) ($row['id'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $rows[] = [
                'id'           => $id,
                'name'         => (string) ($row['name'] ?? ''),
                'date'         => Html::convDateTime((string) ($row['date_creation'] ?? '')),
                'url'          => Document::getFormURLWithID($id),
                'download_url' => self::getDownloadUrl($id),
            ];
        }

        return $rows;
    }

    /** @deprecated Use getServiceCardDocumentsForAsset() */
    public static function getServiceCardDocumentsForComputer(int $computersId): array
    {
        return self::getServiceCardDocumentsForAsset('Computer', $computersId);
    }
}
