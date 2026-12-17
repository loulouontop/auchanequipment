<?php

include('../../../inc/includes.php');

Session::checkRight('config', READ);

Html::redirect($CFG_GLPI['root_doc'] . '/plugins/auchanequipment/front/config.form.php#auchan-replaced-parts-config');
