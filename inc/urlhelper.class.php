<?php

/**
 * Build absolute GLPI URLs using the live request host or configured url_base.
 */
class PluginAuchanequipmentUrlhelper
{
    public static function getApplicationOrigin(): string
    {
        global $CFG_GLPI;

        if (!empty($_SERVER['HTTP_HOST'])) {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
                ? 'https'
                : 'http';

            return $scheme . '://' . $_SERVER['HTTP_HOST'];
        }

        if (!empty($CFG_GLPI['url_base'])) {
            $parsed = parse_url((string) $CFG_GLPI['url_base']);
            if (!empty($parsed['host'])) {
                $scheme = $parsed['scheme'] ?? 'http';
                $port   = isset($parsed['port']) ? ':' . $parsed['port'] : '';

                return $scheme . '://' . $parsed['host'] . $port;
            }
        }

        return 'http://localhost';
    }

    public static function getAbsoluteUrl(string $path): string
    {
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }

        if ($path === '') {
            return self::getApplicationOrigin();
        }

        if ($path[0] !== '/') {
            $path = '/' . $path;
        }

        return rtrim(self::getApplicationOrigin(), '/') . $path;
    }

    public static function itemFormUrl(string $itemtype, int $id): string
    {
        if ($id <= 0 || !is_a($itemtype, CommonGLPI::class, true)) {
            return '';
        }

        return self::getAbsoluteUrl($itemtype::getFormURLWithID($id, true));
    }
}
