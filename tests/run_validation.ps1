param(
    [Parameter(Mandatory = $true, ParameterSetName = 'Desktop')][switch]$Desktop,
    [Parameter(Mandatory = $true, ParameterSetName = 'Automation')][string]$NewmanModule,
    [string]$Php = 'C:\xampp1\php\php.exe',
    [ValidateRange(1024, 65535)][int]$Port = 8091
)
$ErrorActionPreference = 'Stop'
$repo = Split-Path -Parent $PSScriptRoot
if (!$Desktop) { $NewmanModule = (Resolve-Path -LiteralPath $NewmanModule).Path }
$scratch = Join-Path ([IO.Path]::GetTempPath()) ('ads-fixture-' + [guid]::NewGuid().ToString('N'))
$sessions = Join-Path $scratch 'sessions'
New-Item -ItemType Directory -Path $sessions -Force | Out-Null
$servers = @()
$oldEnvironment = @{}

function WaitForFixture([string]$Url) {
    for ($attempt = 0; $attempt -lt 25; $attempt++) {
        try {
            $response = Invoke-WebRequest -Uri $Url -TimeoutSec 2 -UseBasicParsing
            if ($response.StatusCode -eq 200) { return }
        } catch {
            Start-Sleep -Milliseconds 300
        }
    }
    throw "Fixture server did not start. See $scratch."
}

Push-Location $repo
try {
    & {
        $client = [Net.Sockets.TcpClient]::new()
        try {
            $client.Connect('127.0.0.1', $port)
            throw "Port $port already has a listener."
        } catch [Net.Sockets.SocketException] {
        } finally {
            $client.Dispose()
        }
    }
    & $Php tests/sql_requirements.php $scratch | Tee-Object -FilePath (Join-Path $scratch 'sql-results.txt')
    if ($LASTEXITCODE -ne 0) { throw "SQL fixture verification failed. See $scratch." }

    $fixturePath = Join-Path $scratch 'fixture.json'
    $fixture = Get-Content -LiteralPath $fixturePath -Raw | ConvertFrom-Json
    foreach ($property in $fixture.PSObject.Properties) {
        if ($property.Name -eq 'fixture_password') { continue }
        $oldEnvironment[$property.Name] = [Environment]::GetEnvironmentVariable($property.Name, 'Process')
        [Environment]::SetEnvironmentVariable($property.Name, [string]$property.Value, 'Process')
    }
    $servers += Start-Process -FilePath $Php -ArgumentList @(
        '-d', ('session.save_path="' + $sessions + '"'), '-S', "127.0.0.1:$Port", 'tests/fixture_router.php'
    ) -WorkingDirectory $repo -PassThru -WindowStyle Hidden -RedirectStandardError (Join-Path $scratch 'php.log')
    WaitForFixture "http://127.0.0.1:$Port/auth/login.php"

    if ($Desktop) {
        Write-Output "Postman Desktop ready at http://127.0.0.1:$Port"
        Write-Output "Private fixture file: $fixturePath"
        Write-Output "After Runner verification, create $scratch\stop to close the server."
        while (!(Test-Path -LiteralPath (Join-Path $scratch 'stop'))) {
            if ($servers[0].HasExited) { throw 'Fixture server stopped.' }
            Start-Sleep -Seconds 2
        }
        return
    }

    & node tests/run_newman.cjs $scratch $NewmanModule $Port
    $newmanExit = $LASTEXITCODE
    & $Php tests/assert_api_state.php $fixturePath | Tee-Object -FilePath (Join-Path $scratch 'api-state-results.txt')
    $stateExit = $LASTEXITCODE
    Write-Output "Evidence folder: $scratch"
    if ($newmanExit -ne 0 -or $stateExit -ne 0) { throw 'API validation failed.' }
} finally {
    foreach ($server in $servers) {
        if (!$server.HasExited) {
            $children = Get-CimInstance Win32_Process -Filter "ParentProcessId = $($server.Id)" -ErrorAction SilentlyContinue
            foreach ($child in $children) {
                Stop-Process -Id $child.ProcessId -ErrorAction SilentlyContinue
            }
            Stop-Process -Id $server.Id -ErrorAction SilentlyContinue
        }
    }
    foreach ($key in $oldEnvironment.Keys) {
        [Environment]::SetEnvironmentVariable($key, $oldEnvironment[$key], 'Process')
    }
    Pop-Location
}
