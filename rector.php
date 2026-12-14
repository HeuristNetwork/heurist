<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/admin',
        __DIR__ . '/docker',
        __DIR__ . '/export',
        __DIR__ . '/hclient',
        __DIR__ . '/hserv',
        __DIR__ . '/import',
        __DIR__ . '/movetoparent',
        __DIR__ . '/redirects',
        __DIR__ . '/server_management',
        __DIR__ . '/srv',
        __DIR__ . '/startup',
        __DIR__ . '/tests',
        __DIR__ . '/viewers',
    ])
    // uncomment to reach your current PHP version
    // ->withPhpSets()
    ->withPhpLevel(2);
    // ->withTypeCoverageLevel(0)
    // ->withDeadCodeLevel(0)
    // ->withCodeQualityLevel(0);
