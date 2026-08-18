<?php

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$uri = trim($uri, '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';


if ($uri === '') {
    if (file_exists(__DIR__ . '/index.html')) {
        readfile(__DIR__ . '/index.html');
        return true;
    }
}

if ($uri !== '' && file_exists(__DIR__ . '/' . $uri) && !is_dir(__DIR__ . '/' . $uri)) {
    return false;
}

$spaPages = ['login', 'signup', 'password', 'shared', 'allfiles'];
if ($method === 'GET' && in_array($uri, $spaPages, true)) {
    if (file_exists(__DIR__ . '/index.html')) {
        readfile(__DIR__ . '/index.html');
        return true;
    }
}

$apiPrefixes = ['auth', 'register', 'login', 'logout', 'reset_password', 'password', 'users', 'user', 'admin', 'files', 'directories'];
$isApi = false;
foreach ($apiPrefixes as $prefix) {
    if ($uri === $prefix || strpos($uri, $prefix . '/') === 0) {
        $isApi = true;
        break;
    }
}

if ($isApi) {
    include __DIR__ . '/index.php';
    return true;
}

readfile(__DIR__ . '/index.html');
return true;
