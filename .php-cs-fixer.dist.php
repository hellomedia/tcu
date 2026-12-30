<?php

$finder = (new PhpCsFixer\Finder())
    ->in(__DIR__)
    ->exclude([
        'var',
        'tools/composer-audit', // shared script, kept identical in every project
    ])
    ->notPath([
        'config/bundles.php',
        'config/reference.php',
    ])
;

return (new PhpCsFixer\Config())
    ->setRules([
        '@Symfony' => true,
        // House style, kept from before php-cs-fixer: `$dir . '/' . $name` and `$x === null`.
        'concat_space' => ['spacing' => 'one'],
        'yoda_style' => false,
        // No trailing dot forced at the end of docblock summaries.
        'phpdoc_summary' => false,
        // `use Exception;` then `Exception`, never `\Exception` (functions and constants stay as they are)
        // https://cs.symfony.com/doc/rules/import/global_namespace_import.html
        'global_namespace_import' => ['import_classes' => true, 'import_constants' => false, 'import_functions' => false],
    ])
    ->setFinder($finder)
;
