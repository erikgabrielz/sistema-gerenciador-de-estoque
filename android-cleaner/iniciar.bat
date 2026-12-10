@echo off
cd /d "%~dp0"
where python >nul 2>nul
if errorlevel 1 (
    echo Python 3 nao foi encontrado. Instale o Python e tente novamente.
    pause
    exit /b 1
)
python android_cleaner.py
if errorlevel 1 pause
