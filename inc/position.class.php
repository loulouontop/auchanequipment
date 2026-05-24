<?php

class PluginAuchanequipmentPosition extends CommonDropdown
{
    public static $rightname = 'computer';

    public static function getTypeName($nb = 0): string
    {
        return _n('Position', 'Positions', $nb, 'auchanequipment');
    }

    public static function getTable($classname = null): string
    {
        return 'glpi_plugin_auchanequipment_positions';
    }
}
