<?php
/**
 * Install / uninstall callbacks.
 *
 * Week 1 deliverable: stubs only. They must succeed without doing anything
 * meaningful so the plugin can be installed, enabled, disabled and uninstalled
 * cleanly from the GLPI plugins page.
 */

function plugin_auchanequipment_install(): bool
{
    return true;
}

function plugin_auchanequipment_uninstall(): bool
{
    return true;
}

function plugin_auchanequipment_getDatabaseRelations(): array
{
    return [];
}
