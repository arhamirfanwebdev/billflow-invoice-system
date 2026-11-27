@echo off
title InvoQuick 3-Node Cluster & Load Balancer Launcher
color 0A

echo =========================================================================
echo       INVOQUICK 3-NODE CLUSTER + SOFTWARE LOAD BALANCER STARTER
echo =========================================================================
echo.
echo Starting 3 Backend Application Server Nodes:
echo   [1] Node 1: http://127.0.0.1:8001 (Primary Web Worker)
echo   [2] Node 2: http://127.0.0.1:8002 (Secondary Web Worker)
echo   [3] Node 3: http://127.0.0.1:8003 (Failover / Burst Worker)
echo.
echo Starting Gateway Load Balancer:
echo   [+] Load Balancer: http://127.0.0.1:8000
echo.
echo =========================================================================

set PHP_BIN=E:\xamp\php\php.exe
set APP_DIR=E:\xamp\htdocs\invoice

rem Launch Node 1
start "InvoQuick - Node 1 (8001)" /MIN cmd /c "set NODE_ID=node-1&& set NODE_ROLE=Primary&& %PHP_BIN% -S 127.0.0.1:8001 -t %APP_DIR%"

rem Launch Node 2
start "InvoQuick - Node 2 (8002)" /MIN cmd /c "set NODE_ID=node-2&& set NODE_ROLE=Secondary&& %PHP_BIN% -S 127.0.0.1:8002 -t %APP_DIR%"

rem Launch Node 3
start "InvoQuick - Node 3 (8003)" /MIN cmd /c "set NODE_ID=node-3&& set NODE_ROLE=Burst-Failover&& %PHP_BIN% -S 127.0.0.1:8003 -t %APP_DIR%"

rem Launch Software Load Balancer Gateway
start "InvoQuick - Load Balancer (8000)" /MIN cmd /c "%PHP_BIN% -S 127.0.0.1:8000 %APP_DIR%\cluster\load_balancer.php"

echo.
echo All 3 Cluster Nodes + Load Balancer Gateway are running!
echo Access the application via Load Balancer at:
echo   --^> http://localhost:8000/login.php
echo Check Cluster Health & Status at:
echo   --^> http://localhost:8000/?lb_status=1
echo.
pause
