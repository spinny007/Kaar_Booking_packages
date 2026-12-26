param(
    [string]$OutputDirectory = (Join-Path $PSScriptRoot 'build')
)
$ErrorActionPreference = 'Stop'
$source = Join-Path $PSScriptRoot 'src'
$staging = Join-Path ([System.IO.Path]::GetTempPath()) ('kaarbooking-build-' + [guid]::NewGuid().ToString('N'))
$packageStage = Join-Path $staging 'package'
New-Item -ItemType Directory -Path $OutputDirectory -Force | Out-Null
New-Item -ItemType Directory -Path $packageStage -Force | Out-Null

Add-Type -AssemblyName System.IO.Compression
function New-PortableZip([string]$SourcePath, [string]$Destination) {
    if (Test-Path -LiteralPath $Destination) { Remove-Item -LiteralPath $Destination -Force }
    $stream = [IO.File]::Open($Destination, [IO.FileMode]::CreateNew)
    try {
        $archive = [IO.Compression.ZipArchive]::new($stream, [IO.Compression.ZipArchiveMode]::Create, $false)
        try {
            $base = (Resolve-Path -LiteralPath $SourcePath).Path.TrimEnd('\')
            foreach ($file in Get-ChildItem -LiteralPath $base -Recurse -File | Sort-Object FullName) {
                $relative = $file.FullName.Substring($base.Length + 1).Replace('\','/')
                $entry = $archive.CreateEntry($relative, [IO.Compression.CompressionLevel]::Optimal)
                $entry.LastWriteTime = $file.LastWriteTime
                $input = [IO.File]::OpenRead($file.FullName)
                $output = $entry.Open()
                try { $input.CopyTo($output) } finally { $output.Dispose(); $input.Dispose() }
            }
        } finally { $archive.Dispose() }
    } finally { $stream.Dispose() }
}

function New-ExtensionZip([string]$SourcePath, [string]$ZipName) {
    $destination = Join-Path $packageStage $ZipName
    New-PortableZip $SourcePath $destination
}

try {
    New-ExtensionZip (Join-Path $source 'component') 'com_kaarbooking.zip'
    New-ExtensionZip (Join-Path $source 'modules\mod_kaarbooking_booking_form') 'mod_kaarbooking_booking_form.zip'
    New-ExtensionZip (Join-Path $source 'modules\mod_kaarbooking_package_grid') 'mod_kaarbooking_package_grid.zip'
    New-ExtensionZip (Join-Path $source 'plugins\webservices\kaarbooking') 'plg_webservices_kaarbooking.zip'
    New-ExtensionZip (Join-Path $source 'plugins\api-authentication\kaarbooking') 'plg_api-authentication_kaarbooking.zip'
    New-ExtensionZip (Join-Path $source 'plugins\task\kaarbooking') 'plg_task_kaarbooking.zip'
    Copy-Item -LiteralPath (Join-Path $source 'pkg_kaarbooking.xml') -Destination (Join-Path $packageStage 'pkg_kaarbooking.xml')
    Copy-Item -LiteralPath (Join-Path $source 'package-script.php') -Destination (Join-Path $packageStage 'script.php')
    Copy-Item -LiteralPath (Join-Path $source 'language') -Destination (Join-Path $packageStage 'language') -Recurse
    $packageZip = Join-Path $OutputDirectory 'pkg_kaarbooking_1.0.0.zip'
    New-PortableZip $packageStage $packageZip

    $wpZip = Join-Path $OutputDirectory 'plg_wordpress_kaar_booking_1.0.0.zip'
    # WordPress names the plugin folder after the folder in the zip. Without one it uses the file name, and every version becomes a second plugin.
    $wpStage = Join-Path $staging 'wordpress'
    New-Item -ItemType Directory -Path $wpStage -Force | Out-Null
    Copy-Item -LiteralPath (Join-Path (Split-Path $PSScriptRoot -Parent) 'WordPress\kaar-booking') -Destination $wpStage -Recurse
    New-PortableZip $wpStage $wpZip
    Get-Item -LiteralPath $packageZip, $wpZip | Select-Object FullName, Length, LastWriteTime
}
finally {
    if (Test-Path -LiteralPath $staging) {
        Remove-Item -LiteralPath $staging -Recurse -Force
    }
}
