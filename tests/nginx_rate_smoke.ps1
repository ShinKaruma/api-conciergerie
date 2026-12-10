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
New-Item -ItemType Directory -Path "$fixture/site", "$fixture/logs", "$fixture/temp", "$fixture/apks" | Out-Null
$apkBytes = [byte[]]::new(192KB)
[Random]::new(7).NextBytes($apkBytes)
[IO.File]::WriteAllBytes("$fixture/apks/concierway-1.0.apk", $apkBytes)
Set-Content "$fixture/apks/android-stable.json" -Value '{}'
Set-Content "$fixture/site/index.php" -Value '<?php header("Content-Type: application/json"); echo json_encode(["ip" => $_SERVER["REMOTE_ADDR"], "forwarded" => $_SERVER["HTTP_X_FORWARDED_FOR"] ?? ""]);'
Set-Content "$fixture/site/asset.css" -Value 'body { color: black; }'

function Start-Gateway([int]$ipRate, [int]$globalRate, [string]$proxy) {
    $values = @{
        CW_NGINX_IP_RATE = $ipRate
        CW_NGINX_IP_BURST = 1
        CW_NGINX_GLOBAL_RATE = $globalRate
        CW_NGINX_GLOBAL_BURST = 1
        CW_NGINX_TRUSTED_PROXY = $proxy
        CW_NGINX_VERSION_RATE = 1
        CW_NGINX_VERSION_BURST = 1
        CW_NGINX_DOWNLOAD_RATE = 1
        CW_NGINX_DOWNLOAD_BURST = 2
        CW_NGINX_DOWNLOAD_CONNECTIONS = 1
        CW_NGINX_DOWNLOAD_BANDWIDTH = '64k'
    }
    $rendered = [regex]::Replace($template, '\$\{(CW_[A-Z_]+)\}', { param($match)
        $values[$match.Groups[1].Value]
    }).Replace('listen 80;', "listen 127.0.0.1:$Port;")
    $rendered = $rendered.Replace('api:9000','127.0.0.1:' + $FastCgiPort)
    # The Windows nginx build lacks the openat() support used by this Linux directive.
    $rendered = $rendered.Replace('disable_symlinks on from=/srv/concierway-downloads;', '')
    $rendered = $rendered.Replace('alias /srv/concierway-downloads/$apk_filename;', ('alias "' + $directory + '/apks/$apk_filename";'))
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
    Stop-Gateway $gateway
    $gateway = $null

    $gateway = Start-Gateway 40 25 '127.0.0.1/32'
    $apkPath = '/downloads/concierway-1.0.apk'
    $streamClient = [System.Net.Http.HttpClient]::new()
    $streamClient.DefaultRequestHeaders.Add('X-Forwarded-For', '192.0.2.40')
    $stream = $null
    try {
        $stream = $streamClient.GetAsync("http://127.0.0.1:$Port$apkPath", [System.Net.Http.HttpCompletionOption]::ResponseHeadersRead).GetAwaiter().GetResult()
        if ([int] $stream.StatusCode -ne 200 -or $stream.Content.Headers.ContentType.MediaType -ne 'application/vnd.android.package-archive' -or
            $stream.Content.Headers.ContentDisposition.FileName.Trim('"') -ne 'concierway-1.0.apk' -or
            $stream.Headers.CacheControl.MaxAge.TotalDays -ne 365 -or
            $stream.Content.Headers.ContentLength -ne $apkBytes.Length) {
            throw 'APK download headers are incorrect'
        }
        $concurrent = Read-Response $apkPath '192.0.2.40'
        if ($concurrent.StatusCode -ne 429 -or $concurrent.Headers['Retry-After'][0] -ne '1') {
            throw 'Parallel downloads exceeded the connection cap'
        }
        $rangeHeaders = @{'X-Forwarded-For' = '192.0.2.45'; Range = 'bytes=100-199'}
        $range = Invoke-WebRequest "http://127.0.0.1:$Port$apkPath" -Headers $rangeHeaders -SkipHttpErrorCheck -TimeoutSec 3
        if ($range.StatusCode -ne 206 -or $range.Headers['Content-Range'][0] -ne "bytes 100-199/$($apkBytes.Length)" -or
            [Convert]::ToHexString($range.RawContentStream.ToArray()) -ne [Convert]::ToHexString([byte[]]($apkBytes[100..199]))) {
            throw 'Byte range is not resumable'
        }
        $content = $stream.Content.ReadAsByteArrayAsync().GetAwaiter().GetResult()
        if ([Convert]::ToHexString([Security.Cryptography.SHA256]::HashData($content)) -ne
            [Convert]::ToHexString([Security.Cryptography.SHA256]::HashData($apkBytes))) {
            throw 'APK checksum changed in transit'
        }
    } finally {
        if ($stream) { $stream.Dispose() }
        $streamClient.Dispose()
    }

    foreach ($path in '/downloads/android-stable.json', '/downloads/', '/downloads/elsewhere.apk') {
        if ((Read-Response $path '192.0.2.40').StatusCode -ne 404) { throw 'Private distribution file exposed' }
    }

    $metadata = 1..3 | ForEach-Object { (Read-Response '/api/app/version' '192.0.2.40').StatusCode }
    if (($metadata -join ',') -ne '200,200,429') { throw 'Version endpoint must have its own rate limit' }
    $rangeHeaders['X-Forwarded-For'] = '192.0.2.46'
    $downloads = 1..4 | ForEach-Object {
        (Invoke-WebRequest "http://127.0.0.1:$Port$apkPath" -Headers $rangeHeaders -SkipHttpErrorCheck -TimeoutSec 3).StatusCode
    }
    if (($downloads -join ',') -ne '206,206,206,429') { throw 'Small Range requests must hit the download rate limit' }
    'Nginx OK: FastCGI, trusted proxy, API quotas, static assets, APK headers, SHA-256, range, download limits and version limit.'
} finally {
    if ($gateway) { Stop-Gateway $gateway }
    if ($cgi -and !$cgi.HasExited) { Stop-Process -Id $cgi.Id }
    $resolved = (Resolve-Path -LiteralPath $fixture).ProviderPath
    if ((Split-Path -Leaf $resolved) -match '^concierway-nginx-smoke-[a-f0-9]{32}$' -and
        (Split-Path -Parent $resolved) -eq (Resolve-Path -LiteralPath ([IO.Path]::GetTempPath())).ProviderPath) {
        Remove-Item -LiteralPath $resolved -Recurse -Force -ErrorAction SilentlyContinue
    }
}
