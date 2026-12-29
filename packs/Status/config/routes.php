<?php

/*
 * /_check/* routes of the Status pack, imported by the project's
 * config/routes.yaml (see ../README.md): no locale prefix, every host.
 * StatusController is not imported: its #[AdminRoute]s only exist through
 * the EasyAdmin dashboard (controlroom host).
 */

use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return static function (RoutingConfigurator $routes): void {
    $controllers = \dirname(__DIR__) . '/Controller';

    $routes->import("{$controllers}/CheckController.php", 'attribute');
    $routes->import("{$controllers}/CronCheckController.php", 'attribute');
    $routes->import("{$controllers}/SentryCheckController.php", 'attribute');
    $routes->import("{$controllers}/OomCheckController.php", 'attribute');

    if (interface_exists(MessageBusInterface::class)) {
        $routes->import("{$controllers}/MessengerCheckController.php", 'attribute');
    }
};
