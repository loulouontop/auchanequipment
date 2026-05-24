<?php

class PluginAuchanequipmentSolutiontype extends CommonDropdown
{
    public static $rightname = 'ticket';

    public static function getTypeName($nb = 0): string
    {
        return _n('Solution type', 'Solution types', $nb, 'auchanequipment');
    }

    public static function getTable($classname = null): string
    {
        return 'glpi_plugin_auchanequipment_solutiontypes';
    }
}
