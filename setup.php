<?php
/**
 * Auchan Equipment Management plugin for GLPI 11.0.2.
 *
 * Week 1 deliverable: empty installable skeleton.
 * No features yet - only the entry points GLPI needs to install and enable
 * the plugin cleanly.
 *
 * @author    Lokmane Benaziza
 * @copyright 2026 Auchan Romania
 */

define('PLUGIN_AUCHANEQUIPMENT_VERSION', '0.1.0');
define('PLUGIN_AUCHANEQUIPMENT_MIN_GLPI', '11.0.0');
define('PLUGIN_AUCHANEQUIPMENT_MAX_GLPI', '11.9.99');

function plugin_init_auchanequipment(): void
{
    global $PLUGIN_HOOKS;

    $PLUGIN_HOOKS['csrf_compliant']['auchanequipment'] = true;
}

function plugin_version_auchanequipment(): array
{
    return [
        'name'           => 'Auchan Equipment Management',
        'version'        => PLUGIN_AUCHANEQUIPMENT_VERSION,
        'author'         => 'Lokmane Benaziza',
        'license'        => 'Proprietary',
        'homepage'       => '',
        'minGlpiVersion' => PLUGIN_AUCHANEQUIPMENT_MIN_GLPI,
        'requirements'   => [
            'glpi' => [
                'min' => PLUGIN_AUCHANEQUIPMENT_MIN_GLPI,
                'max' => PLUGIN_AUCHANEQUIPMENT_MAX_GLPI,
            ],
            'php' => ['min' => '8.1'],
        ],
    ];
}

function plugin_auchanequipment_check_prerequisites(): bool
{
    if (version_compare(GLPI_VERSION, PLUGIN_AUCHANEQUIPMENT_MIN_GLPI, 'lt')) {
        echo 'GLPI ' . PLUGIN_AUCHANEQUIPMENT_MIN_GLPI . ' or higher is required.';
        return false;
    }
    return true;
}

function plugin_auchanequipment_check_config(bool $verbose = false): bool
{
    return true;
}
