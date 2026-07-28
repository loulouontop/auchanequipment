<?php

/**
 * GLPI 11 public asset registry, sync, and deployment diagnostics.
 *
 * Hook paths in setup.php are relative to the plugin public/ directory.
 * Disk paths below are relative to the plugin root.
 */
class PluginAuchanequipmentPublicassets
{
    /**
     * @return list<array{type: string, hook: string, disk: string, legacy: string|null}>
     */
    public static function getRegisteredAssets(): array
    {
        return [
            ['type' => 'js',  'hook' => 'js/sn-success-ui.php',   'disk' => 'public/js/sn-success-ui.js',   'wrapper' => 'public/js/sn-success-ui.php',   'legacy' => 'js/sn-success-ui.js'],
            ['type' => 'js',  'hook' => 'js/ticket-sn.php',       'disk' => 'public/js/ticket-sn.js',       'wrapper' => 'public/js/ticket-sn.php',       'legacy' => 'js/ticket-sn.js'],
            ['type' => 'js',  'hook' => 'js/form-sn-config.php',  'disk' => 'public/js/form-sn-config.php', 'wrapper' => 'public/js/form-sn-config.php',  'legacy' => null],
            ['type' => 'js',  'hook' => 'js/form-sn.php',         'disk' => 'public/js/form-sn.js',         'wrapper' => 'public/js/form-sn.php',         'legacy' => 'js/form-sn.js'],
            ['type' => 'js',  'hook' => 'js/custom-fields.php',   'disk' => 'public/js/custom-fields.js',   'wrapper' => 'public/js/custom-fields.php',   'legacy' => 'js/custom-fields.js'],
            ['type' => 'css', 'hook' => 'css/custom-fields.php',  'disk' => 'public/css/custom-fields.css', 'wrapper' => 'public/css/custom-fields.php',  'legacy' => 'css/custom-fields.css'],
            ['type' => 'css', 'hook' => 'css/helpdesk-sn.php',    'disk' => 'public/css/helpdesk-sn.css',   'wrapper' => 'public/css/helpdesk-sn.php',    'legacy' => 'css/helpdesk-sn.css'],
        ];
    }

    /**
     * @return list<string>
     */
    public static function getRequiredRelativePaths(): array
    {
        $paths = [];
        foreach (self::getRegisteredAssets() as $asset) {
            $paths[] = $asset['disk'];
            if (!empty($asset['wrapper'])) {
                $paths[] = $asset['wrapper'];
            }
        }
        $paths[] = 'public/sncheck.php';
        $paths[] = 'public/css/servicecard.php';
        $paths[] = 'public/css/servicecard.css';
        $paths[] = 'inc/publicserve.class.php';

        return array_values(array_unique($paths));
    }

    public static function getPluginRoot(): string
    {
        return dirname(__DIR__);
    }

    public static function getPublicRoot(): string
    {
        return self::getPluginRoot() . '/public';
    }

    /**
     * @return list<string> Missing public/ paths
     */
    public static function getMissingFiles(): array
    {
        $missing = [];

        foreach (self::getRequiredRelativePaths() as $relative) {
            if (!is_readable(self::getPluginRoot() . '/' . $relative)) {
                $missing[] = $relative;
            }
        }

        return $missing;
    }

    public static function isDeploymentOk(): bool
    {
        return self::getMissingFiles() === [];
    }

    /**
     * Copy assets from legacy plugin-root js/ css/ into public/ when needed.
     *
     * @return list<string> Files copied into public/
     */
    public static function syncLegacyAssetsToPublic(): array
    {
        $root = self::getPluginRoot();
        $copied = [];

        foreach (self::getRegisteredAssets() as $asset) {
            $publicPath = $root . '/' . $asset['disk'];
            if (is_readable($publicPath)) {
                continue;
            }

            $legacy = $asset['legacy'] ?? null;
            if ($legacy === null) {
                continue;
            }

            $legacyPath = $root . '/' . $legacy;
            if (!is_readable($legacyPath)) {
                continue;
            }

            $dir = dirname($publicPath);
            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                continue;
            }

            if (@copy($legacyPath, $publicPath)) {
                $copied[] = $asset['disk'];
            }
        }

