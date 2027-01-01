$ErrorActionPreference = 'Stop'

Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem

$RepoRoot  = Split-Path -Parent $PSScriptRoot
$PluginDir = Join-Path $RepoRoot 'zomboid-manager'
$ZipPath   = Join-Path $RepoRoot 'zomboid-manager.zip'

if (-not (Test-Path (Join-Path $PluginDir 'plugin.json'))) {
    throw "plugin.json introuvable dans $PluginDir"
}

if (Test-Path $ZipPath) {
    Remove-Item $ZipPath -Force
}

$utf8NoBom = New-Object System.Text.UTF8Encoding($false)

# 1) Verifications statiques (UTF-8 sans BOM, plugin.json valide, directives Blade equilibrees)
$manifestRaw = [System.IO.File]::ReadAllText((Join-Path $PluginDir 'plugin.json'), $utf8NoBom)
$manifest = $manifestRaw | ConvertFrom-Json
if ($manifest.id -ne 'zomboid-manager') {
    throw "L'ID dans plugin.json doit etre 'zomboid-manager'"
}

$allFiles = Get-ChildItem -Path $PluginDir -Recurse -File
foreach ($f in $allFiles) {
    $bytes = [System.IO.File]::ReadAllBytes($f.FullName)
    if ($bytes.Length -ge 3 -and $bytes[0] -eq 0xEF -and $bytes[1] -eq 0xBB -and $bytes[2] -eq 0xBF) {
        # Re-ecrire sans BOM UTF-8 (obligatoire pour PHP / Livewire)
        $text = [System.IO.File]::ReadAllText($f.FullName)
        [System.IO.File]::WriteAllText($f.FullName, $text, $utf8NoBom)
        Write-Host "BOM retire sur : $($f.FullName)"
    }

    if ($f.Extension -eq '.php' -and -not $f.Name.EndsWith('.blade.php')) {
        $text = [System.IO.File]::ReadAllText($f.FullName, $utf8NoBom)
        if (-not $text.StartsWith('<?php')) {
            throw "Le fichier PHP $($f.Name) ne commence pas exactement par <?php"
        }
    }
}

# Verification des directives Blade
$bladePath = Join-Path $PluginDir 'resources\views\filament\server\pages\zomboid-manager.blade.php'
$bladeText = [System.IO.File]::ReadAllText($bladePath, $utf8NoBom)

if ($bladeText -match '(?m)^\s*use\s+[A-Za-z0-9_\\]+\s*;') {
    throw "Instruction 'use ...;' interdite detectee dans zomboid-manager.blade.php (casse la compilation Blade de Filament)"
}

$ifOpen      = ([regex]::Matches($bladeText, '@if\s*\(')).Count
$ifClose     = ([regex]::Matches($bladeText, '@endif\b')).Count
$forOpen     = ([regex]::Matches($bladeText, '@foreach\s*\(')).Count
$forClose    = ([regex]::Matches($bladeText, '@endforeach\b')).Count
$forelseOpen = ([regex]::Matches($bladeText, '@forelse\s*\(')).Count
$forelseEnd  = ([regex]::Matches($bladeText, '@endforelse\b')).Count
$phpOpen     = ([regex]::Matches($bladeText, '@php\b')).Count
$phpClose    = ([regex]::Matches($bladeText, '@endphp\b')).Count
$elseifCount = ([regex]::Matches($bladeText, '@elseif\s*\(')).Count

if ($ifOpen -ne $ifClose) { throw "Desequilibre @if ($ifOpen) / @endif ($ifClose)" }
if ($forOpen -ne $forClose) { throw "Desequilibre @foreach ($forOpen) / @endforeach ($forClose)" }
if ($forelseOpen -ne $forelseEnd) { throw "Desequilibre @forelse ($forelseOpen) / @endforelse ($forelseEnd)" }
if ($phpOpen -ne $phpClose) { throw "Desequilibre @php ($phpOpen) / @endphp ($phpClose)" }
if ($elseifCount -gt $ifOpen) { throw "Plus de @elseif ($elseifCount) que de @if ($ifOpen)" }

# 2) Construction du ZIP avec separateurs UNIX '/' et plugin.json directement a la racine
$fileStream = New-Object System.IO.FileStream($ZipPath, [System.IO.FileMode]::Create)
$archive = New-Object System.IO.Compression.ZipArchive($fileStream, [System.IO.Compression.ZipArchiveMode]::Create, $false)

try {
    $rootFull = (Resolve-Path $PluginDir).Path.TrimEnd('\', '/')
    foreach ($file in $allFiles) {
        $relPath = $file.FullName.Substring($rootFull.Length + 1).Replace('\', '/')
        $entry = $archive.CreateEntry($relPath, [System.IO.Compression.CompressionLevel]::Optimal)
        $entryStream = $entry.Open()
        try {
            $fileBytes = [System.IO.File]::ReadAllBytes($file.FullName)
            $entryStream.Write($fileBytes, 0, $fileBytes.Length)
        } finally {
            $entryStream.Dispose()
        }
    }
} finally {
    $archive.Dispose()
    $fileStream.Dispose()
}

# 3) Inspection finale de l'archive creee
$readZip = [System.IO.Compression.ZipFile]::OpenRead($ZipPath)
try {
    Write-Host "=== Archive zomboid-manager.zip generee avec succes ==="
    foreach ($e in $readZip.Entries) {
        if ($e.FullName.Contains('\')) {
            throw "Separateur Windows detecte dans l'archive : $($e.FullName)"
        }
        Write-Host ("  [OK] {0} ({1} octets)" -f $e.FullName, $e.Length)
    }
} finally {
    $readZip.Dispose()
}
