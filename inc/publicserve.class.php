<?php

/**
 * Serve static plugin assets through PHP when the web server cannot route .js/.css from public/.
 */
class PluginAuchanequipmentPublicserve
{
    public static function send(string $relativePublicPath, string $contentType): void
    {
        $relative = ltrim(str_replace('\\', '/', $relativePublicPath), '/');
        if ($relative === '' || str_contains($relative, '..')) {
            self::notFound();
        }

        if (!preg_match('#^(js|css)/[A-Za-z0-9._-]+$#', $relative)) {
            self::notFound();
        }

        $publicRoot = dirname(__DIR__) . '/public';
        $path = $publicRoot . '/' . $relative;
        if (!is_readable($path)) {
            self::notFound();
        }

        $real = realpath($path);
        $rootReal = realpath($publicRoot);
        if ($real === false || $rootReal === false || !str_starts_with($real, $rootReal)) {
            self::notFound();
        }

        header('Content-Type: ' . $contentType . '; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        readfile($real);
        exit;
    }

    private static function notFound(): void
    {
        http_response_code(404);
        exit;
    }
}
