@echo off
setlocal
set "PATH=%~dp0..\.tools\php84;%PATH%"
"%~dp0..\.tools\php84\php.exe" "C:\composer\composer.phar" %*
