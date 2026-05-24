<?php

class PluginAuchanequipmentLabourtype extends CommonDropdown
{
    public static $rightname = 'ticket';

    public static function getTypeName($nb = 0): string
    {
        return _n('Labour type', 'Labour types', $nb, 'auchanequipment');
    }

    public static function getTable($classname = null): string
    {
        return 'glpi_plugin_auchanequipment_labourtypes';
    }
}
