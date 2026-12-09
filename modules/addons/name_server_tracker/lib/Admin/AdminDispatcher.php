<?php

namespace WHMCS\Module\Addon\NameServerTracker\Admin;

/**
 * Restrict dispatch to the public actions explicitly supported by the module.
 */
class AdminDispatcher
{
    public function dispatch($action, $parameters)
    {
        if (!is_string($action) || $action === '') {
            $action = 'index';
        }

        $allowedActions = array('index', 'create', 'delete');
        if (!in_array($action, $allowedActions, true)) {
            return '<p>Invalid action requested.</p>';
        }

        $controller = new Controller();
        return $controller->$action($parameters);
    }
}
