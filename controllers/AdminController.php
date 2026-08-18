<?php

class AdminController
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    private function requireAdmin()
    {
        if (empty($_SESSION['user_id'])) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Доступ запрещён'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $stmt = $this->db->prepare("SELECT role FROM user WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || ($row['role'] ?? '') !== 'admin') {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Доступ запрещён'], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    public function usersList()
    {
        $this->requireAdmin();
        try {
            $stmt = $this->db->query("SELECT id, email, role FROM user ORDER BY id");
            $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($users, JSON_UNESCAPED_UNICODE);
        } catch (PDOException $e) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Ошибка БД: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }

    public function usersGet($id)
    {
        $this->requireAdmin();
        try {
            $stmt = $this->db->prepare("SELECT id, email, role FROM user WHERE id = ?");
            $stmt->execute([$id]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($user) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode($user, JSON_UNESCAPED_UNICODE);
            } else {
                http_response_code(404);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Пользователь не найден'], JSON_UNESCAPED_UNICODE);
            }
        } catch (PDOException $e) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Ошибка БД: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }

    public function usersDelete($id)
    {
        $this->requireAdmin();
        try {
            if ($id == $_SESSION['user_id']) {
                http_response_code(400);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Нельзя удалить себя'], JSON_UNESCAPED_UNICODE);
                return;
            }
            $stmt = $this->db->prepare("DELETE FROM user WHERE id = ?");
            $stmt->execute([$id]);
            if ($stmt->rowCount() > 0) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => true, 'message' => 'Пользователь удалён'], JSON_UNESCAPED_UNICODE);
            } else {
                http_response_code(404);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Пользователь не найден'], JSON_UNESCAPED_UNICODE);
            }
        } catch (PDOException $e) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Ошибка БД: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }

    public function usersUpdate($id)
    {
        $this->requireAdmin();
        try {
            $input = json_decode(file_get_contents('php://input'), true) ?: [];
            $email = $input['email'] ?? null;
            $role = $input['role'] ?? null;
            $updates = [];
            $params = [];
            if ($email !== null && $email !== '') {
                $updates[] = 'email = ?';
                $params[] = trim($email);
            }
            if ($role !== null && in_array($role, ['user', 'admin'])) {
                $updates[] = 'role = ?';
                $params[] = $role;
            }
            if (empty($updates)) {
                http_response_code(400);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Нет данных для обновления'], JSON_UNESCAPED_UNICODE);
                return;
            }
            $params[] = $id;
            $sql = "UPDATE user SET " . implode(', ', $updates) . " WHERE id = ?";
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => true, 'message' => 'Данные обновлены'], JSON_UNESCAPED_UNICODE);
        } catch (PDOException $e) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Ошибка БД: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }
}
