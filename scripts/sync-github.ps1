#Requires -Version 5.1
<#
  First-time sync to GitHub: https://github.com/doryfreiha-crypto/rpm
  Run from PowerShell (Git must be installed: https://git-scm.com/download/win )

  Usage:
    cd c:\xampp\htdocs\rpm
    .\scripts\sync-github.ps1
#>
$ErrorActionPreference = 'Stop'
$RepoRoot = Resolve-Path (Join-Path $PSScriptRoot '..')
Set-Location $RepoRoot

$gitCandidates = @(
    'git',
    "$env:ProgramFiles\Git\bin\git.exe",
    "${env:ProgramFiles(x86)}\Git\bin\git.exe"
)
$gitExe = $null
foreach ($c in $gitCandidates) {
    if ($c -eq 'git') {
        try { $gitExe = (Get-Command git -ErrorAction Stop).Source } catch { }
    } elseif (Test-Path $c) { $gitExe = $c; break }
}
if (-not $gitExe) {
    Write-Error 'Git not found. Install Git for Windows and re-open the terminal, or add git.exe to PATH.'
}

if (-not (Test-Path '.git')) {
    & $gitExe init
}

$remoteUrl = 'https://github.com/doryfreiha-crypto/rpm.git'
& $gitExe remote get-url origin 2>$null | Out-Null
$hasOrigin = ($LASTEXITCODE -eq 0)
if ($hasOrigin) {
    & $gitExe remote set-url origin $remoteUrl
} else {
    & $gitExe remote add origin $remoteUrl
}

& $gitExe add -A
& $gitExe status
& $gitExe diff --cached --quiet 2>$null
if ($LASTEXITCODE -eq 1) {
    & $gitExe commit -m 'Initial commit: MegesHealth RPM'
} else {
    Write-Host 'Nothing staged to commit (tree clean or only ignored files).'
}

& $gitExe branch -M main
Write-Host 'Pushing to origin main (you may need to sign in to GitHub)...'
& $gitExe push -u origin main
