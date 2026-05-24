<?php

/**
 * Plugin key/value configuration (repair threshold, etc.).
 */
class PluginAuchanequipmentPluginconfig extends CommonDBTM
{
    public static $rightname = 'config';

    public const KEY_REPAIR_THRESHOLD = 'repair_cost_threshold_percent';

    public const DEFAULT_REPAIR_THRESHOLD = 30.0;

    public static function getTable($classname = null): string
    {
        return 'glpi_plugin_auchanequipment_pluginconfig';
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        global $DB;

        if (!$DB->tableExists(self::getTable())) {
            return $default;
        }

        foreach ($DB->request([
            'SELECT' => ['value'],
            'FROM'   => self::getTable(),
            'WHERE'  => ['name' => $key],
            'LIMIT'  => 1,
        ]) as $row) {
            return (string) ($row['value'] ?? $default);
        }

        return $default;
    }

    public static function set(string $key, string $value): bool
    {
        global $DB;

        if (!$DB->tableExists(self::getTable())) {
            return false;
        }

        $existing = 0;
        foreach ($DB->request([
            'SELECT' => ['id'],
            'FROM'   => self::getTable(),
            'WHERE'  => ['name' => $key],
            'LIMIT'  => 1,
        ]) as $row) {
            $existing = (int) ($row['id'] ?? 0);
        }

        if ($existing > 0) {
            return (bool) $DB->update(
                self::getTable(),
                ['value' => $value],
                ['id' => $existing]
            );
        }

        return (bool) $DB->insert(self::getTable(), [
            'name'  => $key,
            'value' => $value,
        ]);
    }

    public static function getRepairThresholdPercent(): float
    {
        $raw = self::get(self::KEY_REPAIR_THRESHOLD, (string) self::DEFAULT_REPAIR_THRESHOLD);

        $value = (float) $raw;
        if ($value <= 0) {
            return self::DEFAULT_REPAIR_THRESHOLD;
        }

        return min(100.0, $value);
    }

    public static function saveRepairThresholdPercent(float $percent): void
    {
        if ($percent <= 0) {
            $percent = self::DEFAULT_REPAIR_THRESHOLD;
        }
        if ($percent > 100) {
            $percent = 100.0;
        }

        self::set(self::KEY_REPAIR_THRESHOLD, (string) round($percent, 2));
    }

    public static function seedDefaults(): void
    {
        if (self::get(self::KEY_REPAIR_THRESHOLD) === null) {
            self::saveRepairThresholdPercent(self::DEFAULT_REPAIR_THRESHOLD);
        }
    }
}
