<?php

/**
 * Verify GLPI 11 public assets are present on disk (required for JS/CSS/SN check).
 */
class PluginAuchanequipmentPublicassets
{
    /**
     * Paths relative to the plugin root. GLPI serves them as /plugins/auchanequipment/{path without public/}.
     *
     * @return list<string>
     */
    public static function getRequiredRelativePaths(): array
    {
        return [
            'public/js/sn-success-ui.js',
            'public/js/ticket-sn.js',
            'public/js/form-sn.js',
            'public/js/form-sn-config.php',
            'public/js/custom-fields.js',
            'public/css/custom-fields.css',
            'public/css/helpdesk-sn.css',
            'public/sncheck.php',
        ];
    }

    /**
     * @return list<string> Missing paths (empty = deployment OK)
     */
    public static function getMissingFiles(): array
    {
        $root = dirname(__DIR__);
        $missing = [];

        foreach (self::getRequiredRelativePaths() as $relative) {
            if (!is_readable($root . '/' . $relative)) {
                $missing[] = $relative;
            }
        }

        return $missing;
    }

    public static function isDeploymentOk(): bool
    {
        return self::getMissingFiles() === [];
    }
}
