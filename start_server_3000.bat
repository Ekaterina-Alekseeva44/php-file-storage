@echo off
chcp 65001 >nul
echo Запуск сервера на http://localhost:3000/
echo.
echo Откройте в браузере: http://localhost:3000/
echo Остановка: Ctrl+C
echo.
php -S localhost:3000 router.php
