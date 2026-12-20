<#
.SYNOPSIS
    Standard release build & quality-gate script for Starlight Events.
#>
[CmdletBinding()]
param(
    [switch]$BumpPatch,
    [switch]$BumpMinor,
    [switch]$BumpMajor,
    [switch]$NoBump,
    [switch]$AllowMajorRelease,
    [string]$VersionOverride,
    [switch]$DryRun,
    [switch]$NoCommit,
    [switch]$NoRelease,
    [string]$CommitMsg = "",
    [string]$ChangelogNote = ""
)

$ErrorActionPreference = 'Stop'
$RepoRoot   = $PSScriptRoot
$PluginSlug = 'starlight-events'
$PluginDir  = Join-Path $RepoRoot $PluginSlug
$MainFile   = Join-Path $PluginDir 'starlight-events.php'
$ReadmeTxt  = Join-Path $PluginDir 'readme.txt'
$DistDir    = Join-Path $RepoRoot 'dist'
$PhpExe     = 'C:\xampp\php\php.exe'

if (-not (Test-Path $MainFile)) { throw "Main plugin file not found: $MainFile" }

# 1. Read current version
$mainContent = [System.IO.File]::ReadAllText($MainFile)
if ($mainContent -notmatch '\*\s*Version:\s*([0-9]+\.[0-9]+\.[0-9]+)') {
    throw "Could not parse Version header in $MainFile"
}
$CurrentVersion = $Matches[1]
$parts = $CurrentVersion.Split('.')
[int]$maj = $parts[0]; [int]$min = $parts[1]; [int]$pat = $parts[2]

if ($VersionOverride) {
    $NewVersion = $VersionOverride
} elseif ($NoBump) {
    $NewVersion = $CurrentVersion
} elseif ($BumpMajor) {
    if ($maj -eq 0 -and -not $AllowMajorRelease) {
        throw "Hard 1.0.0 Beta Ceiling Guard: pass -AllowMajorRelease to bump 0.x.y to 1.0.0."
    }
    $NewVersion = "$($maj + 1).0.0"
} elseif ($BumpMinor) {
    $NewVersion = "$maj.$($min + 1).0"
} elseif ($BumpPatch) {
    $NewVersion = "$maj.$min.$($pat + 1)"
} else {
    $prevEap = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    $lastTag = (& git describe --tags --abbrev=0 2>$null | Select-Object -First 1)
    if ($lastTag) {
        $commitText = ((& git log "$lastTag..HEAD" --pretty=format:"%s%n%b" 2>$null) -join "`n")
    } else {
        $commitText = ((& git log -n 10 --pretty=format:"%s%n%b" 2>$null) -join "`n")
    }
    $ErrorActionPreference = $prevEap

    if ($commitText -match '(?m)(BREAKING CHANGE|^[a-z]+(\([^)]+\))?!:)') {
        if ($maj -eq 0 -and -not $AllowMajorRelease) {
            $NewVersion = "$maj.$($min + 1).0"
            Write-Host "[AUTO-SEMVER] Breaking change detected on 0.x.y (minor bump) -> $NewVersion" -ForegroundColor Yellow
        } else {
            $NewVersion = "$($maj + 1).0.0"
            Write-Host "[AUTO-SEMVER] Detected Major bump -> $NewVersion" -ForegroundColor Cyan
        }
    } elseif ($commitText -match '(?m)^feat(\([^)]+\))?:') {
        $NewVersion = "$maj.$($min + 1).0"
        Write-Host "[AUTO-SEMVER] Detected Minor bump -> $NewVersion" -ForegroundColor Cyan
    } else {
        $NewVersion = "$maj.$min.$($pat + 1)"
        Write-Host "[AUTO-SEMVER] Detected Patch bump -> $NewVersion" -ForegroundColor Cyan
    }
}

Write-Host "=== Starlight Events Build ($CurrentVersion -> $NewVersion) ===" -ForegroundColor Cyan

# 2. Syntax gates (PHP + JS)
if (Test-Path $PhpExe) {
    $phpFiles = Get-ChildItem -Path $PluginDir -Filter '*.php' -Recurse
    foreach ($f in $phpFiles) {
        $out = & $PhpExe -l $f.FullName 2>&1
        if ($LASTEXITCODE -ne 0) { throw "PHP syntax error in $($f.FullName): $out" }
    }
    Write-Host "[PASS] PHP lint passed ($($phpFiles.Count) files)" -ForegroundColor Green
}

