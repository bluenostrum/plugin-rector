<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

$config = new Configuration();

// The rules run inside Rector, whose package bundles nikic/php-parser in its
// own vendor/; a consumer gets the parser with rector/rector, and requiring it
// here would install a second copy.
$config->ignoreErrorsOnPackage('nikic/php-parser', [ErrorType::SHADOW_DEPENDENCY]);

// The PHPUnit and Webmozart rules match those classes in the refactored code
// and only name them through ::class, which never autoloads them, so a
// consumer needs neither package to run the rules.
$config->ignoreErrorsOnPackages(
    ['phpunit/phpunit', 'webmozart/assert'],
    [ErrorType::DEV_DEPENDENCY_IN_PROD],
);

return $config;
