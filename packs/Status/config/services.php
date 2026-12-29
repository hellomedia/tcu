<?php

/*
 * Services of the Status pack, loaded by PackStatusBundle (see ../README.md). Each feature is registered only when the libraries it
 * needs are installed, so the same pack runs in every project unchanged.
 */

use Doctrine\DBAL\Connection;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use Pack\Chart\BaseChartProvider;
use Pack\Status\Controller\CheckController;
use Pack\Status\Controller\CronCheckController;
use Pack\Status\Controller\MessengerCheckController;
use Pack\Status\Controller\OomCheckController;
use Pack\Status\Controller\SentryCheckController;
use Pack\Status\Controller\StatusController;
use Pack\Status\EventListener\CheckFailedListener;
use Pack\Status\PackStatusBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure();

    $root = \dirname(__DIR__);
    $load = static function (string $dir) use ($services, $root): void {
        $services->load('Pack\\Status\\' . str_replace('/', '\\', $dir) . '\\', "{$root}/{$dir}/");
    };

    // the check contracts: loading the interface is what makes its #[AutoconfigureTag] tag every
    // implementation, the project's own checks in src/ included
    $services->load('Pack\\Status\\Check\\', "{$root}/Check/*Interface.php");

    // always: php, opcache, sentry, oom, and crons (404 without cron_jobs, whose services
    // PackStatusBundle registers)
    $load('Check/Php');
    $load('Check/Opcache');
    $services->set(CheckController::class);
    $services->set(CheckFailedListener::class);
    $services->set(CronCheckController::class);
    $services->set(SentryCheckController::class);
    $services->set(OomCheckController::class);

    // database group (doctrine/dbal)
    if (class_exists(Connection::class)) {
        $load('Check/Database');
    }

    // messenger: consumer and queue checks, test email/error (messenger + doctrine orm + mailer)
    if (PackStatusBundle::hasMessenger()) {
        $load('Check/Messenger');
        $load('Message');
        $load('MessageHandler');
        $load('Mailer');
        $load('Command');
        $services->set(MessengerCheckController::class);
    }

    // controlroom pages: opcache and realpath charts, phpinfo (EasyAdmin + Chart pack)
    if (class_exists(AdminRoute::class) && class_exists(BaseChartProvider::class)) {
        $load('Chart');
        $services->set(StatusController::class);
    }
};
