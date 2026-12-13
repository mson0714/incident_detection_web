# Start the Accident live worker (ml/accident/live_worker.py) from the web repo. The token is read from this repo's .env
# (ACCIDENT_API_TOKEN), so it never has to be typed. Usage (from the web repo root):  & .\scripts\run-accident-worker.ps1
[CmdletBinding()]
param(
    [int] $Port = 8093,
    [string] $WebUrl = 'http://127.0.0.1:8000',
    [string] $Python = '',
    [string] $Device = ''
)

$ErrorActionPreference = 'Stop'
$WebRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$line = Get-Content (Join-Path $WebRoot '.env') | Where-Object { $_ -match '^ACCIDENT_API_TOKEN=.+' } | Select-Object -First 1
if (-not $line) { throw "ACCIDENT_API_TOKEN is empty in .env: set a long random value first." }
$env:ACCIDENT_API_TOKEN = ($line -replace '^ACCIDENT_API_TOKEN=', '').Trim().Trim('"')
$env:PYTHONIOENCODING = 'utf-8'
$env:PYTHONPATH = $WebRoot

# Python: -Python, else .venv, else the Python 3.12 of the py launcher (torch has no wheels for the newest Python yet).
if (-not $Python) {
    $venv = Join-Path $WebRoot '.venv\Scripts\python.exe'
    if (Test-Path -LiteralPath $venv -PathType Leaf) { $Python = $venv }
    elseif (Get-Command py -ErrorAction SilentlyContinue) { $Python = (& py -3.12 -c 'import sys; print(sys.executable)') }
    if (-not $Python) { $Python = (Get-Command python -ErrorAction Stop).Source }
}
$extra = @()
if ($Device) { $extra += @('--device', $Device) }

Set-Location $WebRoot
Write-Output "Python: $Python"
& $Python -m ml.accident.live_worker --port $Port --web-url $WebUrl @extra
