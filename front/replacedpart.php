<?php

include('../../../inc/includes.php');

Session::checkRight('ticket', READ);

$dropdown = new PluginAuchanequipmentReplacedpart();
include(GLPI_ROOT . '/front/dropdown.common.php');