        return $copied;
    }

    /**
     * @return list<string> Legacy paths that exist while public/ is missing (wrong deploy layout)
     */
    public static function getMisplacedLegacyFiles(): array
    {
        $root = self::getPluginRoot();
        $misplaced = [];

        foreach (self::getRegisteredAssets() as $asset) {
            $publicPath = $root . '/' . $asset['disk'];
            if (is_readable($publicPath)) {
                continue;
            }

            $legacy = $asset['legacy'] ?? null;
            if ($legacy === null) {
                continue;
            }

            if (is_readable($root . '/' . $legacy)) {
                $misplaced[] = $legacy;
            }
        }

        return $misplaced;
    }

    /**
     * @return array<string, mixed>
     */
    public static function buildDiagnosticReport(): array
    {
        global $CFG_GLPI;

        $root = self::getPluginRoot();
        $rootDoc = rtrim((string) ($CFG_GLPI['root_doc'] ?? ''), '/');
        $urlBase = rtrim((string) ($CFG_GLPI['url_base'] ?? ''), '/');

        $phpDir = null;
        $webDir = null;
        if (class_exists('Plugin', false)) {
            $phpDir = Plugin::getPhpDir('auchanequipment');
            if (method_exists('Plugin', 'getWebDir')) {
                $webDir = Plugin::getWebDir('auchanequipment');
            }
        }

        $assets = [];
        foreach (self::getRegisteredAssets() as $asset) {
            $publicAbs = $root . '/' . $asset['disk'];
            $legacyAbs = $asset['legacy'] !== null ? $root . '/' . $asset['legacy'] : null;
            $urlPath = '/plugins/auchanequipment/' . $asset['hook'];
            $url = ($urlBase !== '' ? $urlBase : $rootDoc) . $urlPath;

            $row = [
                'type'           => $asset['type'],
                'hook_path'      => $asset['hook'],
                'source_disk'    => $asset['disk'],
                'wrapper_disk'   => $asset['wrapper'] ?? null,
                'legacy_disk'    => $asset['legacy'],
                'public_exists'  => is_readable($publicAbs),
                'wrapper_exists' => !empty($asset['wrapper']) && is_readable($root . '/' . $asset['wrapper']),
                'legacy_exists'  => $legacyAbs !== null && is_readable($legacyAbs),
                'public_size'    => is_readable($publicAbs) ? (int) filesize($publicAbs) : 0,
                'public_mtime'   => is_readable($publicAbs) ? (int) filemtime($publicAbs) : 0,
                'url'            => $url,
                'http_status'    => null,
                'http_ok'        => null,
            ];

            if ($urlBase !== '' || $rootDoc !== '') {
                $http = self::probeUrl($url);
                $row['http_status'] = $http['status'];
                $row['http_ok'] = $http['ok'];
                $row['http_error'] = $http['error'];
            }

            $assets[] = $row;
        }

        $sncheckUrl = ($urlBase !== '' ? $urlBase : $rootDoc) . '/plugins/auchanequipment/sncheck.php';
        $sncheckProbe = self::probeUrl($sncheckUrl);

        return [
            'plugin_version'        => defined('PLUGIN_AUCHANEQUIPMENT_VERSION') ? PLUGIN_AUCHANEQUIPMENT_VERSION : null,
            'glpi_version'          => defined('GLPI_VERSION') ? GLPI_VERSION : null,
            'plugin_root'           => $root,
            'plugin_public_root'    => self::getPublicRoot(),
            'plugin_php_dir'        => $phpDir,
            'plugin_web_dir'        => $webDir,
            'paths_match'           => is_string($phpDir) && realpath((string) $phpDir) === realpath($root),
            'missing_public_files'  => self::getMissingFiles(),
            'misplaced_legacy_files'=> self::getMisplacedLegacyFiles(),
            'deployment_ok'         => self::isDeploymentOk(),
            'likely_cause'          => self::guessLikelyCause(),
            'assets'                => $assets,
            'sncheck'               => [
                'disk'        => 'public/sncheck.php',
                'exists'      => is_readable($root . '/public/sncheck.php'),
                'url'         => $sncheckUrl,
                'http_status' => $sncheckProbe['status'],
                'http_ok'     => $sncheckProbe['ok'],
            ],
        ];
    }

    public static function guessLikelyCause(): string
    {
        if (!self::isDeploymentOk()) {
            if (self::getMisplacedLegacyFiles() !== []) {
                return 'files_in_legacy_js_css_not_in_public';
            }

            return 'public_files_missing';
        }

        return 'deployment_ok';
    }

    /**
     * @return array{status: int|null, ok: bool, error: string|null}
     */
    private static function probeUrl(string $url): array
    {
        if (!function_exists('curl_init')) {
            return ['status' => null, 'ok' => false, 'error' => 'curl_unavailable'];
        }

        $ch = curl_init($url);
        if ($ch === false) {
            return ['status' => null, 'ok' => false, 'error' => 'curl_init_failed'];
        }

        curl_setopt_array($ch, [
            CURLOPT_NOBODY         => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_HTTPHEADER     => ['Cookie: ' . session_name() . '=' . session_id()],
        ]);

        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        return [
            'status' => $status > 0 ? $status : null,
            'ok'     => $status >= 200 && $status < 400,
            'error'  => $err !== '' ? $err : null,
        ];
    }
}
