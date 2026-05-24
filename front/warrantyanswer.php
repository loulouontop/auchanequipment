<?php

include('../../../inc/includes.php');

Session::checkRight('ticket', READ);

$dropdown = new PluginAuchanequipmentWarrantyanswer();
include(GLPI_ROOT . '/front/dropdown.common.php');
