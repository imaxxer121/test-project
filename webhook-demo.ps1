param(
    [ValidateRange(1024, 65535)]
    [int]$Port = 8095,
    [ValidatePattern('^[1-9][0-9]{0,15}$')]
    [string]$TelegramId
)

$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath $PSScriptRoot
. .\php-env.ps1

if (!(Test-Path -LiteralPath 'public/build/manifest.json' -PathType Leaf) -and
    !(Test-Path -LiteralPath 'public/hot' -PathType Leaf)) {
    throw 'Build the monitor first with npm ci and npm run build.'
}

$listeners = [Net.NetworkInformation.IPGlobalProperties]::GetIPGlobalProperties().GetActiveTcpListeners()
if ($listeners | Where-Object { $_.Port -eq $Port -and $_.Address.ToString() -in @('127.0.0.1', '0.0.0.0', '::') }) {
    throw "Port $Port is already in use. Choose another port with -Port."
}

function Invoke-DemoArtisan {
    param([Parameter(ValueFromRemainingArguments = $true)] $Arguments)
    & php artisan @Arguments --no-interaction
    if ($LASTEXITCODE -ne 0) {
        throw "Could not run artisan $($Arguments[0])"
    }
}

$php = (Get-Command php.exe -CommandType Application).Source
$router = (Resolve-Path 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php').Path
$demoId = [Guid]::NewGuid().ToString('N')
$database = Join-Path $PSScriptRoot "storage\app\private\monitor-$demoId.sqlite"
$origin = "http://127.0.0.1:$Port"
$operator = 'monitor.operator@example.test'
$server = $null
$worker = $null
$listener = $null

# Keep this process independent of the application's normal database and config cache.
$env:APP_CONFIG_CACHE = Join-Path $PSScriptRoot "storage\framework\cache\monitor-$demoId.php"
$env:APP_ENV = 'local'
$env:APP_DEBUG = 'false'
$env:APP_URL = $origin
$env:APP_KEY = 'base64:' + (& php -r 'echo base64_encode(random_bytes(32));')
$env:AUTH_JWT_KEY = & php -r 'echo base64_encode(random_bytes(32));'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = $database
$env:DB_URL = 'null'
$env:CACHE_STORE = 'database'
$env:SESSION_DRIVER = 'array'
$env:LOG_CHANNEL = 'stderr'
$env:WEBHOOK_DEMO_ORIGIN = $origin
$env:WEBHOOK_DELIVERY_ENABLED = 'true'
if (!$TelegramId) {
    $env:TELEGRAM_BOT_TOKEN = 'null'
    $env:TELEGRAM_BOT_USERNAME = 'null'
}
$env:WEBHOOK_DEMO_SECRET = & php -r 'echo bin2hex(random_bytes(32));'
$env:MONITOR_DEMO_PASSWORD = & php -r 'echo bin2hex(random_bytes(10));'
if (!$env:MONITOR_DEMO_PASSWORD -or !$env:WEBHOOK_DEMO_SECRET -or !$env:AUTH_JWT_KEY) {
    throw 'PHP could not prepare the local demo credentials.'
}

New-Item -ItemType File -Path $database | Out-Null
try {
    Invoke-DemoArtisan migrate --quiet
    @'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$connection = $app->make('db')->connection();
if ($connection->getDriverName() !== 'sqlite' || $connection->getDatabaseName() !== getenv('DB_DATABASE')) {
    throw new RuntimeException('Unexpected demo database.');
}
App\Models\User::factory()->create([
    'email' => 'monitor.operator@example.test',
    'password' => getenv('MONITOR_DEMO_PASSWORD'),
]);
'@ | & php
    if ($LASTEXITCODE -ne 0) {
        throw 'Could not create the demo operator.'
    }

    $password = $env:MONITOR_DEMO_PASSWORD
    Remove-Item Env:MONITOR_DEMO_PASSWORD
    Invoke-DemoArtisan webhooks:grant-support $operator demo-account --retry --archive --redeliver --manage --quiet
    if ($TelegramId) {
        Invoke-DemoArtisan auth:telegram:link $operator $TelegramId --quiet
    }
    $server = Start-Process -FilePath $php -ArgumentList @('-S', "127.0.0.1:$Port", ('"' + $router + '"')) -WorkingDirectory (Join-Path $PSScriptRoot 'public') -WindowStyle Hidden -PassThru
    if ($server.WaitForExit(500)) {
        throw "The local server could not start. Choose another port with -Port."
    }
    $health = Invoke-RestMethod -Uri "$origin/api/v1/health" -TimeoutSec 5
    if ($server.HasExited -or $health.status -ne 'up') {
        throw 'The local demo did not become ready.'
    }

    Invoke-DemoArtisan webhooks:demo --run=sample
    Invoke-DemoArtisan queue:work webhooks --sleep=1 --max-time=8 --quiet
    $worker = Start-Process -FilePath $php -ArgumentList @('artisan', 'queue:work', 'webhooks', '--sleep=2', '--quiet', '--no-interaction') -WorkingDirectory $PSScriptRoot -WindowStyle Hidden -PassThru
    if ($TelegramId) {
        $listener = Start-Process -FilePath $php -ArgumentList @('artisan', 'telegram:listen', '--no-interaction') -WorkingDirectory $PSScriptRoot -WindowStyle Hidden -PassThru
        if ($listener.WaitForExit(1200)) {
            Write-Warning 'Telegram listener unavailable. Check TELEGRAM_BOT_TOKEN and TELEGRAM_BOT_USERNAME. Password login is still available.'
        }
    }
    Write-Output "Test Company   $origin/api/v1/webhooks/monitor"
    Write-Output "Account        demo-account"
    Write-Output "Email          $operator"
    Write-Output "Demo password  $password"
    Write-Output 'Press Ctrl+C to stop the demo and remove this temporary SQLite database.'
    while (!$server.HasExited -and !$worker.HasExited) {
        Start-Sleep -Seconds 2
    }
} finally {
    foreach ($process in @($listener, $worker, $server)) {
        if ($process -and !$process.HasExited) {
            $process.Kill()
            $process.WaitForExit()
        }
    }
    if (Test-Path -LiteralPath $database -PathType Leaf) {
        Remove-Item -LiteralPath $database
    }
}
