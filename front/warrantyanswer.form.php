<?php

require_once dirname(__DIR__, 3) . '/inc/includes.php';

use Glpi\Controller\DropdownFormController;
use Glpi\Exception\Http\AccessDeniedHttpException;
use Symfony\Component\HttpFoundation\Request;

Session::checkRight('ticket', UPDATE);

$dropdown = new PluginAuchanequipmentWarrantyanswer();

if (!$dropdown->canView()) {
    throw new AccessDeniedHttpException();
}

$request = Request::createFromGlobals();
$request->attributes->set('class', $dropdown::class);

return (new DropdownFormController())($request);
