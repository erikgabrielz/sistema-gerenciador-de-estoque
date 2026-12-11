@echo off
cd /d "%~dp0"

set "PYTHON="
py -3.14 -c "import sys" >nul 2>nul
if not errorlevel 1 set "PYTHON=py -3.14"
if not defined PYTHON (
    py -3.12 -c "import sys" >nul 2>nul
    if not errorlevel 1 set "PYTHON=py -3.12"
)

if not defined PYTHON (
    echo Python 3.12 ou 3.14 nao foi encontrado. Instale uma dessas versoes e tente novamente.
    pause
    exit /b 1
)

%PYTHON% -c "import customtkinter, PIL" >nul 2>nul
if errorlevel 1 (
    echo Instalando as dependencias necessarias...
    %PYTHON% -m pip install -r requirements-runtime.txt
    if errorlevel 1 (
        echo Nao foi possivel instalar as dependencias. Verifique a conexao e tente novamente.
        pause
        exit /b 1
    )
)

powershell -NoProfile -ExecutionPolicy Bypass -File "prepare_aapt.ps1"
if errorlevel 1 (
    echo Nao foi possivel preparar o leitor de nomes e icones AAPT.
    pause
    exit /b 1
)

%PYTHON% android_cleaner.py
if errorlevel 1 pause
