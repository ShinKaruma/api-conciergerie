param(
    [Parameter(Mandatory)] [string] $NginxDirectory,
    [Parameter(Mandatory)] [string] $PhpCgi,
    [int] $Port = 18784,
    [int] $FastCgiPort = 18786
)

$ErrorActionPreference = 'Stop'
$root = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$nginx = (Resolve-Path (Join-Path $NginxDirectory 'nginx.exe')).Path
$params = (Resolve-Path (Join-Path $NginxDirectory 'conf/fastcgi_params')).Path.Replace('\', '/')
$template = Get-Content -Raw (Join-Path $root 'docker/workshop/nginx.conf')
$fixture = Join-Path ([IO.Path]::GetTempPath()) ('concierway-nginx-smoke-' + [guid]::NewGuid().ToString('N'))
$directory = $fixture.Replace('\', '/')
New-Item -ItemType Directory -Path "$fixture/site", "$fixture/logs", "$fixture/temp" | Out-Null
Set-Content "$fixture/site/index.php" -Value '<?php header("Content-Type: application/json"); echo json_encode(["ip" => $_SERVER["REMOTE_ADDR"], "forwarded" => $_SERVER["HTTP_X_FORWARDED_FOR"] ?? ""]);'
Set-Content "$fixture/site/asset.css" -Value 'body { color: black; }'

function Start-Gateway([int]$ipRate, [int]$globalRate, [string]$proxy) {
    $values = @{
        CW_NGINX_IP_RATE = $ipRate
        CW_NGINX_IP_BURST = 1
        CW_NGINX_GLOBAL_RATE = $globalRate
        CW_NGINX_GLOBAL_BURST = 1
        CW_NGINX_TRUSTED_PROXY = $proxy
    }
    $rendered = [regex]::Replace($template, '\$\{(CW_[A-Z_]+)\}', { param($match)
        $values[$match.Groups[1].Value]
    }).Replace('listen 80;', "listen 127.0.0.1:$Port;")
    $rendered = $rendered.Replace('api:9000','127.0.0.1:' + $FastCgiPort)
    $rendered = $rendered.Replace('/var/www/html/public', '"' + $directory + '/site"')
    $rendered = $rendered.Replace('/var/log/nginx/access.log', '"' + $directory + '/logs/requests.log"')
    $rendered = $rendered.Replace('include fastcgi_params;', 'include "' + $params + '";')
    $outer = "worker_processes 1; error_log logs/error.log warn; pid logs/nginx.pid; events { worker_connections 128; } http { $rendered }"
    Set-Content -LiteralPath "$fixture/nginx.conf" -Value $outer -Encoding utf8NoBOM
    & $nginx -p "$directory/" -c nginx.conf -t
    if ($LASTEXITCODE) { throw 'nginx -t failed' }
    $process = Start-Process -FilePath $nginx -ArgumentList "-p ""$directory/"" -c nginx.conf" -WindowStyle Hidden -PassThru
    Start-Sleep -Milliseconds 500
    return $process
}

function Stop-Gateway($process) {
    if (!$process) { return }
    & $nginx -p "$directory/" -c nginx.conf -s stop
    if (!$process.WaitForExit(3000)) { Stop-Process -Id $process.Id }
}

function Read-Response([string]$path, [string]$address) {
    Invoke-WebRequest "http://127.0.0.1:$Port$path" -SkipHttpErrorCheck -TimeoutSec 3 -Headers @{'X-Forwarded-For' = $address}
}

$cgi = $null
$gateway = $null
try {
    $cgi = Start-Process -FilePath $PhpCgi -ArgumentList "-b 127.0.0.1:$FastCgiPort" -WindowStyle Hidden -PassThru
    $gateway = Start-Gateway 1 25 '192.0.2.0/32'
    $first = Read-Response '/api/me' '192.0.2.10'
    $second = Read-Response '/api/me' '192.0.2.20'
    $third = Read-Response '/api/me' '192.0.2.30'
    if ($first.StatusCode -ne 200 -or $second.StatusCode -ne 200 -or $third.StatusCode -ne 429) { throw 'IP bucket did not cap the burst' }
    $body = $first.Content | ConvertFrom-Json
    if ($body.ip -ne '127.0.0.1' -or $body.forwarded -ne '') { throw 'An untrusted X-Forwarded-For reached PHP' }
    if ($third.Headers['Retry-After'][0] -ne '1' -or ($third.Content | ConvertFrom-Json).code -ne 'rate_limited') {
        throw 'Nginx did not return the agreed HTTP 429'
    }
    if ((Read-Response '/asset.css' '192.0.2.10').StatusCode -ne 200) { throw 'Static files must not hit the API quota' }
    Start-Sleep -Milliseconds 1100
    if ((Read-Response '/api/me' '192.0.2.10').StatusCode -ne 200) { throw 'The IP bucket did not refill' }
    Stop-Gateway $gateway
    $gateway = $null

    $gateway = Start-Gateway 40 1 '127.0.0.1/32'
    $first = Read-Response '/api/me' '192.0.2.10'
    $second = Read-Response '/api/me' '192.0.2.20'
    $third = Read-Response '/api/me' '192.0.2.30'
    if (($first.Content | ConvertFrom-Json).ip -ne '192.0.2.10' -or
        ($second.Content | ConvertFrom-Json).ip -ne '192.0.2.20' -or
        $third.StatusCode -ne 429) {
        throw 'The trusted proxy or cross-address global bucket did not work'
    }
    'Nginx OK: FastCGI, IP spoof protection, trusted proxy, per-IP quota, global quota, refill, Retry-After, static assets.'
} finally {
    if ($gateway) { Stop-Gateway $gateway }
    if ($cgi -and !$cgi.HasExited) { Stop-Process -Id $cgi.Id }
    $resolved = (Resolve-Path -LiteralPath $fixture).ProviderPath
    if ((Split-Path -Leaf $resolved) -match '^concierway-nginx-smoke-[a-f0-9]{32}$' -and
        (Split-Path -Parent $resolved) -eq (Resolve-Path -LiteralPath ([IO.Path]::GetTempPath())).ProviderPath) {
        Remove-Item -LiteralPath $resolved -Recurse -Force -ErrorAction SilentlyContinue
    }
}
