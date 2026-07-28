<?php

/**
 * Admin page: plugin public asset deployment diagnostics.
 */

require_once dirname(__DIR__, 3) . '/inc/includes.php';

plugin_auchanequipment_bootstrap();

Session::checkRight('config', READ);

global $CFG_GLPI;

$copied = PluginAuchanequipmentPublicassets::syncLegacyAssetsToPublic();
$report = PluginAuchanequipmentPublicassets::buildDiagnosticReport();

Html::header(
    __('Asset deployment diagnostics', 'auchanequipment'),
    $_SERVER['PHP_SELF'],
    'config',
    'plugins'
);

echo '<div class="container-fluid py-3">';
echo '<p><a class="btn btn-outline-secondary" href="' . htmlescape($CFG_GLPI['root_doc'] . '/plugins/auchanequipment/front/config.form.php') . '">';
echo htmlescape(__('Back to plugin configuration', 'auchanequipment'));
echo '</a></p>';

if ($copied !== []) {
    echo '<div class="alert alert-success">';
    echo htmlescape(__('Copied legacy assets into public/. Reload this page and retest the URLs below.', 'auchanequipment'));
    echo '<ul class="mb-0 mt-2">';
    foreach ($copied as $file) {
        echo '<li><code>' . htmlescape($file) . '</code></li>';
    }
    echo '</ul></div>';
}

$causes = [
    'deployment_ok'                     => __('Files are deployed. Asset URLs should load through PHP wrappers (*.php). All HTTP columns should be 200.', 'auchanequipment'),
    'public_files_missing'              => __('Files are missing under public/. Upload the full plugin package.', 'auchanequipment'),
    'files_in_legacy_js_css_not_in_public' => __('Files exist in old js/ or css/ folders but GLPI 11 only serves public/js and public/css. Use “Sync legacy assets” or move files manually.', 'auchanequipment'),
    'public_files_present_but_http_404' => __('Files exist on disk but HTTP returns 404. Upgrade to plugin 2.0.12+ which serves JS/CSS through PHP wrappers on restrictive servers.', 'auchanequipment'),
];

$causeKey = (string) ($report['likely_cause'] ?? '');
$allHttpOk = true;
foreach ($report['assets'] as $asset) {
    if (($asset['http_ok'] ?? false) !== true) {
        $allHttpOk = false;
        break;
    }
}
if (!$allHttpOk && $causeKey === 'deployment_ok') {
    $causeKey = 'public_files_present_but_http_404';
}

echo '<div class="alert alert-' . ($allHttpOk ? 'success' : 'danger') . '">';
echo '<strong>' . htmlescape(__('Likely cause', 'auchanequipment')) . ':</strong> ';
echo htmlescape($causes[$causeKey] ?? $causeKey);
echo '</div>';

echo '<div class="card mb-3"><div class="card-body">';
echo '<h3 class="h5">' . htmlescape(__('Environment', 'auchanequipment')) . '</h3>';
echo '<dl class="row mb-0">';
foreach ([
    'plugin_version' => __('Plugin version', 'auchanequipment'),
    'glpi_version'   => __('GLPI version', 'auchanequipment'),
    'plugin_root'    => __('Plugin root (this code)', 'auchanequipment'),
    'plugin_php_dir' => __('Plugin PHP dir (GLPI)', 'auchanequipment'),
    'plugin_public_root' => __('Public folder', 'auchanequipment'),
    'paths_match'    => __('Plugin root matches GLPI PHP dir', 'auchanequipment'),
] as $key => $label) {
    $value = $report[$key] ?? '';
    if (is_bool($value)) {
        $value = $value ? __('Yes', 'auchanequipment') : __('No', 'auchanequipment');
    }
    echo '<dt class="col-sm-4">' . htmlescape($label) . '</dt>';
    echo '<dd class="col-sm-8"><code>' . htmlescape((string) $value) . '</code></dd>';
}
echo '</dl></div></div>';

echo '<div class="card mb-3"><div class="card-body">';
echo '<h3 class="h5">' . htmlescape(__('Asset URLs vs disk', 'auchanequipment')) . '</h3>';
echo '<p class="text-muted">' . htmlescape(__('GLPI URL uses PHP wrappers (hook_path). Source files stay in public/js and public/css on disk.', 'auchanequipment')) . '</p>';
echo '<div class="table-responsive"><table class="table table-sm table-bordered">';
echo '<thead><tr>';
foreach ([
    __('Hook (URL)', 'auchanequipment'),
    __('Source file', 'auchanequipment'),
    __('On disk', 'auchanequipment'),
    __('HTTP', 'auchanequipment'),
    __('Test URL', 'auchanequipment'),
] as $heading) {
    echo '<th>' . htmlescape($heading) . '</th>';
}
echo '</tr></thead><tbody>';

foreach ($report['assets'] as $asset) {
    echo '<tr>';
    echo '<td><code>' . htmlescape((string) $asset['hook_path']) . '</code></td>';
    echo '<td><code>' . htmlescape((string) ($asset['source_disk'] ?? '')) . '</code></td>';
    echo '<td>' . ($asset['public_exists'] ? 'OK' : 'MISSING') . '</td>';
    $http = $asset['http_status'] !== null ? (string) $asset['http_status'] : 'n/a';
    echo '<td>' . htmlescape($http) . '</td>';
    echo '<td><a href="' . htmlescape((string) $asset['url']) . '" target="_blank" rel="noopener">' . htmlescape((string) $asset['url']) . '</a></td>';
    echo '</tr>';
}

echo '</tbody></table></div></div></div>';

echo '<div class="card mb-3"><div class="card-body">';
echo '<h3 class="h5">' . htmlescape(__('Raw JSON', 'auchanequipment')) . '</h3>';
echo '<pre class="mb-0"><code>' . htmlescape(json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) . '</code></pre>';
echo '</div></div>';

echo '</div>';

Html::footer();
