@echo off
setlocal
cd /d "%~dp0cgv-web"

if not exist ".env" (
    echo Creating .env from .env.example...
    copy /y ".env.example" ".env" >nul
    if errorlevel 1 goto :error
)

if not exist "vendor" (
    echo Installing PHP dependencies...
    call composer install
    if errorlevel 1 goto :error
)

findstr /r /c:"^APP_KEY=..*" ".env" >nul
if errorlevel 1 (
    echo Generating application key...
    call php artisan key:generate --ansi
    if errorlevel 1 goto :error
)

if not exist "node_modules" (
    echo Installing Node dependencies...
    call npm install
    if errorlevel 1 goto :error
)

if not exist "public\build\manifest.json" (
    echo Building frontend assets...
    call npm run build
    if errorlevel 1 goto :error
)

if not exist "database\database.sqlite" (
    echo Creating SQLite database and seeding sample data...
    type nul > "database\database.sqlite"
    call php artisan migrate:fresh --seed --ansi
    if errorlevel 1 goto :error
) else (
    for %%A in ("database\database.sqlite") do if %%~zA==0 (
        echo Seeding empty SQLite database...
        call php artisan migrate:fresh --seed --ansi
        if errorlevel 1 goto :error
    ) else (
        call php artisan migrate --ansi
        if errorlevel 1 goto :error
    )
)

echo.
echo Starting CGV Cinemas (Laravel) at http://127.0.0.1:8000 ...
start /b "" cmd /c "timeout /t 2 /nobreak >nul && start http://127.0.0.1:8000"
pushd public
call php -d upload_max_filesize=100M -d post_max_size=100M -S 127.0.0.1:8000 ..\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php
popd
if errorlevel 1 goto :error
goto :eof

:error
echo.
echo Failed to start CGV Cinemas server.
pause
exit /b 1
