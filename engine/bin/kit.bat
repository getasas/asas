@echo off
rem Windows wrapper: runs bin\kit with the PHP on the PATH (set KIT_PHP to use another php).
rem "call" matters: when php is itself a .bat (Herd), control must come back here.
if defined KIT_PHP (
    call "%KIT_PHP%" "%~dp0kit" %*
) else (
    call php "%~dp0kit" %*
)
exit /b %ERRORLEVEL%
