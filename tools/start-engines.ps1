<#
  Starts the app's local AI engines on this PC and keeps them running. Nothing here talks to an outside service.

    Image engine  (Stable Diffusion, tools/image-engine)  http://127.0.0.1:8100   AI Assistant pictures
    Ollama        (llama3.2:3b)                            http://127.0.0.1:11434  Chat -> Intelligence

  start-engines.ps1              start whatever is not running, wait until it is ready, then exit
  start-engines.ps1 -NoWait      start whatever is not running and exit at once (php artisan serve runs this)
  start-engines.ps1 -Watch       the same, then check every minute and start again an engine that stopped
  start-engines.ps1 -Install     run -Watch now and every time this Windows user signs in (Startup folder)
  start-engines.ps1 -Uninstall   stop the sign-in start and the watcher (the engines keep running)
  start-engines.ps1 -Status      show what is running

  Logs: storage/logs/engines.log (this script), storage/logs/image-engine.log / image-engine.err.log (the engine)
#>
param([switch]$Watch, [switch]$Install, [switch]$Uninstall, [switch]$Status, [switch]$NoWait)

$ErrorActionPreference = 'Stop'

$App       = Split-Path $PSScriptRoot -Parent
$EngineDir = Join-Path $PSScriptRoot 'image-engine'
$Logs      = Join-Path $App 'storage\logs'
$OwnLog    = Join-Path $Logs 'engines.log'
$Shortcut  = Join-Path ([Environment]::GetFolderPath('Startup')) 'Task Manager AI engines.lnk'

$ImagePort  = 8100
$OllamaPort = 11434

function Write-Log([string]$Text) {
    $line = '{0:yyyy-MM-dd HH:mm:ss}  {1}' -f (Get-Date), $Text
    Write-Host $line
    try { Add-Content -Path $OwnLog -Value $line -Encoding UTF8 } catch {}
}

function Test-Port([int]$Port) {
    [bool](Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue)
}

function Get-Json([string]$Url) {
    try { Invoke-RestMethod -Uri $Url -TimeoutSec 5 -UseBasicParsing } catch { $null }
}

# ---------- image engine ----------

function Get-ImageEngineProcess {
    Get-CimInstance Win32_Process -Filter "Name = 'python.exe' OR Name = 'pythonw.exe' OR Name = 'uvicorn.exe'" |
        Where-Object { $_.CommandLine -like '*server:app*' -and $_.CommandLine -like "*$ImagePort*" }
}

