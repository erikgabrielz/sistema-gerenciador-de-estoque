$ErrorActionPreference = "Stop"

$projectRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
$toolsDirectory = Join-Path $projectRoot "tools"
$aaptDestination = Join-Path $toolsDirectory "aapt.exe"
$noticeDestination = Join-Path $toolsDirectory "NOTICE-Android-Build-Tools.txt"
$aapt2Destination = Join-Path $toolsDirectory "aapt2.exe"

# aapt2.exe é opcional: lê APKs mais novos que o aapt.exe não entende
if ((Test-Path -LiteralPath $aaptDestination) -and (Test-Path -LiteralPath $noticeDestination) -and (Test-Path -LiteralPath $aapt2Destination)) {
    exit 0
}

New-Item -ItemType Directory -Path $toolsDirectory -Force | Out-Null
$sdkRoots = @(
    $env:ANDROID_SDK_ROOT,
    $env:ANDROID_HOME,
    (Join-Path $env:LOCALAPPDATA "Android\Sdk")
) | Where-Object { $_ } | Select-Object -Unique

$aaptSourceDirectory = $null
foreach ($sdkRoot in $sdkRoots) {
    $buildToolsDirectory = Join-Path $sdkRoot "build-tools"
    if (-not (Test-Path -LiteralPath $buildToolsDirectory)) {
        continue
    }

    $versions = Get-ChildItem -LiteralPath $buildToolsDirectory -Directory |
        Where-Object {
            $_.Name -notmatch "(?i)(rc|preview|beta|alpha)" -and
            (Test-Path -LiteralPath (Join-Path $_.FullName "aapt.exe"))
        } |
        Sort-Object { [version]$_.Name } -Descending
    if ($versions) {
        $aaptSourceDirectory = $versions[0].FullName
        break
    }
}

if (-not $aaptSourceDirectory) {
    $archivePath = Join-Path $projectRoot "build-tools.zip"
    $extractPath = Join-Path $projectRoot "build-tools-extracted"
    try {
        $ProgressPreference = "SilentlyContinue"
        Invoke-WebRequest `
            -Uri "https://dl.google.com/android/repository/build-tools_r36_windows.zip" `
            -OutFile $archivePath
        $checksum = (Get-FileHash -LiteralPath $archivePath -Algorithm SHA1).Hash.ToLowerInvariant()
        if ($checksum -ne "f16ccffd34de8790dede813a6c7d8e2c11a27b50") {
            throw "A verificação do pacote Android Build Tools falhou."
        }

        Expand-Archive -LiteralPath $archivePath -DestinationPath $extractPath -Force
        $aaptFile = Get-ChildItem -LiteralPath $extractPath -Filter "aapt.exe" -Recurse |
            Select-Object -First 1
        if (-not $aaptFile) {
            throw "O pacote oficial não contém aapt.exe."
        }
        $aaptSourceDirectory = $aaptFile.Directory.FullName

        $noticeSource = Join-Path $aaptSourceDirectory "NOTICE.txt"
        if (-not (Test-Path -LiteralPath $noticeSource)) {
            throw "Não encontrei o NOTICE.txt do Android Build Tools junto do aapt.exe."
        }
        Copy-Item -LiteralPath $aaptFile.FullName -Destination $aaptDestination -Force
        Copy-Item -LiteralPath $noticeSource -Destination $noticeDestination -Force
        $aapt2Source = Join-Path $aaptSourceDirectory "aapt2.exe"
        if (Test-Path -LiteralPath $aapt2Source) {
            Copy-Item -LiteralPath $aapt2Source -Destination $aapt2Destination -Force
        }
        exit 0
    }
    finally {
        if (Test-Path -LiteralPath $archivePath) {
            Remove-Item -LiteralPath $archivePath -Force
        }
        if (Test-Path -LiteralPath $extractPath) {
            Remove-Item -LiteralPath $extractPath -Recurse -Force
        }
    }
}

$noticeSource = Join-Path $aaptSourceDirectory "NOTICE.txt"
if (-not (Test-Path -LiteralPath $noticeSource)) {
    throw "Não encontrei o NOTICE.txt do Android Build Tools junto do aapt.exe."
}

Copy-Item -LiteralPath (Join-Path $aaptSourceDirectory "aapt.exe") -Destination $aaptDestination -Force
Copy-Item -LiteralPath $noticeSource -Destination $noticeDestination -Force
$aapt2Source = Join-Path $aaptSourceDirectory "aapt2.exe"
if (Test-Path -LiteralPath $aapt2Source) {
    Copy-Item -LiteralPath $aapt2Source -Destination $aapt2Destination -Force
}
