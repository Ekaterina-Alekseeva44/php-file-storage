<?php

class UserController
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
    }

    public function login()
    {
        try {
            $input = json_decode(file_get_contents('php://input'), true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                http_response_code(400);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Некорректный JSON'], JSON_UNESCAPED_UNICODE);
                return;
            }

            $email = $input['email'] ?? '';
            $password = $input['password'] ?? '';

            if (empty($email) || empty($password)) {
                http_response_code(400);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Email и пароль обязательны'], JSON_UNESCAPED_UNICODE);
                return;
            }

            // Ищем пользователя по email
            $stmt = $this->db->prepare("SELECT id, email, password_hash, role FROM user WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Неверный email или пароль'], JSON_UNESCAPED_UNICODE);
                return;
            }

            // Проверяем пароль
            if (!password_verify($password, $user['password_hash'])) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Неверный email или пароль'], JSON_UNESCAPED_UNICODE);
                return;
            }

            // Успешная авторизация — сохраняем в сессию
            $_SESSION['user_id'] = (int)$user['id'];
            $_SESSION['role'] = $user['role'];

            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => true,
                'message' => 'Успешный вход',
                'user_id' => (int)$user['id'],
                'role' => $user['role']
            ], JSON_UNESCAPED_UNICODE);
        } catch (PDOException $e) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Ошибка БД: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }

    public function me()
    {
        if (empty($_SESSION['user_id'])) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Не авторизован'], JSON_UNESCAPED_UNICODE);
            return;
        }
        try {
            $stmt = $this->db->prepare("SELECT id, email, role FROM user WHERE id = ?");
            $stmt->execute([$_SESSION['user_id']]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$user) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Пользователь не найден'], JSON_UNESCAPED_UNICODE);
                return;
            }
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'id' => (int)$user['id'],
                'email' => $user['email'],
                'role' => $user['role']
            ], JSON_UNESCAPED_UNICODE);
        } catch (PDOException $e) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Ошибка БД'], JSON_UNESCAPED_UNICODE);
        }
    }

    public function logout()
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => true, 'message' => 'Выход выполнен'], JSON_UNESCAPED_UNICODE);
    }

    public function changePassword()
    {
        if (empty($_SESSION['user_id'])) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Необходима авторизация'], JSON_UNESCAPED_UNICODE);
            return;
        }
        try {
            $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
            if (strpos($contentType, 'application/json') !== false) {
                $input = json_decode(file_get_contents('php://input'), true) ?: [];
            } else {
                $input = $_POST;
            }
            $oldPassword = $input['old_password'] ?? $input['formBasicOldPassword'] ?? '';
            $newPassword = $input['new_password'] ?? $input['formBasicNewPassword'] ?? '';
            if (empty($oldPassword) || empty($newPassword)) {
                http_response_code(400);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Текущий и новый пароль обязательны'], JSON_UNESCAPED_UNICODE);
                return;
            }
            if (strlen($newPassword) < 6) {
                http_response_code(400);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Новый пароль должен быть не менее 6 символов'], JSON_UNESCAPED_UNICODE);
                return;
            }
            $stmt = $this->db->prepare("SELECT password_hash FROM user WHERE id = ?");
            $stmt->execute([$_SESSION['user_id']]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$user || !password_verify($oldPassword, $user['password_hash'])) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['error' => 'Неверный текущий пароль'], JSON_UNESCAPED_UNICODE);
                return;
            }
            $hash = password_hash($newPassword, PASSWORD_DEFAULT);
            $stmt = $this->db->prepare("UPDATE user SET password_hash = ? WHERE id = ?");
            $stmt->execute([$hash, $_SESSION['user_id']]);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => true, 'message' => 'Пароль успешно изменён'], JSON_UNESCAPED_UNICODE);
        } catch (Exception $e) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Ошибка сервера'], JSON_UNESCAPED_UNICODE);
        }
    }

    public function searchByEmail($email)
    {
        if (empty($_SESSION['user_id'])) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Необходима авторизация'], JSON_UNESCAPED_UNICODE);
            return;
        }
        $email = trim($email);
        if (strlen($email) < 2) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([], JSON_UNESCAPED_UNICODE);
            return;
        }
        try {
            $stmt = $this->db->prepare("SELECT id, email FROM user WHERE email LIKE ? AND id != ?");
            $stmt->execute(['%' . $email . '%', $_SESSION['user_id']]);
            $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($users, JSON_UNESCAPED_UNICODE);
        } catch (PDOException $e) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Ошибка БД'], JSON_UNESCAPED_UNICODE);
        }
    }

    public function register() {
    try {
        $input = json_decode(file_get_contents('php://input'), true);

        // Проверка JSON
        if (json_last_error() !== JSON_ERROR_NONE) {
            http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Некорректный JSON'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $email = trim($input['email'] ?? '');
        $password = $input['password'] ?? '';

        // Валидация email
        if (empty($email)) {
            http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Email обязателен'], JSON_UNESCAPED_UNICODE);
            return;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Неверный формат email'], JSON_UNESCAPED_UNICODE);
            return;
        }

        // Валидация пароля
        if (empty($password) || strlen($password) < 6) {
            http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Пароль должен быть не менее 6 символов'], JSON_UNESCAPED_UNICODE);
            return;
        }

        // Проверяем, существует ли пользователь
        $stmt = $this->db->prepare("SELECT id FROM user WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            http_response_code(409); 
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Пользователь с таким email уже существует'], JSON_UNESCAPED_UNICODE);
            return;
        }

        // Хешируем пароль
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        // Создаём пользователя
        $stmt = $this->db->prepare("INSERT INTO user (email, password_hash, role) VALUES (?, ?, 'user')");
        $stmt->execute([$email, $passwordHash]);

        // Успех
        http_response_code(201);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'message' => 'Регистрация успешна'
        ], JSON_UNESCAPED_UNICODE);
    } catch (PDOException $e) {
        error_log('DB Error in register: ' . $e->getMessage());
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Ошибка БД: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
    } catch (Exception $e) {
        error_log('Register error: ' . $e->getMessage());
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Ошибка сервера'], JSON_UNESCAPED_UNICODE);
    }
}

}
