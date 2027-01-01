$ErrorActionPreference = 'Stop'

Write-Host "=========================================================" -ForegroundColor Cyan
Write-Host "  Installateur ZombieBuddy PC (Multi-Disques Steam)      " -ForegroundColor Cyan
Write-Host "=========================================================" -ForegroundColor Cyan
Write-Host ""

# 1) Collecter toutes les librairies Steam sur tous les disques
$steamLibraries = New-Object System.Collections.Generic.List[string]

$defaultSteam = "C:\Program Files (x86)\Steam"
if (Test-Path $defaultSteam) {
    $steamLibraries.Add($defaultSteam)
}

$vdfPath = Join-Path $defaultSteam "steamapps\libraryfolders.vdf"
if (Test-Path $vdfPath) {
    $vdfContent = Get-Content $vdfPath -Raw
    $pathMatches = [regex]::Matches($vdfContent, '"path"\s+"([^"]+)"')
    foreach ($m in $pathMatches) {
        $libPath = $m.Groups[1].Value.Replace('\\', '\')
        if ((Test-Path $libPath) -and (-not $steamLibraries.Contains($libPath))) {
            $steamLibraries.Add($libPath)
        }
    }
}

# Scan rapide des dossiers classiques sur tous les disques fixes (D:\SteamLibrary, E:\Steam, etc.)
$drives = Get-PSDrive -PSProvider FileSystem | Where-Object { $_.Root -match '^[A-Z]:\\$' }
foreach ($d in $drives) {
    foreach ($folderName in @("SteamLibrary", "Steam", "Games\SteamLibrary", "Games\Steam", "Program Files (x86)\Steam")) {
        $cand = Join-Path $d.Root $folderName
        if ((Test-Path (Join-Path $cand "steamapps")) -and (-not $steamLibraries.Contains($cand))) {
            $steamLibraries.Add($cand)
        }
    }
}

# 2) Trouver Project Zomboid et le mod Workshop 3619862853
$pzDir = $null
$zbWorkshopDir = $null

foreach ($lib in $steamLibraries) {
    $candPz = Join-Path $lib "steamapps\common\ProjectZomboid"
    if (($null -eq $pzDir) -and (Test-Path (Join-Path $candPz "ProjectZomboid64.json"))) {
        $pzDir = $candPz
    }

    $candZb = Join-Path $lib "steamapps\workshop\content\108600\3619862853"
    if (($null -eq $zbWorkshopDir) -and (Test-Path $candZb)) {
        $zbWorkshopDir = $candZb
    }
}

if ($null -eq $pzDir) {
    Write-Host "[!] Dossier ProjectZomboid non detecte automatiquement." -ForegroundColor Yellow
    $inputPz = Read-Host "Collez le chemin complet de votre dossier ProjectZomboid (ex: D:\SteamLibrary\steamapps\common\ProjectZomboid)"
    $inputPz = $inputPz.Trim('"').Trim()
    if (-not (Test-Path (Join-Path $inputPz "ProjectZomboid64.json"))) {
        throw "ProjectZomboid64.json introuvable dans : $inputPz"
    }
    $pzDir = $inputPz
    # Deduire le dossier workshop de la meme librairie
    $parentSteamApps = Split-Path (Split-Path $pzDir -Parent) -Parent
    $candZb = Join-Path $parentSteamApps "workshop\content\108600\3619862853"
    if (Test-Path $candZb) {
        $zbWorkshopDir = $candZb
    }
}

Write-Host "[OK] Project Zomboid trouve : $pzDir" -ForegroundColor Green

if ($null -eq $zbWorkshopDir) {
    Write-Host "[!] Le dossier Workshop 3619862853 (ZombieBuddy) est introuvable." -ForegroundColor Red
    Write-Host "    -> Abonnez-vous d'abord a ZombieBuddy sur Steam (https://steamcommunity.com/sharedfiles/filedetails/?id=3619862853)" -ForegroundColor Yellow
    Write-Host "    -> Attendez la fin du telechargement Steam, puis relancez ce script !" -ForegroundColor Yellow
    exit 1
}

$jarFile = Get-ChildItem -Path $zbWorkshopDir -Recurse -Filter "ZombieBuddy.jar" -File | Select-Object -First 1
$dllFile = Get-ChildItem -Path $zbWorkshopDir -Recurse -Filter "zbNative.dll" -File | Select-Object -First 1

if ($null -eq $jarFile -or $null -eq $dllFile) {
    throw "ZombieBuddy.jar ou zbNative.dll introuvable dans $zbWorkshopDir"
}

Write-Host "[OK] Fichiers ZombieBuddy trouves :" -ForegroundColor Green
Write-Host "     - $($jarFile.FullName)"
Write-Host "     - $($dllFile.FullName)"
Write-Host ""

$confirm = Read-Host "Installer ZombieBuddy (Normal Launch + Alternate Launch) dans Project Zomboid ? (O/N)"
if ($confirm -notmatch '^[OoYy]') {
    Write-Host "Installation annulee."
    exit 0
}

# 3) Copier ZombieBuddy.jar et zbNative.dll dans le dossier du jeu
Copy-Item -Path $jarFile.FullName -Destination (Join-Path $pzDir "ZombieBuddy.jar") -Force
Copy-Item -Path $dllFile.FullName -Destination (Join-Path $pzDir "zbNative.dll") -Force
Write-Host "[OK] ZombieBuddy.jar et zbNative.dll copies dans $pzDir" -ForegroundColor Green

# 4) Patcher ProjectZomboid64.json (Normal Launch)
$utf8NoBom = New-Object System.Text.UTF8Encoding($false)
$jsonPath = Join-Path $pzDir "ProjectZomboid64.json"
$jsonRaw = [System.IO.File]::ReadAllText($jsonPath, $utf8NoBom)

if (-not (Test-Path "$jsonPath.zb-bak")) {
    [System.IO.File]::WriteAllText("$jsonPath.zb-bak", $jsonRaw, $utf8NoBom)
}

if ($jsonRaw -notmatch '-agentlib:zbNative') {
    $patchedJson = [regex]::Replace($jsonRaw, '("vmArgs"\s*:\s*\[)', "`$1`r`n`t`t`"-agentlib:zbNative`",", 1)
    [System.IO.File]::WriteAllText($jsonPath, $patchedJson, $utf8NoBom)
    Write-Host "[OK] ProjectZomboid64.json patche (Normal Launch)" -ForegroundColor Green
} else {
    Write-Host "[OK] ProjectZomboid64.json contient deja -agentlib:zbNative" -ForegroundColor Green
}

# 5) Patcher ProjectZomboid64.bat (Alternate Launch)
$batPath = Join-Path $pzDir "ProjectZomboid64.bat"
if (Test-Path $batPath) {
    $batRaw = [System.IO.File]::ReadAllText($batPath, $utf8NoBom)
    if (-not (Test-Path "$batPath.zb-bak")) {
        [System.IO.File]::WriteAllText("$batPath.zb-bak", $batRaw, $utf8NoBom)
    }

    if ($batRaw -notmatch '-agentlib:zbNative') {
        $patchedBat = "SET _JAVA_OPTIONS=-agentlib:zbNative`r`n" + $batRaw
        [System.IO.File]::WriteAllText($batPath, $patchedBat, $utf8NoBom)
        Write-Host "[OK] ProjectZomboid64.bat patche (Alternate Launch)" -ForegroundColor Green
    } else {
        Write-Host "[OK] ProjectZomboid64.bat contient deja -agentlib:zbNative" -ForegroundColor Green
    }
}

Write-Host ""
Write-Host "=========================================================" -ForegroundColor Green
Write-Host "  ZombieBuddy est installe sur votre PC !                " -ForegroundColor Green
Write-Host "=========================================================" -ForegroundColor Green
Write-Host "Normal Launch (ProjectZomboid64.json) et Alternate Launch (ProjectZomboid64.bat) sont tous les deux patches." -ForegroundColor Cyan
Write-Host "(Note : inutile d'ajouter quoi que ce soit dans les Options de lancement Steam pour eviter de charger l'agent en double)." -ForegroundColor Yellow
