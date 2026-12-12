[CmdletBinding()]
param(
    [string] $HostAddress = '127.0.0.1',
    [int] $Port = 8091,
    [string] $Python = '',
    [string] $VehicleWeights = '',
    [string] $LightWeights = ''
)

$ErrorActionPreference = 'Stop'
$WebRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path

if (-not $Python) {
    $candidates = @(
        (Join-Path $WebRoot '.venv\Scripts\python.exe'),
        (Join-Path $WebRoot '..\red_light_ai\.venv\Scripts\python.exe'),
        (Join-Path $WebRoot '..\helmet_ai\.venv\Scripts\python.exe')
    )
    $Python = $candidates | Where-Object { Test-Path -LiteralPath $_ -PathType Leaf } | Select-Object -First 1
    if (-not $Python) { $Python = (Get-Command python -ErrorAction Stop).Source }
}
if (-not (Test-Path -LiteralPath $Python -PathType Leaf)) {
    throw "Python executable not found: $Python"
}

$env:PYTHONPATH = $WebRoot
if ($VehicleWeights) {
    $env:REDLIGHT_VEHICLE_MODEL = $VehicleWeights
}
if ($LightWeights) {
    $env:REDLIGHT_LIGHT_MODEL = $LightWeights
}

Write-Output "Web root: $WebRoot"
Write-Output "Python: $Python"
Write-Output "Worker: http://${HostAddress}:$Port"
& $Python -c "import sys; import ml.redlight.service as s; print('vehicle:', s.VEHICLE_WEIGHTS); print('light:', s.LIGHT_WEIGHTS); print('cameras:', s.CAMERA_DIR); missing = [str(p) for p in (s.VEHICLE_WEIGHTS, s.LIGHT_WEIGHTS) if not p.is_file()]; sys.exit('Missing weights: ' + ', '.join(missing)) if missing else None"
if ($LASTEXITCODE -ne 0) {
    throw "Red Light weights missing. Place vehicle/best.pt and light/best.pt under ml\models\redlight\ (or set REDLIGHT_VEHICLE_MODEL / REDLIGHT_LIGHT_MODEL)."
}

& $Python -m uvicorn ml.redlight.service:app --app-dir $WebRoot --host $HostAddress --port $Port
