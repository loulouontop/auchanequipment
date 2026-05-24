<?php

include('../../../inc/includes.php');

Session::checkRight('computer', READ);

$dropdown = new PluginAuchanequipmentPosition();
include(GLPI_ROOT . '/front/dropdown.common.php');
