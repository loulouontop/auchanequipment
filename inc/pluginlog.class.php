<?php

/**
 * Dedicated log file for the Auchan Equipment plugin (GLPI_LOG_DIR/plugin_auchanequipment.log).
 */
class PluginAuchanequipmentPluginlog
{
    public const LOG_FILE = 'plugin_auchanequipment';

    public static function log(string $message, string $level = 'INFO'): void
    {
        $line = sprintf(
            "[%s] [%s] %s\n",
            date('Y-m-d H:i:s'),
            strtoupper($level),
            $message
        );
        Toolbox::logInFile(self::LOG_FILE, $line);
    }

    public static function info(string $message): void
    {
        self::log($message, 'INFO');
    }

    public static function warning(string $message): void
    {
        self::log($message, 'WARNING');
    }

    public static function error(string $message): void
    {
        self::log($message, 'ERROR');
    }

    public static function exception(Throwable $e, string $context = ''): void
    {
        $prefix = $context !== '' ? $context . ': ' : '';
        self::error($prefix . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    }
}
