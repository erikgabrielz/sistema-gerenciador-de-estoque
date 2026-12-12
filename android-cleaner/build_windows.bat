@echo off
setlocal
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
    exit /b 1
)

%PYTHON% -m pip install -r requirements-build.txt
if errorlevel 1 exit /b 1

if not exist "platform-tools\adb.exe" (
    echo Baixando Android Platform Tools do site oficial do Google...
    powershell -NoProfile -ExecutionPolicy Bypass -Command "$ErrorActionPreference='Stop'; $ProgressPreference='SilentlyContinue'; Invoke-WebRequest -Uri 'https://dl.google.com/android/repository/platform-tools-latest-windows.zip' -OutFile 'platform-tools.zip'; Expand-Archive -LiteralPath 'platform-tools.zip' -DestinationPath '.' -Force; Remove-Item -LiteralPath 'platform-tools.zip'"
    if errorlevel 1 exit /b 1
)

if not exist "platform-tools\adb.exe" (
    echo Nao foi possivel localizar adb.exe no pacote oficial.
    exit /b 1
)

powershell -NoProfile -ExecutionPolicy Bypass -File "prepare_aapt.ps1"
if errorlevel 1 exit /b 1

rem aapt2.exe (opcional) ajuda a ler nomes e icones de APKs mais novos
set "AAPT2_ARG="
if exist "tools\aapt2.exe" set "AAPT2_ARG=--add-binary tools\aapt2.exe;tools"

%PYTHON% -m pytest -q test_android_cleaner.py test_adware_rules.py
if errorlevel 1 (
    echo Os testes falharam. Corrija antes de gerar o executavel.
    exit /b 1
)

%PYTHON% -m PyInstaller --clean --noconfirm --onefile --windowed --name AssistenteLimpezaAndroid ^
    --collect-all customtkinter ^
    --hidden-import adware_rules --hidden-import license_check %AAPT2_ARG% ^
    --add-binary "platform-tools\adb.exe;platform-tools" ^
    --add-binary "platform-tools\AdbWinApi.dll;platform-tools" ^
    --add-binary "platform-tools\AdbWinUsbApi.dll;platform-tools" ^
    --add-binary "tools\aapt.exe;tools" ^
    --add-data "platform-tools\NOTICE.txt;." ^
    android_cleaner.py
if errorlevel 1 exit /b 1

copy /Y "platform-tools\NOTICE.txt" "dist\NOTICE-Android-Platform-Tools.txt" >nul
if errorlevel 1 exit /b 1
copy /Y "tools\NOTICE-Android-Build-Tools.txt" "dist\NOTICE-Android-Build-Tools.txt" >nul
if errorlevel 1 exit /b 1

echo Executavel criado em dist\AssistenteLimpezaAndroid.exe
echo Mantenha os dois arquivos NOTICE junto do executavel ao distribuir.
endlocal
