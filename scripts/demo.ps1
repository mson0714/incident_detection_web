# Start or stop the local demo stack (MySQL, web, and only the workers you ask for).
# Workers read their tokens from .env (scripts/run-*-worker.ps1), so no token is typed here.
#
#   & .\scripts\demo.ps1                              # MySQL + web only
#   & .\scripts\demo.ps1 -Workers accident            # + Accident worker
#   & .\scripts\demo.ps1 -Workers redlight,helmet     # two light workers together
#   & .\scripts\demo.ps1 -Stop accident               # stop one worker (by its port)
#   & .\scripts\demo.ps1 -Stop all                    # stop every worker (the web keeps running)
[CmdletBinding()]
param(
    [ValidateSet('accident', 'flood', 'redlight', 'helmet')]
    [string[]] $Workers = @(),
    [ValidateSet('accident', 'flood', 'redlight', 'helmet', 'all')]
    [string[]] $Stop = @(),
    [string] $Python = '',
    [string] $MysqlExe = 'C:\xampp\mysql\bin\mysqld.exe',
    [string] $MysqlIni = 'C:\xampp\mysql\bin\my.ini'
)

$ErrorActionPreference = 'Stop'
$WebRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$Ports = @{ redlight = 8091; helmet = 8092; accident = 8093; flood = 8094 }

function Test-Listening([int] $Port) {
    [bool](Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue)
}

if ($Stop.Count -gt 0) {
    $names = if ($Stop -contains 'all') { $Ports.Keys } else { $Stop }
    foreach ($name in $names) {
        $conn = Get-NetTCPConnection -LocalPort $Ports[$name] -State Listen -ErrorAction SilentlyContinue | Select-Object -First 1
        if ($conn) {
            Stop-Process -Id $conn.OwningProcess -Force
            Write-Output "Stopped $name (port $($Ports[$name]))."
        } else {
            Write-Output "$name is not running."
        }
    }
    return
}

if (-not (Test-Listening 3306)) {
    if (Test-Path -LiteralPath $MysqlExe) {
        Start-Process -FilePath $MysqlExe -ArgumentList "--defaults-file=$MysqlIni", '--standalone' -WindowStyle Minimized
        Write-Output 'Started MySQL.'
    } else {
        Write-Warning "MySQL is not running and $MysqlExe was not found: start your database first."
    }
}

if (-not (Test-Listening 8000)) {
    Start-Process powershell -ArgumentList '-NoExit', '-Command', "cd '$WebRoot'; php artisan serve --host=127.0.0.1 --port=8000"
    Write-Output 'Started web on http://127.0.0.1:8000.'
}

if ($Workers.Count -gt 2) {
    Write-Warning 'More than 2 workers at once can run an 8 GB machine out of memory (Accident ~3 GB, Flood 1-3 GB).'
}
foreach ($name in $Workers) {
    if (Test-Listening $Ports[$name]) {
        Write-Output "$name already running (port $($Ports[$name]))."
        continue
    }
    $cmd = "cd '$WebRoot'; & .\scripts\run-$name-worker.ps1"
    if ($Python) { $cmd += " -Python '$Python'" }
    Start-Process powershell -ArgumentList '-NoExit', '-Command', $cmd
    Write-Output "Started $name worker (port $($Ports[$name])); the model takes 20-60 s to load."
}
