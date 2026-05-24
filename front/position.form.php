<?php

require_once dirname(__DIR__, 3) . '/inc/includes.php';

use Glpi\Controller\DropdownFormController;
use Glpi\Exception\Http\AccessDeniedHttpException;
use Symfony\Component\HttpFoundation\Request;

Session::checkRight('computer', UPDATE);

$dropdown = new PluginAuchanequipmentPosition();

if (!$dropdown->canView()) {
    throw new AccessDeniedHttpException();
}

$request = Request::createFromGlobals();
$request->attributes->set('class', $dropdown::class);

return (new DropdownFormController())($request);
