<?php

declare(strict_types=1);

use S2low\Kernel;

$generatedSettingsFile = $argv[1];
$constantNames = json_decode($argv[2], flags: JSON_THROW_ON_ERROR);
$parameterNames = json_decode($argv[3], flags: JSON_THROW_ON_ERROR);

require $generatedSettingsFile;
require __DIR__ . '/../../../../vendor/autoload.php';

$kernel = new Kernel('prod', true);
$container = $kernel->getContainer();

$constants = [];
foreach ($constantNames as $name) {
    $constants[$name] = defined($name) ? constant($name) : null;
}
$parameters = [];
foreach ($parameterNames as $name) {
    $parameters[$name] = $container->getParameter($name);
}

echo json_encode(['constants' => $constants, 'parameters' => $parameters], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