$nodeCmd = Get-Command node -ErrorAction SilentlyContinue
if ($nodeCmd) {
    $jsFiles = Get-ChildItem -Path $PluginDir -Filter '*.js' -Recurse
    foreach ($f in $jsFiles) {
        $out = & node --check $f.FullName 2>&1
        if ($LASTEXITCODE -ne 0) { throw "JS syntax error in $($f.FullName): $out" }
    }
    Write-Host "[PASS] JS syntax check passed ($($jsFiles.Count) files)" -ForegroundColor Green
}

$TestRunner = Join-Path $RepoRoot 'tests\run-tests.php'
if ((Test-Path $PhpExe) -and (Test-Path $TestRunner)) {
    $testOut = & $PhpExe $TestRunner 2>&1
    if ($LASTEXITCODE -ne 0) {
        $testOut | ForEach-Object { Write-Host $_ -ForegroundColor Red }
        throw "Automated PHP tests failed."
    }
    Write-Host ($testOut -join "`n") -ForegroundColor Green
}

$JsTestFiles = Get-ChildItem -Path (Join-Path $RepoRoot 'tests') -Filter 'test-*.mjs' -File | Sort-Object Name
if ($nodeCmd -and $JsTestFiles.Count -gt 0) {
    $jsPaths = $JsTestFiles | ForEach-Object { $_.FullName }
    $jsTestOut = & node --test @jsPaths 2>&1
    if ($LASTEXITCODE -ne 0) {
        $jsTestOut | ForEach-Object { Write-Host $_ -ForegroundColor Red }
        throw "Automated JS tests failed."
    }
    Write-Host "[PASS] JS test suites passed ($($JsTestFiles.Count) files)" -ForegroundColor Green
}

if ($DryRun) {
    Write-Host "[DRY RUN] Skipping version write and packaging." -ForegroundColor Yellow
    exit 0
}

# 3. Sync version if bumped
if ($NewVersion -ne $CurrentVersion) {
    $utf8NoBom = New-Object System.Text.UTF8Encoding($false)
    $updatedMain = $mainContent -replace '(\*\s*Version:\s*)[0-9]+\.[0-9]+\.[0-9]+', "`${1}$NewVersion"
    $updatedMain = $updatedMain -replace "(define\(\s*'SE_VERSION',\s*')[0-9]+\.[0-9]+\.[0-9]+('\s*\);)", "`${1}$NewVersion`${2}"
    [System.IO.File]::WriteAllText($MainFile, $updatedMain, $utf8NoBom)

    if (Test-Path $ReadmeTxt) {
        $rt = [System.IO.File]::ReadAllText($ReadmeTxt)
        $rt = $rt -replace '(Stable tag:\s*)[0-9]+\.[0-9]+\.[0-9]+', "`${1}$NewVersion"
        if ($ChangelogNote -and ($rt -notmatch ("(?m)^=\s*" + [regex]::Escape($NewVersion) + "\s*="))) {
            $entry = "= $NewVersion =`r`n* $ChangelogNote`r`n`r`n"
            $rt = $rt -replace '(==\s*Changelog\s*==\r?\n\r?\n)', "`${1}$entry"
        }
        [System.IO.File]::WriteAllText($ReadmeTxt, $rt, $utf8NoBom)
    }
}

