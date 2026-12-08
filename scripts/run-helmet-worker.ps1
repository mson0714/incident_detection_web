[CmdletBinding()]
param(
    [string] $HostAddress = '127.0.0.1',
    [int] $Port = 8092,
    [string] $Python = '',
    [string] $Device = 'auto'
)

$ErrorActionPreference = 'Stop'
$WebRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$HelmetRoot = (Resolve-Path (Join-Path $WebRoot '..\helmet_ai')).Path

if (-not $Python) {
    $candidates = @(
        (Join-Path $HelmetRoot '.venv\Scripts\python.exe'),
        (Join-Path $WebRoot '..\red_light_ai\.venv\Scripts\python.exe')
    )
    $Python = $candidates | Where-Object { Test-Path -LiteralPath $_ -PathType Leaf } | Select-Object -First 1
    if (-not $Python) { $Python = (Get-Command python -ErrorAction Stop).Source }
}
if (-not (Test-Path -LiteralPath $Python -PathType Leaf)) {
    throw "Python executable not found: $Python"
}

$env:PYTHONPATH = "$HelmetRoot;$WebRoot"
$env:HELMET_DEVICE = $Device

Write-Output "Helmet source: $HelmetRoot"
Write-Output "Python: $Python"
Write-Output "Worker: http://${HostAddress}:$Port (device=$Device)"
& $Python -c "from pathlib import Path; from helmet_detection.inference import load_model; import ml.helmet_detection.service as s; load_model(Path(s.WEIGHTS)); print('checkpoint:', s.WEIGHTS); print('profile:', s.runtime()[2])"
if ($LASTEXITCODE -ne 0) { throw 'Helmet checkpoint validation failed.' }

& $Python -m uvicorn ml.helmet_detection.service:app --app-dir $WebRoot --host $HostAddress --port $Port
