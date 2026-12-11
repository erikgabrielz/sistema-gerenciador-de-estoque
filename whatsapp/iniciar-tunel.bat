@echo off
chcp 65001 >nul
title ManutencaoPro - Tunel do WhatsApp (ngrok)
cd /d "%~dp0"

REM Deixa a hospedagem (ex.: ProFreeHost) falar com o servico do WhatsApp deste computador.
REM Use junto com o iniciar-whatsapp.bat (as duas janelas abertas).

where ngrok >nul 2>nul
if errorlevel 1 (
    echo.
    echo  O ngrok nao esta instalado.
    echo  1. Crie uma conta gratis em https://ngrok.com
    echo  2. Instale: abra o Prompt de Comando e digite   winget install ngrok.ngrok
    echo     ^(ou baixe em https://ngrok.com/download^)
    echo  3. Copie o seu authtoken do painel do ngrok e rode uma vez:
    echo        ngrok config add-authtoken SEU_TOKEN_DO_NGROK
    echo  4. Abra este arquivo de novo.
    echo.
    pause
    exit /b
)

echo.
echo  Copie o endereco https://....ngrok-free.dev (linha "Forwarding")
echo  e cole em Configuracoes ^> WhatsApp ^> Servidor do WhatsApp.
echo  O endereco e sempre o mesmo, so precisa colar uma vez.
echo.

:inicio
ngrok http 3333
set "NGROK_EXIT=%ERRORLEVEL%"
echo.
if not "%NGROK_EXIT%"=="0" goto erro
echo O tunel parou. Reiniciando em 5 segundos... (feche esta janela para encerrar)
timeout /t 5 >nul
goto inicio

:erro
echo O ngrok encerrou com erro (codigo %NGROK_EXIT%).
echo.
echo Se apareceu ERR_NGROK_4018, falta autenticar o ngrok:
echo  1. Crie ou acesse sua conta em https://dashboard.ngrok.com/
echo  2. Copie o authtoken em https://dashboard.ngrok.com/get-started/your-authtoken
echo  3. No Prompt de Comando, execute: ngrok config add-authtoken SEU_TOKEN_DO_NGROK
echo  4. Execute este arquivo novamente.
echo.
echo Nao use o token do WhatsApp como authtoken do ngrok e nao compartilhe nenhum deles.
pause
exit /b %NGROK_EXIT%
