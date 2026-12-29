<?php

namespace Pack\Status;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * The Status pack as a bundle, so a project configures it under a `pack_status:` key
 * (config/packages/pack_status.yaml, validated: `bin/console config:dump-reference pack_status`)
 * and gets its services, its templates (@Status) and its entity on its own.
 *
 * https://symfony.com/doc/current/bundles/configuration.html
 */
final class PackStatusBundle extends AbstractBundle
{
    protected string $extensionAlias = 'pack_status'; // prefixed, like every pack: a Security pack would collide with security:

    public function getPath(): string
    {
        return __DIR__; // flat pack layout, not the bundle default (class in src/, resources one level up)
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('php_ini')
                    ->info('/_check/php: expected php.ini values (sizes compare in bytes, flags as booleans)')
                    ->useAttributeAsKey('setting')
                    ->normalizeKeys(false)
                    ->scalarPrototype()->end()
                ->end()
                ->arrayNode('php_extensions')
                    ->info('/_check/php: extensions that must be loaded, names as `php -m` prints them')
                    ->scalarPrototype()->end()
                ->end()
                ->booleanNode('heic')
                    ->info('/_check/php: the upload forms accept HEIC, ImageMagick must decode it')
                    ->defaultFalse()
                ->end()
                ->arrayNode('opcache_ini')
                    ->info('/_check/opcache: expected opcache settings')
                    ->useAttributeAsKey('setting')
                    ->normalizeKeys(false)
                    ->scalarPrototype()->end()
                ->end()
                ->integerNode('opcache_min_hit_rate')
                    ->info('/_check/opcache: lowest hit rate accepted, in percent (not checked in the first 10 minutes after a restart); lower it for a site with few visitors, 0 to never check it')
                    ->defaultValue(95)
                    ->min(0)
                    ->max(100)
                ->end()
                ->scalarNode('opcache_preload')
                    ->info("/_check/opcache: preload script relative to the project dir ('/config/preload.php'), '' for none")
                    ->defaultValue('')
                ->end()
                ->arrayNode('cron_jobs')
                    ->info('/_check/crons: the jobs of cron/crontab, command name (not an alias) => hours allowed without a success (its interval plus a margin: 2 for hourly, 26 for daily)')
                    ->example(['app:stats:refresh' => 26])
                    ->useAttributeAsKey('command')
                    ->normalizeKeys(false)
                    ->integerPrototype()->min(1)->end()
                ->end()
                ->scalarNode('messenger_transport')
                    ->info('/_check/messenger/*: the transport the test messages go through (required with messenger)')
                    ->defaultNull()
                ->end()
                ->arrayNode('test_email')
                    ->info('/_check/messenger/email and pack:status:test-email (required with messenger)')
                    ->children()
                        ->scalarNode('from')->isRequired()->cannotBeEmpty()->end()
                        ->scalarNode('to')->isRequired()->cannotBeEmpty()->end()
                        ->scalarNode('template')
                            ->info("the project's own HTML template, to test its email layout too; null for the pack's plain text")
                            ->defaultNull()
                        ->end()
                    ->end()
                ->end()
            ->end();
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        // without it, #[IsGranted] is silently ignored and the manual checks are open to anyone
        /** @var array<string, class-string> $bundles */
        $bundles = $builder->getParameter('kernel.bundles');

        if (!isset($bundles['SecurityBundle'])) {
            throw new LogicException('Status pack: symfony/security-bundle is required, it protects the manual checks (ROLE_MANUAL_CHECKS).');
        }

        $container->import(__DIR__ . '/config/services.php');

        // the checks read these (#[Autowire(param: 'status.…')])
        $parameters = $container->parameters();
        foreach (['php_ini', 'php_extensions', 'heic', 'opcache_ini', 'opcache_min_hit_rate', 'opcache_preload'] as $key) {
            $parameters->set("pack_status.{$key}", $config[$key]);
        }

        // no cron_jobs: nothing registered, /_check/crons answers 404
        if ($config['cron_jobs'] !== []) {
            if (!class_exists(Connection::class)) {
                throw new LogicException('Status pack: cron_jobs needs doctrine/dbal, the runs are recorded in the database.');
            }

            $parameters->set('pack_status.cron_jobs', $config['cron_jobs']);
            $container->services()
                ->defaults()->autowire()->autoconfigure()
                ->load('Pack\\Status\\Cron\\', __DIR__ . '/Cron/');
        }

        if (self::hasMessenger()) {
            if ($config['messenger_transport'] === null || !isset($config['test_email'])) {
                throw new LogicException('Status pack: with messenger installed, config/packages/pack_status.yaml needs messenger_transport and test_email.');
            }

            $parameters->set('pack_status.messenger_transport', $config['messenger_transport']);
            $parameters->set('pack_status.test_email', $config['test_email']);
        }
    }

    /**
     * What config/services.php registers the messenger checks with
     */
    public static function hasMessenger(): bool
    {
        return interface_exists(MessageBusInterface::class)
            && interface_exists(EntityManagerInterface::class)
            && interface_exists(MailerInterface::class);
    }
}
