<?php

class PluginAuchanequipmentDropdownseed
{
    public static function seedDefaults(): void
    {
        global $DB;

        self::seedTable(
            PluginAuchanequipmentLabourtype::getTable(),
            [
                ['name' => __('Internal labour', 'auchanequipment'), 'comment' => 'internal'],
                ['name' => __('External labour', 'auchanequipment'), 'comment' => 'external'],
            ]
        );

        self::seedTable(
            PluginAuchanequipmentWarrantyanswer::getTable(),
            [
                ['name' => __('Yes', 'auchanequipment'), 'comment' => '1'],
                ['name' => __('No', 'auchanequipment'), 'comment' => '0'],
            ]
        );

        $replacedPartPath = dirname(__DIR__) . '/inc/replacedpart.class.php';
        if (!class_exists('PluginAuchanequipmentReplacedpart', false) && is_readable($replacedPartPath)) {
            require_once $replacedPartPath;
        }
        if (class_exists('PluginAuchanequipmentReplacedpart', false)) {
            PluginAuchanequipmentReplacedpart::seedDefaults();
        }
    }

    /**
     * Keep seeded dropdown labels aligned with the active GLPI language.
     * Only writes when the stored label differs (avoids UPDATE locks on every page).
     */
    public static function syncTranslatedLabels(): void
    {
        global $DB;

        $maps = [
            PluginAuchanequipmentLabourtype::getTable() => [
                'internal' => __('Internal labour', 'auchanequipment'),
                'external' => __('External labour', 'auchanequipment'),
            ],
            PluginAuchanequipmentWarrantyanswer::getTable() => [
                '1' => __('Yes', 'auchanequipment'),
                '0' => __('No', 'auchanequipment'),
            ],
        ];

        foreach ($maps as $table => $labelsByCode) {
            if (!$DB->tableExists($table)) {
                continue;
            }
            foreach ($labelsByCode as $code => $label) {
                $current = '';
                foreach ($DB->request([
                    'SELECT' => ['name'],
                    'FROM'   => $table,
                    'WHERE'  => ['comment' => $code],
                    'LIMIT'  => 1,
                ]) as $row) {
                    $current = (string) ($row['name'] ?? '');
                }
                if ($current === $label) {
                    continue;
                }
                $DB->update($table, ['name' => $label], ['comment' => $code]);
            }
        }
    }

    /**
     * @param array<int, array{name: string, comment: string}> $rows
     */
    private static function seedTable(string $table, array $rows): void
    {
        global $DB;

        if (!$DB->tableExists($table)) {
            return;
        }

        foreach ($rows as $row) {
            $code = $row['comment'];
            $iter = $DB->request([
                'FROM'  => $table,
                'WHERE' => ['comment' => $code],
                'LIMIT' => 1,
            ]);
            if (count($iter)) {
                continue;
            }
            $DB->insert($table, [
                'name'    => $row['name'],
                'comment' => $code,
            ]);
        }
    }
}
