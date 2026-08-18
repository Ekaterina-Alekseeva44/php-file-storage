<?php

class DirectoryController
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

    public function list()
    {
        $this->requireAuth();
        try {
            $userId = (int)$_SESSION['user_id'];
            if ($this->isAdmin()) {
                $stmt = $this->db->query("SELECT id, name, parent_id, user_id, created_at FROM directory ORDER BY created_at DESC, id DESC");
            } else {
                $stmt = $this->db->prepare("SELECT id, name, parent_id, user_id, created_at FROM directory WHERE user_id = ? ORDER BY created_at DESC, id DESC");
                $stmt->execute([$userId]);
            }
            $dirs = $stmt->fetchAll(PDO::FETCH_ASSOC);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($dirs, JSON_UNESCAPED_UNICODE);
        } catch (PDOException $e) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Ошибка БД: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }

    public function add()
    {
        $this->requireAuth();
        try {
            $input = json_decode(file_get_contents('php://input'), true);
            $name = $input['name'] ?? '';
            $parentId = isset($input['parent_id']) ? (int) $input['parent_id'] : null;
            $userId = $_SESSION['user_id'];
            if (empty($name)) {
                http_response_code(400);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Имя каталога обязательно'], JSON_UNESCAPED_UNICODE);
                return;
            }
            if ($parentId !== null && $parentId > 0) {
                $check = $this->db->prepare("SELECT id FROM directory WHERE id = ? AND user_id = ?");
                $check->execute([$parentId, $userId]);
                if (!$check->fetch()) {
                    http_response_code(400);
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['error' => 'Родительский каталог не найден'], JSON_UNESCAPED_UNICODE);
                    return;
                }
            } else {
                $parentId = $this->resolveDefaultParentId($userId);
            }
            $stmt = $this->db->prepare("INSERT INTO directory (name, parent_id, user_id) VALUES (?, ?, ?)");
            $stmt->execute([$name, $parentId, $userId]);
            $id = (int) $this->db->lastInsertId();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => true, 'id' => $id, 'message' => 'Каталог создан'], JSON_UNESCAPED_UNICODE);
        } catch (PDOException $e) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Ошибка БД: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }

    private function resolveDefaultParentId($userId)
    {
        if ($this->isDirectoryParentNullable()) {
            return null;
        }
        $first = $this->db->prepare("SELECT id FROM directory WHERE user_id = ? ORDER BY id ASC LIMIT 1");
        $first->execute([$userId]);
        $row = $first->fetch(PDO::FETCH_ASSOC);
        if ($row && isset($row['id'])) {
            return (int)$row['id'];
        }
        return 0;
    }

    private function isDirectoryParentNullable()
    {
        try {
            $stmt = $this->db->query("SHOW COLUMNS FROM directory LIKE 'parent_id'");
            $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : null;
            if (!$row || !isset($row['Null'])) {
                return false;
            }
            return strtoupper((string)$row['Null']) === 'YES';
        } catch (Exception $e) {
            return false;
        }
    }

    public function rename()
    {
        $this->requireAuth();
        try {
            $input = json_decode(file_get_contents('php://input'), true);
            $id = isset($input['id']) ? (int) $input['id'] : 0;
            $name = $input['name'] ?? '';
            $userId = $_SESSION['user_id'];
            if ($id <= 0 || empty($name)) {
                http_response_code(400);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'id и name обязательны'], JSON_UNESCAPED_UNICODE);
                return;
            }
            $stmt = $this->db->prepare("UPDATE directory SET name = ? WHERE id = ? AND user_id = ?");
            $stmt->execute([$name, $id, $userId]);
            if ($stmt->rowCount() > 0) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => true, 'message' => 'Каталог переименован'], JSON_UNESCAPED_UNICODE);
            } else {
                http_response_code(404);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Каталог не найден'], JSON_UNESCAPED_UNICODE);
            }
        } catch (PDOException $e) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Ошибка БД: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }

    public function get($id)
    {
        $this->requireAuth();
        try {
            $userId = $_SESSION['user_id'];
            $stmt = $this->db->prepare("SELECT id, name, parent_id, user_id, created_at FROM directory WHERE id = ? AND user_id = ?");
            $stmt->execute([$id, $userId]);
            $dir = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$dir) {
                http_response_code(404);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Каталог не найден'], JSON_UNESCAPED_UNICODE);
                return;
            }
            // Список файлов в этой папке
            $filesStmt = $this->db->prepare("SELECT id, name, directory_id, user_id, size, created_at FROM file WHERE directory_id = ? ORDER BY name");
            $filesStmt->execute([$id]);
            $dir['files'] = $filesStmt->fetchAll(PDO::FETCH_ASSOC);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($dir, JSON_UNESCAPED_UNICODE);
        } catch (PDOException $e) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Ошибка БД: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }

    public function delete($id)
    {
        $this->requireAuth();
        try {
            $userId = $_SESSION['user_id'];
            $stmt = $this->db->prepare("DELETE FROM directory WHERE id = ? AND user_id = ?");
            $stmt->execute([$id, $userId]);
            if ($stmt->rowCount() > 0) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => true, 'message' => 'Каталог удалён'], JSON_UNESCAPED_UNICODE);
            } else {
                http_response_code(404);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Каталог не найден'], JSON_UNESCAPED_UNICODE);
            }
        } catch (PDOException $e) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Ошибка БД: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }
}
