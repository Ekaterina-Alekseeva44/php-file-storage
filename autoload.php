<?php

require_once 'vendor/autoload.php';

function loaderEntities(string $className)
{
    $filePath = str_replace('\\', DIRECTORY_SEPARATOR, $className) . '.php';
    if (file_exists($filePath)) {
        require_once $filePath;
        return;
    }
    $controllerPath = 'controllers' . DIRECTORY_SEPARATOR . $filePath;
    if (file_exists($controllerPath)) {
        require_once $controllerPath;
    }
}

spl_autoload_register('loaderEntities');