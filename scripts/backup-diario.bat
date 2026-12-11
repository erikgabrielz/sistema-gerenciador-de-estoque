@echo off
REM Backup diario do ManutencaoPro + faturas do mes.
REM Agende no "Agendador de Tarefas" do Windows para rodar todo dia (ex.: 03:00).
REM Os arquivos ficam em C:\xampp\backups (fora do site).
cd /d "%~dp0.."
if not exist "%~dp0..\..\backups" mkdir "%~dp0..\..\backups"
"C:\xampp\php\php.exe" scripts\backup.php >> "%~dp0..\..\backups\backup.log" 2>&1
