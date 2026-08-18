<?php
// Включаем отладку
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Разрешаем CORS для localhost:3000 (если фронтенд на другом порту — укажите его)
$allowedOrigin = $_SERVER['HTTP_ORIGIN'] ?? '';
$validOrigins = ['http://localhost:3000', 'http://127.0.0.1:3000'];

if (in_array($allowedOrigin, $validOrigins)) {
    header("Access-Control-Allow-Origin: $allowedOrigin");
    header("Access-Control-Allow-Credentials: true");
}

// Обработка preflight (OPTIONS)
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
    header("Access-Control-Allow-Headers: Content-Type, Authorization");
    http_response_code(200);
    exit;
}

session_start();
require_once 'autoload.php';

try {
    $config = require_once 'config.php';
    $db = new PDO('mysql:host=127.0.0.1;port=3306;dbname=example;charset=utf8mb4', 'root', '');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Ошибка подключения к БД: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
    exit;
}

$requestUri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
if ($scriptDir !== '' && $scriptDir !== '.' && strpos($requestUri, $scriptDir) === 0) {
    $requestUri = substr($requestUri, strlen($scriptDir));
    if ($requestUri === '' || $requestUri[0] !== '/') {
        $requestUri = '/' . ltrim($requestUri, '/');
    }
}
// Дополнительно поддерживаем запуск из подпапки проекта (например /build20.02)
$projectDirName = basename(__DIR__);
$projectPrefix = '/' . $projectDirName;
if ($requestUri === $projectPrefix) {
    $requestUri = '/';
} elseif (strpos($requestUri, $projectPrefix . '/') === 0) {
    $requestUri = substr($requestUri, strlen($projectPrefix));
    if ($requestUri === '' || $requestUri[0] !== '/') {
        $requestUri = '/' . ltrim($requestUri, '/');
    }
}
$requestMethod = $_SERVER['REQUEST_METHOD'];
$routeFound = false;

// Обслуживаем главную страницу
$path = trim($requestUri, '/');
if ($requestMethod === 'GET' && ($path === '' || $path === 'index.html')) {
    if (file_exists(__DIR__ . '/index.html')) {
        header('Content-Type: text/html; charset=utf-8');
        readfile(__DIR__ . '/index.html');
        exit;
    }
}

// Точные маршруты
$exactRoutes = [
    '/auth/me' => ['GET' => function () use ($db) { (new UserController($db))->me(); }],
    '/register' => ['POST' => function () use ($db) { (new UserController($db))->register(); }],
    '/login' => ['POST' => function () use ($db) { (new UserController($db))->login(); }],
    '/logout' => ['GET' => function () use ($db) { (new UserController($db))->logout(); }],
    '/reset_password' => [
        'GET' => function () use ($db) { (new UserController($db))->resetPassword(); },
        'POST' => function () use ($db) { (new UserController($db))->resetPassword(); },
    ],
    '/password' => ['POST' => function () use ($db) { (new UserController($db))->changePassword(); }],
    '/users/list' => ['GET' => function () use ($db) { (new UserController($db))->list(); }],
    '/users/update' => ['PUT' => function () use ($db) { (new UserController($db))->update(); }],

    // Admin
    '/admin/users/list' => ['GET' => function () use ($db) { (new AdminController($db))->usersList(); }],

    // Files
    '/files/list' => ['GET' => function () use ($db) { (new FileController($db))->list(); }],
    '/files/public-list' => ['GET' => function () use ($db) { (new FileController($db))->publicList(); }],
    '/files/add' => ['POST' => function () use ($db) { (new FileController($db))->add(); }],
    '/files/rename' => [
        'PUT' => function () use ($db) { (new FileController($db))->rename(); },
        'POST' => function () use ($db) { (new FileController($db))->rename(); },
        'PATCH' => function () use ($db) { (new FileController($db))->rename(); },
    ],
    '/files/update' => [
        'PUT' => function () use ($db) { (new FileController($db))->rename(); },
        'POST' => function () use ($db) { (new FileController($db))->rename(); },
        'PATCH' => function () use ($db) { (new FileController($db))->rename(); },
    ],
    '/files/move' => ['PUT' => function () use ($db) { (new FileController($db))->move(); }],
    '/files/shared-with-me' => ['GET' => function () use ($db) { (new FileController($db))->sharedWithMe(); }],
    '/files/remove' => [
        'DELETE' => function () use ($db) { (new FileController($db))->remove(); },
        'POST' => function () use ($db) { (new FileController($db))->remove(); },
    ],
    '/files/delete' => [
        'DELETE' => function () use ($db) { (new FileController($db))->remove(); },
        'POST' => function () use ($db) { (new FileController($db))->remove(); },
    ],

    // Share
    '/files/share' => ['POST' => function () use ($db) { (new FileController($db))->share(); }],

    // Directories
    '/directories/list' => ['GET' => function () use ($db) { (new DirectoryController($db))->list(); }],
    '/directories/add' => ['POST' => function () use ($db) { (new DirectoryController($db))->add(); }],
    '/directories/rename' => ['PUT' => function () use ($db) { (new DirectoryController($db))->rename(); }],
];