# 4. Package clean dist/<slug>.zip with <slug>/ root folder
New-Item -ItemType Directory -Force -Path $DistDir | Out-Null
$ZipPath = Join-Path $DistDir "$PluginSlug.zip"
if (Test-Path $ZipPath) { Remove-Item $ZipPath -Force }

Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem
$zip = [System.IO.Compression.ZipFile]::Open($ZipPath, [System.IO.Compression.ZipArchiveMode]::Create)
try {
    $allFiles = Get-ChildItem -Path $PluginDir -File -Recurse
    foreach ($f in $allFiles) {
        $rel = $f.FullName.Substring($PluginDir.Length).TrimStart('\', '/').Replace('\', '/')
        $entryName = "$PluginSlug/$rel"
        [System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile($zip, $f.FullName, $entryName, [System.IO.Compression.CompressionLevel]::Optimal) | Out-Null
    }
} finally {
    $zip.Dispose()
}

$hash = (Get-FileHash -Path $ZipPath -Algorithm SHA256).Hash
$size = (Get-Item $ZipPath).Length
$verMeta = @{
    plugin  = $PluginSlug
    version = $NewVersion
    zip     = "$PluginSlug.zip"
    bytes   = $size
    sha256  = $hash
    builtAt = (Get-Date).ToString('o')
} | ConvertTo-Json -Depth 3
[System.IO.File]::WriteAllText((Join-Path $DistDir 'version.json'), $verMeta, (New-Object System.Text.UTF8Encoding($false)))

Write-Host "[OK] Built $ZipPath ($size bytes, SHA256: $hash)" -ForegroundColor Green

# 5. Auto-Commit, Tag, Push & GitHub Release
if (-not $NoCommit) {
    $prevEap = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        & git add -A
        if ($LASTEXITCODE -ne 0) { throw "git add failed with exit code $LASTEXITCODE" }

        $dirty = & git status --porcelain
        if ($dirty) {
            $msg = if ($CommitMsg) { $CommitMsg } else { "Release v$NewVersion" }
            & git commit -m $msg
            if ($LASTEXITCODE -ne 0) { throw "git commit failed with exit code $LASTEXITCODE" }
            Write-Host "[OK] Git committed: $msg" -ForegroundColor Green
        } else {
            Write-Host "[SKIP] Working tree clean; nothing to commit." -ForegroundColor Yellow
        }

        if ($NewVersion -ne $CurrentVersion) {
            $tagName = "v$NewVersion"
            $hasTag  = & git tag -l $tagName
            if (-not $hasTag) {
                & git tag -a $tagName -m "Release $tagName"
                if ($LASTEXITCODE -ne 0) { throw "git tag failed with exit code $LASTEXITCODE" }
                Write-Host "[OK] Created tag $tagName" -ForegroundColor Green
            }

            & git push origin HEAD
            if ($LASTEXITCODE -ne 0) { throw "git push origin HEAD failed with exit code $LASTEXITCODE" }
            & git push origin $tagName
            if ($LASTEXITCODE -ne 0) { throw "git push origin $tagName failed with exit code $LASTEXITCODE" }
            Write-Host "[OK] Pushed commit and $tagName to origin" -ForegroundColor Green

            $ghCmd = Get-Command gh -ErrorAction SilentlyContinue
            if (-not $NoRelease -and $ghCmd) {
                $releaseRepo = 'remarkablepc/Starlight-Events'
                $relUrl = (& git remote get-url release 2>$null | Select-Object -First 1)
                if ($relUrl -and ($relUrl -match 'github\.com[:/]([^/]+/[^/.]+?)(?:\.git)?$')) {
                    $releaseRepo = $Matches[1]
                }

                $releaseNotes = "Release $tagName"
                if ($ChangelogNote) {
                    $releaseNotes = $ChangelogNote
                } elseif (Test-Path $ReadmeTxt) {
                    $rtNow = [System.IO.File]::ReadAllText($ReadmeTxt)
                    if ($rtNow -match ("(?ms)^=\s*" + [regex]::Escape($NewVersion) + "\s*=\s*\r?\n(.*?)(?=\r?\n=\s*[0-9]|\z)")) {
                        $releaseNotes = $Matches[1].Trim()
                    }
                }

                & gh release view $tagName --repo $releaseRepo 2>$null | Out-Null
                if ($LASTEXITCODE -eq 0) {
                    & gh release upload $tagName $ZipPath --repo $releaseRepo --clobber
                    if ($LASTEXITCODE -ne 0) { throw "gh release upload failed with exit code $LASTEXITCODE" }
                    Write-Host "[OK] Updated GitHub release $tagName on $releaseRepo" -ForegroundColor Green
                } else {
                    $notesFile = [System.IO.Path]::GetTempFileName()
                    try {
                        [System.IO.File]::WriteAllText($notesFile, $releaseNotes, [System.Text.UTF8Encoding]::new($false))
                        & gh release create $tagName $ZipPath --repo $releaseRepo --title "Starlight Events $tagName" --notes-file $notesFile
                        if ($LASTEXITCODE -ne 0) { throw "gh release create failed with exit code $LASTEXITCODE" }
                    } finally {
                        if (Test-Path $notesFile) { Remove-Item $notesFile -Force -ErrorAction SilentlyContinue }
                    }
                    Write-Host "[OK] Published GitHub release $tagName on $releaseRepo" -ForegroundColor Green
                }
            }
        }
    } finally {
        $ErrorActionPreference = $prevEap
    }
}
