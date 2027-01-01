param(
    [Parameter(Mandatory = $true)]
    [string]$ServerHost,
    [Parameter(Mandatory = $true)]
    [string]$SshUser,
    [string]$RemoteTempDir = "/tmp/zomboid-manager",
    [string]$ContainerHint = ""
)

$ErrorActionPreference = 'Stop'

Write-Host "=== 1/3 Validation & generation de zomboid-manager.zip ===" -ForegroundColor Cyan
& (Join-Path $PSScriptRoot 'build-zip.ps1')

$RepoRoot = Split-Path -Parent $PSScriptRoot
$LocalPluginDir = Join-Path $RepoRoot 'zomboid-manager'
$Target = "${SshUser}@${ServerHost}"

Write-Host ""
Write-Host "=== 2/3 Transfert SCP vers ${Target}:${RemoteTempDir} ===" -ForegroundColor Cyan
& ssh $Target "rm -rf $RemoteTempDir && mkdir -p $RemoteTempDir"
if ($LASTEXITCODE -ne 0) { throw "Echec preparation dossier distant via SSH." }

& scp -r "$LocalPluginDir\." "${Target}:${RemoteTempDir}/"
if ($LASTEXITCODE -ne 0) { throw "Echec transfert SCP vers $Target." }

Write-Host ""
Write-Host "=== 3/3 Deploiement dans le conteneur Docker Pelican ===" -ForegroundColor Cyan
if ($ContainerHint -ne "") {
    $RemoteScript = "PANEL='$ContainerHint'; " +
        "echo `"Conteneur cible : `$PANEL`"; " +
        "sudo docker cp $RemoteTempDir/. `$PANEL:/var/www/html/plugins/zomboid-manager/ && " +
        "sudo docker exec -u root `$PANEL chown -R www-data:www-data /var/www/html/plugins/zomboid-manager /var/www/html/storage /var/www/html/bootstrap/cache && " +
        "sudo docker exec -u www-data `$PANEL php artisan optimize:clear && " +
        "rm -rf $RemoteTempDir"
} else {
    $RemoteScript = "PANEL=`$(sudo docker ps --format '{{.Names}}' | grep -iE 'panel|pelican' | head -n 1); " +
        "if [ -z `"`$PANEL`" ]; then echo 'Aucun conteneur Pelican trouve'; exit 1; fi; " +
        "echo `"Conteneur detecte : `$PANEL`"; " +
        "sudo docker cp $RemoteTempDir/. `$PANEL:/var/www/html/plugins/zomboid-manager/ && " +
        "sudo docker exec -u root `$PANEL chown -R www-data:www-data /var/www/html/plugins/zomboid-manager /var/www/html/storage /var/www/html/bootstrap/cache && " +
        "sudo docker exec -u www-data `$PANEL php artisan optimize:clear && " +
        "rm -rf $RemoteTempDir"
}

& ssh -t $Target $RemoteScript
if ($LASTEXITCODE -ne 0) { throw "Echec deploiement dans Docker Pelican." }

Write-Host ""
Write-Host "Deploiement termine ! Rafraichissez votre page Pelican (F5)." -ForegroundColor Green
