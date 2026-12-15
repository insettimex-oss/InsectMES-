param(
    [int] $Port = 8000
)

$ErrorActionPreference = 'Stop'
$cloudflared = Get-Command cloudflared -ErrorAction SilentlyContinue
if (-not $cloudflared) {
    $candidate = 'C:\Program Files (x86)\cloudflared\cloudflared.exe'
    if (Test-Path -LiteralPath $candidate) {
        $cloudflared = @{ Source = $candidate }
    } else {
        throw 'cloudflared no esta instalado. Instala Cloudflare.cloudflared y vuelve a intentar.'
    }
}

Write-Host "Exponiendo http://127.0.0.1:$Port mediante Cloudflare Quick Tunnel..."
Write-Host 'La URL es temporal: cambia al reiniciar el proceso.'
& $cloudflared.Source tunnel --no-autoupdate --url "http://127.0.0.1:$Port"
