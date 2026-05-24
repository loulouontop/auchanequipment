<?php

class PluginAuchanequipmentDropdownseed
{
    public static function seedDefaults(): void
    {
        global $DB;

        self::seedTable(
            PluginAuchanequipmentSolutiontype::getTable(),
            [
                ['name' => __('Repair', 'auchanequipment'), 'comment' => 'repair'],
                ['name' => __('Replacement', 'auchanequipment'), 'comment' => 'replacement'],
                ['name' => __('Inspection', 'auchanequipment'), 'comment' => 'inspection'],
                ['name' => __('Other', 'auchanequipment'), 'comment' => 'other'],
            ]
        );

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
                ['name' => __('Yes'), 'comment' => '1'],
                ['name' => __('No'), 'comment' => '0'],
            ]
        );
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
