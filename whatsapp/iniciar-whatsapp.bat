@echo off
chcp 65001 >nul
title ManutencaoPro - WhatsApp
cd /d "%~dp0"

where node >nul 2>nul
if errorlevel 1 (
    echo.
    echo  O Node.js nao esta instalado.
    echo  Baixe a versao LTS em https://nodejs.org , instale e abra este arquivo de novo.
    echo.
    pause
    exit /b
)

if not exist node_modules (
    echo Instalando as dependencias pela primeira vez, aguarde...
    call npm install --omit=dev
    if errorlevel 1 (
        echo.
        echo  Nao foi possivel instalar as dependencias. Verifique a internet e tente de novo.
        pause
        exit /b
    )
)

:inicio
node servidor.mjs
echo.
echo O servico parou. Reiniciando em 5 segundos... (feche esta janela para encerrar)
timeout /t 5 >nul
goto inicio