function Start-ImageEngine {
    $python = Join-Path $EngineDir '.venv\Scripts\python.exe'
    if (-not (Test-Path $python)) {
        Write-Log "Image engine: not installed ($python is missing). See tools/image-engine/README.md."
        return
    }

    # Keep the last run's errors, so a crash can still be read after the restart
    $out = Join-Path $Logs 'image-engine.log'
    $err = Join-Path $Logs 'image-engine.err.log'
    foreach ($file in $out, $err) {
        if (Test-Path $file) { Copy-Item $file ($file -replace '\.log$', '.prev.log') -Force }
    }

    $env:IMAGE_THREADS = '0'          # 0 = let PyTorch choose
    $env:PYTHONUNBUFFERED = '1'       # write the log as it happens
    $env:PYTHONIOENCODING = 'utf-8'

    $process = Start-Process -FilePath $python `
        -ArgumentList '-m', 'uvicorn', 'server:app', '--host', '127.0.0.1', '--port', "$ImagePort" `
        -WorkingDirectory $EngineDir -WindowStyle Hidden `
        -RedirectStandardOutput $out -RedirectStandardError $err -PassThru
    Write-Log "Image engine: started (process $($process.Id)); the model takes about a minute to load."
}

function Get-ImageEngineState {
    $health = Get-Json "http://127.0.0.1:$ImagePort/health"
    if ($health -and $health.ready) { return 'ready' }
    if ($health -or (Test-Port $ImagePort)) { return 'loading' }
    if (Get-ImageEngineProcess) { return 'loading' }
    return 'stopped'
}

# ---------- Ollama ----------

function Get-OllamaExe {
    $exe = Join-Path $env:LOCALAPPDATA 'Programs\Ollama\ollama.exe'
    if (Test-Path $exe) { return $exe }
    $found = Get-Command ollama -ErrorAction SilentlyContinue
    if ($found) { return $found.Source }
    return $null
}

function Start-Ollama {
    $exe = Get-OllamaExe
    if (-not $exe) {
        Write-Log 'Ollama: not installed. Run "php artisan intelligence:setup" for the steps.'
        return
    }
    $process = Start-Process -FilePath $exe -ArgumentList 'serve' -WindowStyle Hidden -PassThru
    Write-Log "Ollama: started (process $($process.Id))."
}

function Get-OllamaState {
    if (Get-Json "http://127.0.0.1:$OllamaPort/api/version") { return 'ready' }
    if (Test-Port $OllamaPort) { return 'loading' }
    if (Get-Process -Name 'ollama' -ErrorAction SilentlyContinue) { return 'loading' }
    return 'stopped'
}

# ---------- both ----------

function Start-Missing {
    if ((Get-OllamaState) -eq 'stopped') { Start-Ollama }
    if ((Get-ImageEngineState) -eq 'stopped') { Start-ImageEngine }
}

function Show-Status {
    $image = Get-ImageEngineState
    $ollama = Get-OllamaState
    Write-Host ("Image engine  :{0}  {1}" -f $ImagePort, $image)
    Write-Host ("Ollama        :{0}  {1}" -f $OllamaPort, $ollama)
    $watcher = Get-CimInstance Win32_Process -Filter "Name = 'powershell.exe'" |
        Where-Object { $_.CommandLine -like '*start-engines.ps1*-Watch*' -and $_.ProcessId -ne $PID }
    Write-Host ("Watcher       {0}" -f $(if ($watcher) { "running (process $($watcher[0].ProcessId))" } else { 'not running' }))
    Write-Host ("Start at sign-in  {0}" -f $(if (Test-Path $Shortcut) { 'on' } else { 'off' }))
}

function Wait-Ready([int]$Seconds) {
    $until = (Get-Date).AddSeconds($Seconds)
    while ((Get-Date) -lt $until) {
        if ((Get-ImageEngineState) -eq 'ready' -and (Get-OllamaState) -eq 'ready') { return $true }
        Start-Sleep -Seconds 5
    }
    return $false
}

if ($Status) { Show-Status; exit 0 }

if ($Uninstall) {
    if (Test-Path $Shortcut) { Remove-Item $Shortcut -Force }
    Get-CimInstance Win32_Process -Filter "Name = 'powershell.exe'" |
        Where-Object { $_.CommandLine -like '*start-engines.ps1*-Watch*' -and $_.ProcessId -ne $PID } |
        ForEach-Object { Stop-Process -Id $_.ProcessId -Force }
    Write-Log 'Start at sign-in removed and the watcher stopped (the engines keep running until the PC restarts).'
    exit 0
}

if ($Install) {
    $shell = New-Object -ComObject WScript.Shell
    $link = $shell.CreateShortcut($Shortcut)
    $link.TargetPath = Join-Path $env:SystemRoot 'System32\WindowsPowerShell\v1.0\powershell.exe'
    $link.Arguments = "-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File `"$PSCommandPath`" -Watch"
    $link.WorkingDirectory = $PSScriptRoot
    $link.WindowStyle = 7   # minimized
    $link.Description = 'Starts the Task Manager AI engines (image engine, Ollama) and keeps them running'
    $link.Save()
    Write-Log "Start at sign-in: on ($Shortcut)."

    Start-Process -FilePath $link.TargetPath -WindowStyle Hidden `
        -ArgumentList '-NoProfile', '-ExecutionPolicy', 'Bypass', '-WindowStyle', 'Hidden', '-File', "`"$PSCommandPath`"", '-Watch'
    Write-Log 'Watcher started.'
    exit 0
}

if ($Watch) {
    # One watcher at a time, however often this is started
    $mutex = New-Object System.Threading.Mutex($false, 'Local\TaskManagerAiEngines')
    if (-not $mutex.WaitOne(0)) { exit 0 }

    # Right after sign-in, give Ollama's own tray app a moment to start its server first
    if (((Get-Date) - (Get-CimInstance Win32_OperatingSystem).LastBootUpTime).TotalMinutes -lt 5) { Start-Sleep -Seconds 45 }

    Write-Log 'Watcher: on.'
    while ($true) {
        try { Start-Missing } catch { Write-Log "Watcher: $($_.Exception.Message)" }
        Start-Sleep -Seconds 60
    }
}

if ($NoWait) {
    # One start at a time: the app may ask for it from "php artisan serve" and from a chat request at once
    $mutex = New-Object System.Threading.Mutex($false, 'Local\TaskManagerAiEnginesStart')
    if (-not $mutex.WaitOne(0)) { exit 0 }
    try { Start-Missing } catch { Write-Log "Start: $($_.Exception.Message)"; exit 1 }
    exit 0
}

Start-Missing
Write-Host 'Waiting for the engines to be ready (up to 3 minutes)...'
if (-not (Wait-Ready 180)) { Write-Host 'Not ready yet; it may still be loading. Check again with -Status.' }
Show-Status
