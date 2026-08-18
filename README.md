# Cloud Storage — REST API

Веб-приложение «Облачное хранилище» с REST API для управления пользователями, файлами, каталогами и общим доступом. Backend на PHP без фреймворков, фронтенд — статическая сборка (React).

---

## Описание проекта

- **Назначение:** API для облачного хранилища: регистрация и авторизация, управление профилем, файлами и каталогами, общий доступ к файлам, админ-функции для пользователей.
- **Стек:** PHP 7.4+, MySQL/MariaDB, Apache (mod_rewrite), опционально Postman для тестирования API.
- **Архитектура:** Единая точка входа `index.php`, маршрутизация по URI и методу HTTP, контроллеры для AUTH, USERS, ADMIN, FILES, DIRECTORIES, FILES/SHARE. Сессии для авторизации.

---

## Системные требования

| Компонент        | Требование |
|------------------|------------|
| PHP              | 7.4 или выше (рекомендуется 8.x) |
| MySQL / MariaDB  | 5.7+ / 10.2+ |
| Apache           | 2.4+ с mod_rewrite |
| Расширения PHP   | PDO, pdo_mysql, json, mbstring, session |
| Браузер          | Для статического фронтенда — любой современный |
| Postman (опц.)   | Для отладки REST-запросов |

Проверка версии PHP:
```bash
php -v
```

---

## Установка приложения

### 1. Клонирование / копирование проекта

Скопируйте каталог проекта в нужное место (например, в каталог веб-сервера XAMPP).

### 2. База данных

1. Создайте БД (если ещё не создана):
   ```sql
   CREATE DATABASE IF NOT EXISTS example CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
2. Импортируйте структуру и тестовые данные:
   ```bash
   mysql -u root -p example < db.sql
   ```
   Или в phpMyAdmin: выбрать БД `example` → вкладка «Импорт» → выбрать файл `db.sql` → выполнить.

Пароль тестовых пользователей (см. `db.sql`): **12345678**.

### 3. Подключение к БД в коде

В `index.php` используется подключение:

- Хост: `localhost`
- База: `example`
- Пользователь: `root`
- Пароль: пустой

При необходимости измените строку подключения в `index.php`:

```php
$db = new PDO('mysql:host=localhost;dbname=example;charset=utf8', 'root', '');
```

### 4. Веб-сервер (Apache)

- Включите `mod_rewrite`.
- DocumentRoot укажите на каталог с проектом (где лежит `index.php`).
- В каталоге проекта должен быть включён `AllowOverride All`, в `.htaccess` — правила перенаправления запросов на `index.php` (уже настроено в проекте).

Проверка: откройте в браузере `http://127.0.0.1/test.php` — должна отображаться страница `phpinfo()`.

### 5. Сессии и куки

Для авторизации используются сессии PHP. Убедитесь, что в запросах к API передаются те же куки, что возвращает сервер при логине (например, при тестах из Postman — включите отправку cookies).

---

## Маршруты API (краткое описание и примеры)

Базовый URL: `http://127.0.0.1/` (или ваш хост). Тело запросов — JSON, кодировка UTF-8.

---

### AUTH

#### POST /register

Регистрация нового пользователя.

**Тело запроса:**
```json
{
    "email": "newuser@example.com",
    "password": "12345678"
}
```

**Пример ответа (успех):**
```json
{
    "success": true,
    "message": "Регистрация успешна"
}
```

---

#### POST /login

Вход в систему. В ответ устанавливаются сессия и куки.

**Тело запроса:**
```json
{
    "email": "test@test.com",
    "password": "12345678"
}
```

**Пример ответа (успех):**
```json
{
    "success": true,
    "message": "Успешный вход",
    "user_id": 1,
    "role": "user"
}
```

---

#### GET /logout

Выход из системы (уничтожение сессии).

**Тело не требуется.**

**Пример ответа:**
```json
{
    "success": true,
    "message": "Выход выполнен"
}
```

---

#### GET /reset_password и POST /reset_password

Сброс пароля (инициация: отправка ссылки/токена на email).

- **GET:** параметр в query: `?email=user@example.com`
- **POST:** тело JSON:

```json
{
    "email": "user@example.com"
}
```

**Пример ответа (успех):**
```json
{
    "success": true,
    "message": "Инструкция по сбросу пароля отправлена на email"
}
```

---

### USERS

#### GET /user/search/{email}

Поиск пользователей по email (подстрока). В пути передаётся часть email (можно кодировать, например `user%40example.com`).

**Пример:** `GET /user/search/user1`

**Пример ответа:** массив пользователей (id, email, role).

```json
[
    { "id": 2, "email": "user1@example.com", "role": "user" }
]
```

---

#### GET /users/list

Список пользователей (id, email, role). Доступ без обязательной авторизации в текущей реализации; при необходимости можно ограничить.

**Пример ответа:**
```json
[
    { "id": 1, "email": "admin@example.com", "role": "admin" },
    { "id": 2, "email": "user1@example.com", "role": "user" }
]
```

---

#### GET /users/get/{id}

Получение пользователя по ID.

**Пример:** `GET /users/get/1`

**Пример ответа:**
```json
{
    "id": 1,
    "email": "admin@example.com",
    "role": "admin"
}
```

---

#### PUT /users/update

Обновление профиля текущего пользователя (по сессии). Тело — поля для обновления.

**Тело запроса (пример):**
```json
{
    "email": "newemail@example.com",
    "password": "newpassword123"
}
```

Можно передать только `email` или только `password`.

**Пример ответа:**
```json
{
    "success": true,
    "message": "Данные обновлены"
}
```

---

### ADMIN

