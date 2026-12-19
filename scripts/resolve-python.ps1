<#
.SYNOPSIS
    Resolves the Python 3.12-capable interpreter for local ML worker scripts.
#>
[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [string] $WebRoot,
    [string] $Python = '',
    [string[]] $ExtraVenvPaths = @()
)

if ($Python) {
    if (-not (Test-Path -LiteralPath $Python -PathType Leaf)) {
        throw "Python executable not found: $Python"
    }
    return $Python
}

$candidates = @((Join-Path $WebRoot '.venv\Scripts\python.exe')) + $ExtraVenvPaths
$resolved = $candidates | Where-Object { Test-Path -LiteralPath $_ -PathType Leaf } | Select-Object -First 1
if ($resolved) { return $resolved }

# Torch/ML dependencies target Python 3.12 before falling back to the newest global `python` (e.g. 3.14).
if (Get-Command py -ErrorAction SilentlyContinue) {
    $prevErrorAction = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        $py312 = (& py -3.12 -c 'import sys; print(sys.executable)' 2>$null)
        if ($LASTEXITCODE -eq 0 -and $py312) {
            $py312 = "$py312".Trim()
            if (Test-Path -LiteralPath $py312 -PathType Leaf) { return $py312 }
        }
    } finally {
        $ErrorActionPreference = $prevErrorAction
    }
}

if ($env:LOCALAPPDATA) {
    $local312 = Join-Path $env:LOCALAPPDATA 'Programs\Python\Python312\python.exe'
    if (Test-Path -LiteralPath $local312 -PathType Leaf) { return $local312 }
}

return (Get-Command python -ErrorAction Stop).Source
