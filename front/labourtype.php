<?php

include('../../../inc/includes.php');

Session::checkRight('ticket', READ);

$dropdown = new PluginAuchanequipmentLabourtype();
include(GLPI_ROOT . '/front/dropdown.common.php');