foreach ($exactRoutes as $url => $methods) {
    if ($requestUri === $url && isset($methods[$requestMethod])) {
        $methods[$requestMethod]();
        $routeFound = true;
        break;
    }
}

if (!$routeFound) {
    $segments = array_values(array_filter(explode('/', $requestUri)));
    $n = count($segments);

    // GET /user/search/{email}
    if ($n >= 3 && $segments[0] === 'user' && $segments[1] === 'search' && $requestMethod === 'GET') {
        $email = implode('/', array_slice($segments, 2));
        $email = rawurldecode($email);
        (new UserController($db))->searchByEmail($email);
        $routeFound = true;
    }

    // GET /users/get/{id}
    if (!$routeFound && $n === 3 && $segments[0] === 'users' && $segments[1] === 'get' && $requestMethod === 'GET') {
        $id = (int)$segments[2];
        if ($id > 0) {
            (new UserController($db))->get($id);
            $routeFound = true;
        }
    }

    // GET /admin/users/get/{id}
    if (!$routeFound && $n === 4 && $segments[0] === 'admin' && $segments[1] === 'users' && $segments[2] === 'get' && $requestMethod === 'GET') {
        $id = (int)$segments[3];
        if ($id > 0) {
            (new AdminController($db))->usersGet($id);
            $routeFound = true;
        }
    }

    // DELETE /admin/users/delete/{id}
    if (!$routeFound && $n === 4 && $segments[0] === 'admin' && $segments[1] === 'users' && $segments[2] === 'delete' && $requestMethod === 'DELETE') {
        $id = (int)$segments[3];
        if ($id > 0) {
            (new AdminController($db))->usersDelete($id);
            $routeFound = true;
        }
    }

    // PUT /admin/users/update/{id}
    if (!$routeFound && $n === 4 && $segments[0] === 'admin' && $segments[1] === 'users' && $segments[2] === 'update' && $requestMethod === 'PUT') {
        $id = (int)$segments[3];
        if ($id > 0) {
            (new AdminController($db))->usersUpdate($id);
            $routeFound = true;
        }
    }

    // GET /files/get/{id}
    if (!$routeFound && $n === 3 && $segments[0] === 'files' && $segments[1] === 'get' && $requestMethod === 'GET') {
        $id = (int)$segments[2];
        if ($id > 0) {
            (new FileController($db))->get($id);
            $routeFound = true;
        }
    }

    // GET /files/download/{id}
    if (!$routeFound && $n === 3 && $segments[0] === 'files' && $segments[1] === 'download' && $requestMethod === 'GET') {
        $id = (int)$segments[2];
        if ($id > 0) {
            (new FileController($db))->download($id);
            $routeFound = true;
        }
    }

    // POST /files/share (fallback для варианта с завершающим /)
    if (!$routeFound && $n === 2 && $segments[0] === 'files' && $segments[1] === 'share' && $requestMethod === 'POST') {
        (new FileController($db))->share();
        $routeFound = true;
    }

    // DELETE /files/remove/{id}
    if (!$routeFound && $n === 3 && $segments[0] === 'files' && $segments[1] === 'remove' && $requestMethod === 'DELETE') {
        $id = (int)$segments[2];
        if ($id > 0) {
            (new FileController($db))->remove($id);
            $routeFound = true;
        }
    }

    // POST /files/remove/{id}
    if (!$routeFound && $n === 3 && $segments[0] === 'files' && $segments[1] === 'remove' && $requestMethod === 'POST') {
        $id = (int)$segments[2];
        if ($id > 0) {
            (new FileController($db))->remove($id);
            $routeFound = true;
        }
    }

    // DELETE|POST /files/delete/{id}
    if (
        !$routeFound
        && $n === 3
        && $segments[0] === 'files'
        && $segments[1] === 'delete'
        && in_array($requestMethod, ['DELETE', 'POST'], true)
    ) {
        $id = (int)$segments[2];
        if ($id > 0) {
            (new FileController($db))->remove($id);
            $routeFound = true;
        }
    }

    // PUT|POST|PATCH /files/rename/{id}
    if (
        !$routeFound
        && $n === 3
        && $segments[0] === 'files'
        && $segments[1] === 'rename'
        && in_array($requestMethod, ['PUT', 'POST', 'PATCH'], true)
    ) {
        $id = (int)$segments[2];
        if ($id > 0) {
            $_GET['id'] = $id;
            (new FileController($db))->rename();
            $routeFound = true;
        }
    }

    // PUT|POST|PATCH /files/update/{id}
    if (
        !$routeFound
        && $n === 3
        && $segments[0] === 'files'
        && $segments[1] === 'update'
        && in_array($requestMethod, ['PUT', 'POST', 'PATCH'], true)
    ) {
        $id = (int)$segments[2];
        if ($id > 0) {
            $_GET['id'] = $id;
            (new FileController($db))->rename();
            $routeFound = true;
        }
    }

    // GET /files/share/{id}
    if (!$routeFound && $n === 3 && $segments[0] === 'files' && $segments[1] === 'share' && $requestMethod === 'GET') {
        $id = (int)$segments[2];
        if ($id > 0) {
            (new FileController($db))->shareList($id);
            $routeFound = true;
        }
    }

    // PUT /files/share/{id}/{user_id}
    if (!$routeFound && $n === 4 && $segments[0] === 'files' && $segments[1] === 'share' && $requestMethod === 'PUT') {
        $fileId = (int)$segments[2];
        $userId = (int)$segments[3];
        if ($fileId > 0 && $userId > 0) {
            (new FileController($db))->shareAdd($fileId, $userId);
            $routeFound = true;
        }
    }

    // DELETE /files/share/{id}/{user_id}
    if (!$routeFound && $n === 4 && $segments[0] === 'files' && $segments[1] === 'share' && $requestMethod === 'DELETE') {
        $fileId = (int)$segments[2];
        $userId = (int)$segments[3];
        if ($fileId > 0 && $userId > 0) {
            (new FileController($db))->shareRemove($fileId, $userId);
            $routeFound = true;
        }
    }

    // GET /directories/get/{id}
    if (!$routeFound && $n === 3 && $segments[0] === 'directories' && $segments[1] === 'get' && $requestMethod === 'GET') {
        $id = (int)$segments[2];
        if ($id > 0) {
            (new DirectoryController($db))->get($id);
            $routeFound = true;
        }
    }

    // DELETE /directories/delete/{id}
    if (!$routeFound && $n === 3 && $segments[0] === 'directories' && $segments[1] === 'delete' && $requestMethod === 'DELETE') {
        $id = (int)$segments[2];
        if ($id > 0) {
            (new DirectoryController($db))->delete($id);
            $routeFound = true;
        }
    }
}

if (!$routeFound) {
    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Маршрут не найден'], JSON_UNESCAPED_UNICODE);
    exit;
}