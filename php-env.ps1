$phpPath = (Get-Command php.exe -CommandType Application -ErrorAction Stop).Source
$requiredExtensions = @('curl', 'fileinfo', 'mbstring', 'openssl', 'pdo_sqlite', 'zip')
$loadedExtensions = & $phpPath -m
if ($LASTEXITCODE -ne 0) {
    throw 'PHP failed to list its extensions.'
}

$missingExtensions = $requiredExtensions | Where-Object { $_ -notin $loadedExtensions }
if (-not $missingExtensions) {
    return
}

$extensionDirectory = Join-Path (Split-Path -Parent $phpPath) 'ext'
foreach ($extension in $missingExtensions) {
    $dll = Join-Path $extensionDirectory "php_$extension.dll"
    if (-not (Test-Path -LiteralPath $dll -PathType Leaf)) {
        throw "PHP extension DLL not found: $dll"
    }
}

$configDirectory = Join-Path $PSScriptRoot 'bootstrap\cache'
$configPath = Join-Path $configDirectory 'fleetsoft-php.ini'
$config = @('extension_dir="{0}"' -f $extensionDirectory)
$config += $missingExtensions | ForEach-Object { "extension=$_" }
[IO.File]::WriteAllLines($configPath, [string[]]$config)

$env:PHP_INI_SCAN_DIR = "$env:PHP_INI_SCAN_DIR;$configDirectory"
