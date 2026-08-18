<?php

class FileController
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    private function requireAuth()
    {
        if (empty($_SESSION['user_id'])) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Необходима авторизация'], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    private function isAdmin()
    {
        if (empty($_SESSION['user_id'])) {
            return false;
        }
        $stmt = $this->db->prepare("SELECT role FROM user WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return ($row && $row['role'] === 'admin');
    }

    // Список файлов: админ видит все, пользователь — только свои
public function sharedWithMe()
{
    $this->requireAuth();
    try {
        $userId = $_SESSION['user_id'];

        $stmt = $this->db->prepare("
            SELECT
                f.id,
                f.name,
                f.directory_id,
                f.user_id AS owner_id,
                u.email AS owner_email,
                f.size,
                f.created_at,
                fs.permission AS shared_permission
            FROM file_share fs
            JOIN file f ON f.id = fs.file_id
            JOIN user u ON u.id = f.user_id
            WHERE fs.user_id = ?
            ORDER BY f.created_at DESC
        ");
        $stmt->execute([$userId]);
        $sharedFiles = $stmt->fetchAll(PDO::FETCH_ASSOC);

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($sharedFiles, JSON_UNESCAPED_UNICODE);
    } catch (PDOException $e) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Ошибка БД: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
}

    public function publicList()
{
    $this->requireAuth();
    if (!$this->isAdmin()) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Раздел доступен администратору'], JSON_UNESCAPED_UNICODE);
        return;
    }
    try {
        $stmt = $this->db->query("
            SELECT
                f.id,
                f.name,
                f.directory_id,
                f.user_id AS owner_id,
                u.email AS owner_email,
                f.size,
                f.created_at,
                COUNT(fs.id) AS shared_with_count
            FROM file f
            JOIN user u ON u.id = f.user_id
            JOIN file_share fs ON fs.file_id = f.id
            GROUP BY f.id, f.name, f.directory_id, f.user_id, u.email, f.size, f.created_at
            ORDER BY f.created_at DESC
        ");
        $files = $stmt->fetchAll(PDO::FETCH_ASSOC);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($files, JSON_UNESCAPED_UNICODE);
    } catch (PDOException $e) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Ошибка БД: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
}

    public function list()
{
    $this->requireAuth();
    try {
        $userId = $_SESSION['user_id'];
        $directoryId = isset($_GET['directory_id']) ? (int)$_GET['directory_id'] : null;

        if ($this->isAdmin()) {
            // Администратор видит все файлы
            if ($directoryId !== null && $directoryId > 0) {
                $stmt = $this->db->prepare("
                SELECT f.id, f.name, f.directory_id, f.user_id, u.email, f.size, f.created_at
                FROM file f
                JOIN user u ON u.id = f.user_id
                WHERE f.directory_id = ?
                ORDER BY f.created_at DESC
            ");
                $stmt->execute([$directoryId]);
            } else {
                $stmt = $this->db->query("
                SELECT f.id, f.name, f.directory_id, f.user_id, u.email, f.size, f.created_at
                FROM file f
                JOIN user u ON u.id = f.user_id
                ORDER BY f.created_at DESC
            ");
            }
        } else {
            // Обычный пользователь видит свои файлы и расширенные
            if ($directoryId !== null && $directoryId > 0) {
                $stmt = $this->db->prepare("
                SELECT
                    f.id,
            f.name,
            f.directory_id,
            f.user_id as owner_id,
            u.email as owner_email,
            f.size,
            f.created_at,
            fs.permission as shared_permission
                FROM file f
                JOIN user u ON u.id = f.user_id
                LEFT JOIN file_share fs ON fs.file_id = f.id AND fs.user_id = ?
                WHERE (f.user_id = ? OR fs.user_id = ?) AND f.directory_id = ?
                ORDER BY f.created_at DESC
            ");
                $stmt->execute([$userId, $userId, $userId, $directoryId]);
            } else {
                $stmt = $this->db->prepare("
                SELECT
                    f.id,
            f.name,
            f.directory_id,
            f.user_id as owner_id,
            u.email as owner_email,
            f.size,
            f.created_at,
            fs.permission as shared_permission
                FROM file f
                JOIN user u ON u.id = f.user_id
                LEFT JOIN file_share fs ON fs.file_id = f.id AND fs.user_id = ?
                WHERE f.user_id = ? OR fs.user_id = ?
                ORDER BY f.created_at DESC
            ");
                $stmt->execute([$userId, $userId, $userId]);
            }
        }

        $files = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Фильтруем файлы, к которым действительно есть доступ
        $accessibleFiles = [];
        foreach ($files as $file) {
            if ($this->canAccessFile($file['id'], $userId)) {
                $accessibleFiles[] = $file;
            }
        }

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($accessibleFiles, JSON_UNESCAPED_UNICODE);
    } catch (PDOException $e) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Ошибка БД: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
}


    private function canAccessFile($fileId, $userId)
{
    // Владелец всегда имеет доступ
    $stmt = $this->db->prepare("SELECT id FROM file WHERE id = ? AND user_id = ?");
    $stmt->execute([$fileId, $userId]);
    if ($stmt->fetch()) {
        return true;
    }

    // Проверяем общие доступы
    $stmt = $this->db->prepare("SELECT id FROM file_share WHERE file_id = ? AND user_id = ?");
    $stmt->execute([$fileId, $userId]);

    return $stmt->fetch() !== false;
}


    // Получить файл по ID
    public function get($id)
    {
        $this->requireAuth();
        try {
            if (!$this->isAdmin()) {
                $userId = $_SESSION['user_id'];
                $stmt = $this->db->prepare("
                    SELECT f.*, u.email
                    FROM file f
                    JOIN user u ON u.id = f.user_id
                    LEFT JOIN file_share fs ON fs.file_id = f.id AND fs.user_id = ?
                    WHERE f.id = ? AND (f.user_id = ? OR fs.user_id = ?)
                    LIMIT 1
                ");
                $stmt->execute([$userId, $id, $userId, $userId]);
            } else {
                $stmt = $this->db->prepare("SELECT f.*, u.email FROM file f JOIN user u ON u.id = f.user_id WHERE f.id = ?");
                $stmt->execute([$id]);
            }

            $file = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$file) {
                http_response_code(404);
                echo json_encode(['error' => 'Файл не найден'], JSON_UNESCAPED_UNICODE);
                return;
            }

            // Нормализуем путь: поддерживаем и path, и storage_path для совместимости
            $storagePath = $file['storage_path'] ?? $file['path'] ?? null;
            $file['storage_path'] = $storagePath;
            $file['download_url'] = '/files/download/' . (int)$id;

            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($file, JSON_UNESCAPED_UNICODE);
        } catch (PDOException $e) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Ошибка БД'], JSON_UNESCAPED_UNICODE);
        }
    }

    /**
     * Скачивание файла по ID (GET /files/download/{id})
     */
    public function download($id)
    {
        $this->requireAuth();
        $userId = $_SESSION['user_id'];
        if (!$this->isAdmin()) {
            $stmt = $this->db->prepare("SELECT f.* FROM file f LEFT JOIN file_share fs ON fs.file_id = f.id AND fs.user_id = ? WHERE f.id = ? AND (f.user_id = ? OR fs.user_id = ?)");
            $stmt->execute([$userId, $id, $userId, $userId]);
        } else {
            $stmt = $this->db->prepare("SELECT * FROM file WHERE id = ?");
            $stmt->execute([$id]);
        }
        $file = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$file) {
            http_response_code(404);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Файл не найден'], JSON_UNESCAPED_UNICODE);
            return;
        }
        $path = $file['storage_path'] ?? $file['path'] ?? null;
        if (!$path || !is_readable($path)) {
            http_response_code(404);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Файл недоступен'], JSON_UNESCAPED_UNICODE);
            return;
        }
        $name = $file['name'] ?? 'download';
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . rawurlencode($name) . '"');
        header('Content-Length: ' . (int)$file['size']);
        readfile($path);
        exit;
    }

    // Загрузка нового файла
    public function add()
    {
        $this->requireAuth();
        try {
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                http_response_code(405);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Метод не поддерживается'], JSON_UNESCAPED_UNICODE);
                return;
            }

            if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
                $errors = [
                    UPLOAD_ERR_INI_SIZE => 'Размер файла превышает upload_max_filesize',
            UPLOAD_ERR_FORM_SIZE => 'Размер файла превышает MAX_FILE_SIZE',
            UPLOAD_ERR_PARTIAL => 'Файл был загружен частично',
            UPLOAD_ERR_NO_FILE => 'Файл не выбран',
            UPLOAD_ERR_NO_TMP_DIR => 'Отсутствует временная папка',
            UPLOAD_ERR_CANT_WRITE => 'Ошибка записи на диск',
            UPLOAD_ERR_EXTENSION => 'Загрузка файла остановлена расширением'
        ];
                $msg = $errors[$_FILES['file']['error']] ?? 'Неизвестная ошибка';
                http_response_code(400);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE);
                return;
            }

            $input = json_decode(file_get_contents('php://input'), true) ?: [];
            if (!empty($_POST) && is_array($_POST)) {
                $input = array_merge($_POST, $input);
            }

            $userId = $this->isAdmin() ? ($input['user_id'] ?? $_SESSION['user_id']) : $_SESSION['user_id'];
            if ($this->isAdmin() && isset($input['user_id'])) {
                $stmt = $this->db->prepare("SELECT id FROM user WHERE id = ?");
                $stmt->execute([$input['user_id']]);
                if (!$stmt->fetch()) {
                    http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Указанный пользователь не существует'], JSON_UNESCAPED_UNICODE);
            return;
        }
            }
            $uploadDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR;
            if (!is_dir($uploadDir) && !mkdir($uploadDir, 0777, true) && !is_dir($uploadDir)) {
                http_response_code(500);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Не удалось создать папку uploads'], JSON_UNESCAPED_UNICODE);
                return;
            }

            if (!is_writable($uploadDir)) {
                http_response_code(500);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Папка /uploads недоступна для записи'], JSON_UNESCAPED_UNICODE);
                return;
            }

            $originalName = basename($_FILES['file']['name']);
            $fileSize = (int) $_FILES['file']['size'];

            $hasDirectoryField = array_key_exists('directory_id', $input);
            $directoryRaw = $input['directory_id'] ?? null;
            $directoryId = null;
            if (is_string($directoryRaw) && strtoupper(trim($directoryRaw)) === '__ROOT__') {
                $directoryId = null;
                $hasDirectoryField = true;
            } elseif ($directoryRaw !== null && $directoryRaw !== '') {
                $directoryId = (int)$directoryRaw;
            }
            if ($directoryId !== null && $directoryId > 0) {
                if (!$this->isAdmin()) {
                    $check = $this->db->prepare("SELECT id FROM directory WHERE id = ? AND user_id = ?");
                    $check->execute([$directoryId, $_SESSION['user_id']]);
                    if (!$check->fetch()) {
                        http_response_code(403);
                        header('Content-Type: application/json; charset=utf-8');
                        echo json_encode(['error' => 'Папка не найдена или нет доступа'], JSON_UNESCAPED_UNICODE);
                        return;
                    }
                }
            } else {
                if ($hasDirectoryField) {
                    $directoryId = null;
                } else {
                    $directoryId = $this->getOrCreateDefaultDirectoryId((int)$userId);
                    if ($directoryId <= 0) {
                        if ($this->isFileDirectoryNullable()) {
                            $directoryId = null;
                        } else {
                            http_response_code(500);
                            header('Content-Type: application/json; charset=utf-8');
                            echo json_encode(['error' => 'Не удалось определить папку для сохранения файла'], JSON_UNESCAPED_UNICODE);
                            return;
                        }
                    }
                }
            }

            $storedName = bin2hex(random_bytes(16)) . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $originalName);
            $filePath = $uploadDir . $storedName;
            $maxFileSize = 100 * 1024 * 1024; // 100 МБ
            if ($fileSize > $maxFileSize) {
                http_response_code(413);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Файл слишком большой. Максимальный размер — 100 МБ'], JSON_UNESCAPED_UNICODE);
                return;
            }

            $allowedTypes = [
                'image/jpeg',
                'image/png',
                'image/gif',
                'image/webp',
                'application/pdf',
                'text/plain',
                'text/rtf',
                'application/rtf',
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/vnd.ms-powerpoint',
                'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                'application/zip',
                'application/x-zip-compressed',
                'application/octet-stream',
            ];
            $mimeType = '';
            if (function_exists('finfo_open')) {
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                if ($finfo) {
                    $mimeType = (string)finfo_file($finfo, $_FILES['file']['tmp_name']);
                    finfo_close($finfo);
                }
            }
            if ($mimeType !== '' && !in_array($mimeType, $allowedTypes, true)) {
                http_response_code(400);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Недопустимый тип файла: ' . $mimeType], JSON_UNESCAPED_UNICODE);
                return;
            }

            if (!is_uploaded_file($_FILES['file']['tmp_name'])) {
                http_response_code(400);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Файл не распознан как загруженный'], JSON_UNESCAPED_UNICODE);
                return;
            }

            if (!move_uploaded_file($_FILES['file']['tmp_name'], $filePath)) {
                http_response_code(500);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Не удалось сохранить файл'], JSON_UNESCAPED_UNICODE);
                return;
            }

            $stmt = $this->db->prepare("
                INSERT INTO file (name, directory_id, user_id, storage_path, size, created_at)
                VALUES (?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([$originalName, $directoryId, $userId, $filePath, $fileSize]);

            $fileId = $this->db->lastInsertId();
            http_response_code(201);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'id' => (int)$fileId,
                'name' => $originalName,
                'directory_id' => $directoryId,
                'size' => $fileSize,
                'created_at' => date('Y-m-d H:i:s'),
                'message' => 'Файл успешно загружён'
            ], JSON_UNESCAPED_UNICODE);
        } catch (Exception $e) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Ошибка сервера: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }

    // Переименовать файл
    public function rename() {
    $this->requireAuth();
    try {
        $raw = file_get_contents('php://input');
        $json = json_decode($raw, true);
        $input = is_array($json) ? $json : [];

        if (empty($input) && !empty($_POST)) {
            $input = $_POST;
        }
        if (empty($input) && !empty($raw)) {
            $parsed = [];
            parse_str($raw, $parsed);
            if (is_array($parsed) && !empty($parsed)) {
                $input = $parsed;
            }
        }

        $id = isset($input['id']) ? (int)$input['id'] : (isset($input['file_id']) ? (int)$input['file_id'] : 0);
        if ($id <= 0 && isset($input['file']['id'])) {
            $id = (int)$input['file']['id'];
        }
        if ($id <= 0 && isset($input['item']['id'])) {
            $id = (int)$input['item']['id'];
        }
        if ($id <= 0 && isset($_GET['id'])) {
            $id = (int)$_GET['id'];
        }
        if ($id <= 0 && isset($_SERVER['REQUEST_URI'])) {
            if (preg_match('#/files/(?:rename|update)/(\d+)#', $_SERVER['REQUEST_URI'], $m)) {
                $id = (int)$m[1];
            }
        }
        $newName = trim((string)($input['name'] ?? $input['new_name'] ?? $input['file_name'] ?? $input['filename'] ?? ''));
        if ($newName === '' && isset($input['file']['name'])) {
            $newName = trim((string)$input['file']['name']);
        }
        if ($newName === '' && isset($input['item']['name'])) {
            $newName = trim((string)$input['item']['name']);
        }

        if ($id <= 0 || $newName === '') {
            http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'ID и новое имя обязательны'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $currentUserId = (int)$_SESSION['user_id'];
        if (!$this->isAdmin()) {
            $stmt = $this->db->prepare("
                SELECT f.*
                FROM file f
                LEFT JOIN file_share fs ON fs.file_id = f.id AND fs.user_id = ?
                WHERE f.id = ? AND (f.user_id = ? OR fs.permission = 'write')
                LIMIT 1
            ");
            $stmt->execute([$currentUserId, $id, $currentUserId]);
        } else {
            $stmt = $this->db->prepare("SELECT * FROM file WHERE id = ?");
            $stmt->execute([$id]);
        }
        $file = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$file) {
            http_response_code(404);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Файл не найден'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $stmt = $this->db->prepare("UPDATE file SET name = ? WHERE id = ?");
        $stmt->execute([$newName, $id]);

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => true,
            'message' => 'Файл успешно переименован',
            'data' => ['id' => (int)$id, 'name' => $newName]
        ], JSON_UNESCAPED_UNICODE);

    } catch (Exception $e) {
        error_log('Rename error: ' . $e->getMessage());
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Ошибка сервера'], JSON_UNESCAPED_UNICODE);
    }
}
    // Удалить файл
    public function remove($id = null)
    {
        $this->requireAuth();
        try {
            header('Content-Type: application/json; charset=utf-8');
            $currentUserId = (int)$_SESSION['user_id'];
            $resolvedId = (int)$id;
            if ($resolvedId <= 0 && isset($_GET['id'])) {
                $resolvedId = (int)$_GET['id'];
            }
            if ($resolvedId <= 0) {
                $raw = file_get_contents('php://input');
                $input = json_decode($raw, true);
                if (!is_array($input)) {
                    $input = [];
                    if (!empty($raw)) {
                        parse_str($raw, $input);
                    }
                }
                if ($resolvedId <= 0 && !empty($_POST['id'])) {
                    $resolvedId = (int)$_POST['id'];
                }
                if ($resolvedId <= 0 && !empty($input['id'])) {
                    $resolvedId = (int)$input['id'];
                }
                if ($resolvedId <= 0 && !empty($input['file_id'])) {
                    $resolvedId = (int)$input['file_id'];
                }
            }
            if ($resolvedId <= 0 && isset($_SERVER['REQUEST_URI'])) {
                if (preg_match('#/files/(?:remove|delete)/(\d+)#', $_SERVER['REQUEST_URI'], $m)) {
                    $resolvedId = (int)$m[1];
                }
            }
            if ($resolvedId <= 0) {
                http_response_code(400);
                echo json_encode(['error' => 'Не указан id файла'], JSON_UNESCAPED_UNICODE);
                return;
            }

            if ($this->isAdmin()) {
                // Админ может удалять любой файл
                $stmt = $this->db->prepare("SELECT * FROM file WHERE id = ?");
                $stmt->execute([$resolvedId]);
                $file = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$file) {
                    http_response_code(404);
                    echo json_encode(['error' => 'Файл не найден'], JSON_UNESCAPED_UNICODE);
                    return;
                }
            } else {
                $ownerStmt = $this->db->prepare("SELECT * FROM file WHERE id = ? AND user_id = ?");
                $ownerStmt->execute([$resolvedId, $currentUserId]);
                $file = $ownerStmt->fetch(PDO::FETCH_ASSOC);
                if (!$file) {
                    $shareStmt = $this->db->prepare("SELECT id FROM file_share WHERE file_id = ? AND user_id = ?");
                    $shareStmt->execute([$resolvedId, $currentUserId]);
                    $share = $shareStmt->fetch(PDO::FETCH_ASSOC);
                    if (!$share) {
                        http_response_code(404);
                        echo json_encode(['error' => 'Файл не найден'], JSON_UNESCAPED_UNICODE);
                        return;
                    }
                    $delShare = $this->db->prepare("DELETE FROM file_share WHERE file_id = ? AND user_id = ?");
                    $delShare->execute([$resolvedId, $currentUserId]);
                    echo json_encode(['success' => true, 'message' => 'Файл убран из ваших доступных'], JSON_UNESCAPED_UNICODE);
                    return;
                }
            }

            $storagePath = $file['storage_path'] ?? $file['path'] ?? null;
            if (!$storagePath) {
                $stmt = $this->db->prepare("DELETE FROM file WHERE id = ?");
                $stmt->execute([$resolvedId]);
                echo json_encode(['success' => true, 'message' => 'Файл удалён']);
                return;
            }

            // Удаляем файл с диска
            if (file_exists($storagePath)) {
                unlink($storagePath);
            }

            // Удаляем из БД
            $stmt = $this->db->prepare("DELETE FROM file WHERE id = ?");
            $stmt->execute([$resolvedId]);

            echo json_encode(['success' => true, 'message' => 'Файл удалён']);
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Ошибка: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }

    public function move()
    {
        $this->requireAuth();
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $fileId = isset($input['file_id']) ? (int)$input['file_id'] : 0;
        $directoryId = isset($input['directory_id']) ? (int)$input['directory_id'] : null;
        if ($fileId <= 0) {
            http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Укажите file_id'], JSON_UNESCAPED_UNICODE);
            return;
        }
        $userId = $_SESSION['user_id'];
        if (!$this->isAdmin()) {
            $stmt = $this->db->prepare("SELECT id FROM file WHERE id = ? AND user_id = ?");
            $stmt->execute([$fileId, $userId]);
        } else {
            $stmt = $this->db->prepare("SELECT id FROM file WHERE id = ?");
            $stmt->execute([$fileId]);
        }
        if (!$stmt->fetch()) {
            http_response_code(404);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Файл не найден'], JSON_UNESCAPED_UNICODE);
            return;
        }
        if ($directoryId !== null && $directoryId > 0) {
            if (!$this->isAdmin()) {
                $check = $this->db->prepare("SELECT id FROM directory WHERE id = ? AND user_id = ?");
                $check->execute([$directoryId, $userId]);
            } else {
                $check = $this->db->prepare("SELECT id FROM directory WHERE id = ?");
                $check->execute([$directoryId]);
            }
            if (!$check->fetch()) {
                http_response_code(400);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Папка не найдена'], JSON_UNESCAPED_UNICODE);
                return;
            }
        } else {
            $directoryId = null;
        }
        $up = $this->db->prepare("UPDATE file SET directory_id = ? WHERE id = ?");
        $up->execute([$directoryId, $fileId]);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => true, 'message' => 'Файл перемещён', 'directory_id' => $directoryId], JSON_UNESCAPED_UNICODE);
    }

    public function shareList($fileId)
    {
        $this->requireAuth();
        try {
            $userId = $_SESSION['user_id'];
            $isAdmin = $this->isAdmin();

            if ($isAdmin) {
                $accessStmt = $this->db->prepare("SELECT id FROM file WHERE id = ? LIMIT 1");
                $accessStmt->execute([$fileId]);
            } else {
                $accessStmt = $this->db->prepare("
                    SELECT f.id
                    FROM file f
                    LEFT JOIN file_share fs ON fs.file_id = f.id AND fs.user_id = ?
                    WHERE f.id = ? AND (f.user_id = ? OR fs.permission = 'write')
                    LIMIT 1
                ");
                $accessStmt->execute([$userId, $fileId, $userId]);
            }
            if (!$accessStmt->fetch()) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Нет прав на просмотр списка доступов'], JSON_UNESCAPED_UNICODE);
                return;
            }

            $stmt = $this->db->prepare("
                SELECT u.id, u.email, sf.permission, sf.created_at, sf.updated_at
                FROM file_share sf
                JOIN user u ON u.id = sf.user_id
                WHERE sf.file_id = ?
                ORDER BY u.email
            ");
            $stmt->execute([$fileId]);
            $shares = $stmt->fetchAll(PDO::FETCH_ASSOC);

            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($shares, JSON_UNESCAPED_UNICODE);
        } catch (PDOException $e) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Ошибка БД: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }

    // Поделиться файлом с другим пользователем
    public function share()
{
    $this->requireAuth();
    try {
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        header('Content-Type: application/json; charset=utf-8');
        $fileId = isset($input['file_id']) ? (int)$input['file_id'] : 0;
        $targetUserId = isset($input['user_id']) ? (int)$input['user_id'] : 0;
        $targetUserEmail = trim((string)($input['user_email'] ?? ''));
        $permission = $input['permission'] ?? 'read';

        if ($fileId <= 0) {
            http_response_code(400);
            echo json_encode(['error' => 'Обязателен file_id'], JSON_UNESCAPED_UNICODE);
            return;
        }

        if ($targetUserId <= 0 && $targetUserEmail !== '') {
            $byEmail = $this->db->prepare("SELECT id FROM user WHERE email = ?");
            $byEmail->execute([$targetUserEmail]);
            $u = $byEmail->fetch(PDO::FETCH_ASSOC);
            if ($u && !empty($u['id'])) {
                $targetUserId = (int)$u['id'];
            } else {
                http_response_code(404);
                echo json_encode(['error' => 'Пользователь с таким email не зарегистрирован'], JSON_UNESCAPED_UNICODE);
                return;
            }
        }
        if ($targetUserId <= 0) {
            http_response_code(400);
            echo json_encode(['error' => 'Обязателен user_id или user_email'], JSON_UNESCAPED_UNICODE);
            return;
        }

        // Проверяем, что пользователь существует
        $stmt = $this->db->prepare("SELECT id FROM user WHERE id = ?");
        $stmt->execute([$targetUserId]);
        if (!$stmt->fetch()) {
            http_response_code(404);
            echo json_encode(['error' => 'Пользователь с таким email не зарегистрирован'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $currentUserId = $_SESSION['user_id'];

        // Проверяем права: владелец или пользователь с правами 'write' может делиться
        $checkShareAbilityStmt = $this->db->prepare("
            SELECT 1 FROM file_share
            WHERE file_id = ? AND user_id = ? AND permission = 'write'
            UNION
            SELECT 1 FROM file WHERE id = ? AND user_id = ?
        ");
        $checkShareAbilityStmt->execute([$fileId, $currentUserId, $fileId, $currentUserId]);

        if (!$checkShareAbilityStmt->fetch()) {
            http_response_code(403);
            echo json_encode(['error' => 'У вас нет прав на делегирование доступа к этому файлу'], JSON_UNESCAPED_UNICODE);
            return;
        }

        // Проверяем, не предоставлен ли уже доступ этому пользователю
        $checkStmt = $this->db->prepare("SELECT id FROM file_share WHERE file_id = ? AND user_id = ?");
        $checkStmt->execute([$fileId, $targetUserId]);

        if ($checkStmt->fetch()) {
            // Обновляем права, если доступ уже есть
            $updateStmt = $this->db->prepare("UPDATE file_share SET permission = ?, updated_at = NOW() WHERE file_id = ? AND user_id = ?");
            $updateStmt->execute([$permission, $fileId, $targetUserId]);
            $message = 'Права доступа обновлены';
        } else {
            // Создаём новую запись о доступе
            $insertStmt = $this->db->prepare("INSERT INTO file_share (file_id, user_id, permission, created_at) VALUES (?, ?, ?, NOW())");
            $insertStmt->execute([$fileId, $targetUserId, $permission]);
            $message = 'Доступ предоставлен';
        }

        echo json_encode(['success' => true, 'message' => $message], JSON_UNESCAPED_UNICODE);
    } catch (PDOException $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Ошибка БД: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
}

    public function shareAdd($fileId, $userId)
    {
        $this->requireAuth();
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $permission = $input['permission'] ?? 'read';
        $this->shareWithIds($fileId, $userId, $permission);
    }

    public function shareRemove($fileId, $userId)
    {
        $this->requireAuth();
        $currentUserId = $_SESSION['user_id'];
        $stmt = $this->db->prepare("SELECT id, user_id FROM file WHERE id = ?");
        $stmt->execute([$fileId]);
        $file = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$file) {
            http_response_code(404);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Файл не найден'], JSON_UNESCAPED_UNICODE);
            return;
        }
        if (!$this->isAdmin() && (int)$file['user_id'] !== (int)$currentUserId) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Нет прав'], JSON_UNESCAPED_UNICODE);
            return;
        }
        if ((int)$file['user_id'] === (int)$userId) {
            http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Нельзя отозвать доступ у владельца файла'], JSON_UNESCAPED_UNICODE);
            return;
        }
        $checkUser = $this->db->prepare("SELECT id FROM user WHERE id = ?");
        $checkUser->execute([$userId]);
        if (!$checkUser->fetch()) {
            http_response_code(404);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Пользователь не найден'], JSON_UNESCAPED_UNICODE);
            return;
        }
        $del = $this->db->prepare("DELETE FROM file_share WHERE file_id = ? AND user_id = ?");
        $del->execute([$fileId, $userId]);
        if ($del->rowCount() === 0) {
            http_response_code(404);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Доступ для указанного пользователя не найден'], JSON_UNESCAPED_UNICODE);
            return;
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => true, 'message' => 'Доступ отозван'], JSON_UNESCAPED_UNICODE);
    }

    private function shareWithIds($fileId, $targetUserId, $permission = 'read')
    {
        $currentUserId = (int)$_SESSION['user_id'];
        $fileId = (int)$fileId;
        $targetUserId = (int)$targetUserId;
        $permission = strtolower(trim((string)$permission));
        header('Content-Type: application/json; charset=utf-8');

        if ($fileId <= 0 || $targetUserId <= 0) {
            http_response_code(400);
            echo json_encode(['error' => 'Некорректный file_id или user_id'], JSON_UNESCAPED_UNICODE);
            return;
        }
        if (!in_array($permission, ['read', 'write'], true)) {
            http_response_code(400);
            echo json_encode(['error' => 'permission должен быть read или write'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $fileStmt = $this->db->prepare("SELECT id, user_id FROM file WHERE id = ?");
        $fileStmt->execute([$fileId]);
        $file = $fileStmt->fetch(PDO::FETCH_ASSOC);
        if (!$file) {
            http_response_code(404);
            echo json_encode(['error' => 'Файл не найден'], JSON_UNESCAPED_UNICODE);
            return;
        }
        if (!$this->isAdmin() && (int)$file['user_id'] !== $currentUserId) {
            http_response_code(403);
            echo json_encode(['error' => 'Нет прав на этот файл'], JSON_UNESCAPED_UNICODE);
            return;
        }
        if ((int)$file['user_id'] === $targetUserId) {
            http_response_code(400);
            echo json_encode(['error' => 'Нельзя выдавать доступ владельцу файла'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $stmt = $this->db->prepare("SELECT id FROM user WHERE id = ?");
        $stmt->execute([$targetUserId]);
        if (!$stmt->fetch()) {
            http_response_code(404);
            echo json_encode(['error' => 'Пользователь не найден'], JSON_UNESCAPED_UNICODE);
            return;
        }
        $check = $this->db->prepare("SELECT id FROM file_share WHERE file_id = ? AND user_id = ?");
        $check->execute([$fileId, $targetUserId]);
        if ($check->fetch()) {
            $this->db->prepare("UPDATE file_share SET permission = ?, updated_at = NOW() WHERE file_id = ? AND user_id = ?")->execute([$permission, $fileId, $targetUserId]);
            echo json_encode(['success' => true, 'message' => 'Права обновлены'], JSON_UNESCAPED_UNICODE);
        } else {
            $this->db->prepare("INSERT INTO file_share (file_id, user_id, permission, created_at) VALUES (?, ?, ?, NOW())")->execute([$fileId, $targetUserId, $permission]);
            echo json_encode(['success' => true, 'message' => 'Доступ предоставлен'], JSON_UNESCAPED_UNICODE);
        }
    }


private function canShareFile($fileId, $userId)
{
    $stmt = $this->db->prepare("SELECT id FROM file WHERE id = ? AND user_id = ?");
    $stmt->execute([$fileId, $userId]);
    if ($stmt->fetch()) {
        return true;
    }

    $stmt = $this->db->prepare("SELECT id FROM file_share WHERE file_id = ? AND user_id = ? AND permission = 'write'");
    $stmt->execute([$fileId, $userId]);

    return $stmt->fetch() !== false;
}


    public function unshare($fileId)
    {
        $this->requireAuth();
        try {
            $input = json_decode(file_get_contents('php://input'), true);
            $targetUserId = $input['user_id'] ?? null;

            if (!$targetUserId) {
                http_response_code(400);
                echo json_encode(['error' => 'ID пользователя обязателен'], JSON_UNESCAPED_UNICODE);
                return;
            }

            $ownerStmt = $this->db->prepare("
                SELECT id FROM file WHERE id = ? AND (user_id = ? OR (SELECT role FROM user WHERE id = ?) = 'admin')
            ");
            $ownerStmt->execute([$fileId, $_SESSION['user_id'], $_SESSION['user_id']]);
            if (!$ownerStmt->fetch()) {
                http_response_code(403);
                echo json_encode(['error' => 'Нет прав на отзыв доступа к этому файлу'], JSON_UNESCAPED_UNICODE);
                return;
            }

            $deleteStmt = $this->db->prepare("DELETE FROM file_share WHERE file_id = ? AND user_id = ?");
            $deleteStmt->execute([$fileId, $targetUserId]);

            if ($deleteStmt->rowCount() > 0) {
                echo json_encode(['success' => true, 'message' => 'Доступ отозван']);
            } else {
                http_response_code(404);
                echo json_encode(['error' => 'Доступ для этого пользователя не найден'], JSON_UNESCAPED_UNICODE);
            }
        } catch (PDOException $e) {
            http_response_code(500);
            echo json_encode(['error' => 'Ошибка БД: ' . $e->getMessage()]);
        }
    }

    public function getUsersList()
{
    $this->requireAuth();
    try {
        if ($this->isAdmin()) {
            $stmt = $this->db->query("SELECT id, email, role FROM user ORDER BY email");
        } else {
            $userId = $_SESSION['user_id'];
            $stmt = $this->db->prepare("
                SELECT DISTINCT u.id, u.email, u.role
                FROM user u
                JOIN file_share fs ON fs.user_id = u.id
                JOIN file f ON f.id = fs.file_id
                WHERE f.user_id = ? OR u.id = ?
                ORDER BY u.email
            ");
            $stmt->execute([$userId, $userId]);
        }

        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($users, JSON_UNESCAPED_UNICODE);
    } catch (PDOException $e) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Ошибка БД: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
}

    private function generateUniqueFileName($directory, $originalName)
    {
        $name = pathinfo($originalName, PATHINFO_FILENAME);
        $extension = pathinfo($originalName, PATHINFO_EXTENSION);
        $counter = 0;
        $newName = $name . '.' . $extension;

        while (file_exists($directory . $newName)) {
            $counter++;
            $newName = $name . '_' . $counter . '.' . $extension;
        }

        return $newName;
    }

    private function getOrCreateDefaultDirectoryId($userId)
    {
        try {
            $userId = (int)$userId;
            if ($userId <= 0) {
                return 0;
            }

            $stmt = $this->db->prepare("SELECT id FROM directory WHERE user_id = ? ORDER BY id ASC LIMIT 1");
            $stmt->execute([$userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row && !empty($row['id'])) {
                return (int)$row['id'];
            }

            $any = $this->db->query("SELECT id FROM directory ORDER BY id ASC LIMIT 1");
            $anyRow = $any ? $any->fetch(PDO::FETCH_ASSOC) : null;
            if ($anyRow && !empty($anyRow['id'])) {
                return (int)$anyRow['id'];
            }

            $create = $this->db->prepare("INSERT INTO directory (name, parent_id, user_id) VALUES (?, ?, ?)");
            $create->execute(['Мои файлы', null, $userId]);
            return (int)$this->db->lastInsertId();
        } catch (Exception $e) {
            return 0;
        }
    }

    private function isFileDirectoryNullable()
    {
        try {
            $stmt = $this->db->query("SHOW COLUMNS FROM file LIKE 'directory_id'");
            $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : null;
            if (!$row || !isset($row['Null'])) {
                return false;
            }
            return strtoupper((string)$row['Null']) === 'YES';
        } catch (Exception $e) {
            return false;
        }
    }
}
