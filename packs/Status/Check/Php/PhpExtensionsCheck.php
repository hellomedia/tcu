<?php

namespace Pack\Status\Check\Php;

use Pack\Status\Check\CheckInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Extensions the project needs (pack_status.php_extensions, names as `php -m`
 * prints them): a php upgrade on the server installs a fresh php without
 * them, and the app only fails when it reaches the missing function.
 */
final class PhpExtensionsCheck implements CheckInterface
{
    /**
     * @param list<string> $extensions
     */
    public function __construct(
        #[Autowire(param: 'pack_status.php_extensions')]
        private array $extensions,
    ) {
    }

    public static function getGroup(): string
    {
        return 'php';
    }

    public function run(): array
    {
        $issues = [];

        foreach ($this->extensions as $extension) {
            if (!\extension_loaded($extension)) {
                $issues[] = "extension {$extension} not loaded";
            }
        }

        return $issues;
    }
}
