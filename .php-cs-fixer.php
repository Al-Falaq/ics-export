<?php

declare(strict_types=1);

// Framework-agnostic style gate: PER coding style, matching the core library.
// Usage: composer cs (check) / composer cs-fix (write).
$config = (new PhpCsFixer\Config())
    ->setRules(['@PER' => true])
    ->setFinder(
        PhpCsFixer\Finder::create()->in([
            __DIR__ . '/src',
            __DIR__ . '/tests',
        ]),
    );

return $config;
