@echo off
setlocal
cd /d "%~dp0"

python -m pip install -r requirements-build.txt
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

python -m PyInstaller --clean --noconfirm --onefile --windowed --name AssistenteLimpezaAndroid ^
    --collect-all customtkinter ^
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