Все маршруты ниже требуют роль **admin** в сессии.

#### GET /admin/users/list

Список всех пользователей (id, email, role, created_at).

**Пример ответа:**
```json
[
    { "id": 1, "email": "admin@example.com", "role": "admin", "created_at": "2024-01-01 12:00:00" }
]
```

---

#### GET /admin/users/get/{id}

Получение пользователя по ID (админ).

**Пример:** `GET /admin/users/get/1`

---

#### DELETE /admin/users/delete/{id}

Удаление пользователя по ID. Нельзя удалить себя.

**Пример:** `DELETE /admin/users/delete/2`

**Пример ответа:**
```json
{
    "success": true,
    "message": "Пользователь удалён"
}
```

---

#### PUT /admin/users/update/{id}

Обновление пользователя админом (email, role).

**Пример:** `PUT /admin/users/update/2`

**Тело запроса:**
```json
{
    "email": "updated@example.com",
    "role": "admin"
}
```

**Пример ответа:**
```json
{
    "success": true,
    "message": "Данные обновлены"
}
```

---

### FILES

Маршруты файлов требуют авторизации (сессия). Файлы принадлежат пользователю; при необходимости можно добавить загрузку бинарных файлов.

#### GET /files/list

Список файлов текущего пользователя.

**Пример ответа:**
```json
[
    {
        "id": 1,
        "name": "readme.txt",
        "directory_id": 1,
        "user_id": 1,
        "size": 1024,
        "created_at": "2024-01-01 12:00:00"
    }
]
```

---

#### GET /files/get/{id}

Получение файла по ID (владелец или пользователь с общим доступом).

**Пример:** `GET /files/get/1`

---

#### POST /files/add

Добавление записи о файле (метаданные).

**Тело запроса:**
```json
{
    "name": "document.pdf",
    "directory_id": 1,
    "size": 102400
}
```

`directory_id` и `size` опциональны.

**Пример ответа:**
```json
{
    "success": true,
    "id": 4,
    "message": "Файл добавлен"
}
```

---

#### PUT /files/rename

Переименование файла (владелец).

**Тело запроса:**
```json
{
    "id": 1,
    "name": "new-name.pdf"
}
```

**Пример ответа:**
```json
{
    "success": true,
    "message": "Файл переименован"
}
```

---

#### DELETE /files/remove/{id}

Удаление файла по ID (владелец).

**Пример:** `DELETE /files/remove/1`

**Пример ответа:**
```json
{
    "success": true,
    "message": "Файл удалён"
}
```

---

### DIRECTORIES

Требуется авторизация.

#### POST /directories/add

Создание каталога.

**Тело запроса:**
```json
{
    "name": "Мои документы",
    "parent_id": 1
}
```

`parent_id` опционально (корневой каталог — null).

**Пример ответа:**
```json
{
    "success": true,
    "id": 4,
    "message": "Каталог создан"
}
```

---

#### PUT /directories/rename

Переименование каталога.

**Тело запроса:**
```json
{
    "id": 1,
    "name": "Новое имя каталога"
}
```

---

#### GET /directories/get/{id}

Получение каталога по ID.

**Пример:** `GET /directories/get/1`

**Пример ответа:**
```json
{
    "id": 1,
    "name": "Документы",
    "parent_id": null,
    "user_id": 1,
    "created_at": "2024-01-01 12:00:00"
}
```

---

#### DELETE /directories/delete/{id}

Удаление каталога по ID (владелец).

**Пример:** `DELETE /directories/delete/1`

**Пример ответа:**
```json
{
    "success": true,
    "message": "Каталог удалён"
}
```

---

### FILES / SHARE

Управление общим доступом к файлу (владелец).

#### GET /files/share/{id}

Список пользователей, которым открыт доступ к файлу.

**Пример:** `GET /files/share/1`

**Пример ответа:**
```json
[
    { "id": 1, "user_id": 2, "email": "user2@example.com" }
]
```

---

#### PUT /files/share/{id}/{user_id}

Дать доступ к файлу пользователю с ID `user_id`.

**Пример:** `PUT /files/share/1/2`

**Пример ответа:**
```json
{
    "success": true,
    "message": "Доступ предоставлен"
}
```

---

#### DELETE /files/share/{id}/{user_id}

Отозвать доступ к файлу у пользователя.

**Пример:** `DELETE /files/share/1/2`

**Пример ответа:**
```json
{
    "success": true,
    "message": "Доступ отозван"
}
```

---

## Файлы проекта

| Файл / каталог | Назначение |
|----------------|------------|
| `index.php` | Точка входа, маршрутизация, подключение к БД |
| `autoload.php` | Подключение автозагрузки и контроллеров |
| `db.sql` | Создание таблиц и тестовые данные для БД `example` |
| `test.php` | Проверка PHP (`phpinfo()`) |
| `.htaccess` | Перенаправление запросов на `index.php` |
| `controllers/` | UserController, AdminController, FileController, DirectoryController |
| `README.md` | Описание проекта и API (этот файл) |
| `SETUP.md` | Пошаговая настройка окружения по ТЗ |

---

## Тестирование API (Postman)

1. Установите Postman.
2. Создайте запросы с методом и URL как в разделе «Маршруты API».
3. Для POST/PUT укажите тело типа **raw → JSON** и соответствующий JSON.
4. После вызова POST /login сохраняйте и отправляйте куки сессии в последующих запросах (или включите автоматическое сохранение куков в Postman), чтобы работали маршруты, требующие авторизации и админа.

Тестовые пользователи после импорта `db.sql`:

- `admin@example.com` / `12345678` (роль admin)
- `user1@example.com` / `12345678`
- `user2@example.com` / `12345678`
