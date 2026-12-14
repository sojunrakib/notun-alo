# ============================================================
#  Delivery App - Full Environment Setup Script
#  Installs: Git, VS Code, Flutter SDK, Android Studio,
#            Composer (PHP), Android cmdline-tools
#  Skips: Java 21, PHP 8.2, Node.js (already installed)
# ============================================================

$ErrorActionPreference = "Continue"
$ProgressPreference    = "SilentlyContinue"   # speeds up Invoke-WebRequest

# ── helpers ─────────────────────────────────────────────────
function Write-Header { param([string]$t)
    Write-Host "`n==========================================" -ForegroundColor Cyan
    Write-Host "  $t" -ForegroundColor Cyan
    Write-Host "==========================================`n" -ForegroundColor Cyan
}
function Write-Ok   { param([string]$m) Write-Host "  [OK] $m" -ForegroundColor Green  }
function Write-Warn { param([string]$m) Write-Host "  [!!] $m" -ForegroundColor Yellow }
function Write-Info { param([string]$m) Write-Host "  [..] $m" -ForegroundColor White  }
function Write-Err  { param([string]$m) Write-Host "  [XX] $m" -ForegroundColor Red    }

function Test-Cmd { param([string]$c) return [bool](Get-Command $c -ErrorAction SilentlyContinue) }

function Refresh-Path {
    $env:PATH = [System.Environment]::GetEnvironmentVariable("PATH","Machine") + ";" +
                [System.Environment]::GetEnvironmentVariable("PATH","User")
}

function Add-ToUserPath {
    param([string]$Dir)
    $current = [System.Environment]::GetEnvironmentVariable("PATH","User")
    if ($current -notlike "*$Dir*") {
        [System.Environment]::SetEnvironmentVariable("PATH", "$current;$Dir", "User")
        $env:PATH += ";$Dir"
        Write-Ok "Added to PATH: $Dir"
    }
}

Write-Header "Delivery App - Environment Setup"
Write-Info "Time: $(Get-Date -Format 'yyyy-MM-dd HH:mm:ss')"
Write-Info "Already installed: Java 21, PHP 8.2, Node.js - SKIPPING those."

# ============================================================
# STEP 1 - GIT
# ============================================================
Write-Header "Step 1/6 - Git"

if (Test-Cmd "git") {
    Write-Ok "Git already installed: $(git --version)"
} else {
    Write-Info "Installing Git via winget..."
    winget install --id Git.Git --silent --accept-package-agreements --accept-source-agreements
    Refresh-Path
    if (Test-Cmd "git") {
        Write-Ok "Git installed: $(git --version)"
    } else {
        Write-Warn "Git may need a terminal restart to appear on PATH."
    }
}

# ============================================================
# STEP 2 - VS CODE
# ============================================================
Write-Header "Step 2/6 - Visual Studio Code"

if (Test-Cmd "code") {
    Write-Ok "VS Code already installed: $(code --version 2>&1 | Select-Object -First 1)"
} else {
    Write-Info "Installing VS Code via winget..."
    winget install --id Microsoft.VisualStudioCode --silent --accept-package-agreements --accept-source-agreements
    Refresh-Path
    if (Test-Cmd "code") {
        Write-Ok "VS Code installed."
    } else {
        Write-Warn "VS Code may need a terminal restart."
    }
}

# ============================================================
# STEP 3 - COMPOSER (PHP dependency manager)
# ============================================================
Write-Header "Step 3/6 - Composer (PHP)"

if (Test-Cmd "composer") {
    Write-Ok "Composer already installed: $(composer --version 2>&1 | Select-Object -First 1)"
} else {
    Write-Info "Downloading Composer installer..."
    $composerSetup = "$env:TEMP\composer-setup.php"
    $composerBin   = "C:\ProgramData\ComposerSetup\bin"

    try {
        Invoke-WebRequest -Uri "https://getcomposer.org/installer" -OutFile $composerSetup -UseBasicParsing
        Write-Ok "Composer installer downloaded."
        New-Item -ItemType Directory -Force -Path $composerBin | Out-Null
        php $composerSetup --install-dir=$composerBin --filename=composer

        $wrapperContent = "@echo off`r`nphp `"$composerBin\composer`" %*"
        Set-Content -Path "$composerBin\composer.bat" -Value $wrapperContent

        Add-ToUserPath $composerBin
        Refresh-Path

        if (Test-Cmd "composer") {
            Write-Ok "Composer installed: $(composer --version 2>&1 | Select-Object -First 1)"
        } else {
            Write-Warn "Composer installed at $composerBin - restart terminal and try: composer --version"
        }
    } catch {
        Write-Err "Composer install failed: $_"
        Write-Warn "Manual install: https://getcomposer.org/download/"
    }
}

# ============================================================
# STEP 4 - FLUTTER SDK
# ============================================================
Write-Header "Step 4/6 - Flutter SDK"

$FlutterDir = "C:\flutter"
$FlutterBin = "$FlutterDir\bin"

if (Test-Cmd "flutter") {
    Write-Ok "Flutter already installed: $(flutter --version 2>&1 | Select-Object -First 1)"
} else {
    if (Test-Path $FlutterDir) {
        Write-Info "Flutter folder exists at $FlutterDir - adding to PATH..."
        Add-ToUserPath $FlutterBin
        Refresh-Path
    } else {
        Write-Info "Downloading Flutter SDK (stable channel) via winget..."
        winget install --id Google.FlutterSDK --silent --accept-package-agreements --accept-source-agreements 2>&1
        Refresh-Path

        if (-not (Test-Cmd "flutter")) {
            Write-Info "Winget Flutter not on PATH. Trying git clone fallback..."
            Write-Info "This may take several minutes (approx 350 MB)..."
            $gitCmd = Get-Command "git" -ErrorAction SilentlyContinue
            if ($gitCmd) {
                git clone https://github.com/flutter/flutter.git -b stable --depth 1 $FlutterDir
                Add-ToUserPath $FlutterBin
                Refresh-Path
            } else {
                Write-Err "Git not available for Flutter clone. Install Git first (restart terminal)."
            }
        }
    }

    Refresh-Path
    if (Test-Cmd "flutter") {
        Write-Ok "Flutter SDK ready: $(flutter --version 2>&1 | Select-Object -First 1)"
    } else {
        Write-Warn "Flutter may need a terminal restart. Expected path: $FlutterBin"
    }
}

# ============================================================
# STEP 5 - ANDROID STUDIO
# ============================================================
Write-Header "Step 5/6 - Android Studio"

$StudioPath1 = "$env:ProgramFiles\Android\Android Studio\bin\studio64.exe"
$StudioPath2 = "${env:ProgramFiles(x86)}\Android\Android Studio\bin\studio64.exe"

if ((Test-Path $StudioPath1) -or (Test-Path $StudioPath2)) {
    Write-Ok "Android Studio already installed."
} else {
    Write-Info "Installing Android Studio via winget..."
    Write-Info "This is a large download (~1 GB). Please wait..."
    winget install --id Google.AndroidStudio --silent --accept-package-agreements --accept-source-agreements
    if ((Test-Path $StudioPath1) -or (Test-Path $StudioPath2)) {
        Write-Ok "Android Studio installed."
    } else {
        Write-Warn "Android Studio installer may still be running."
        Write-Warn "If not found: https://developer.android.com/studio"
    }
}

# ============================================================
# STEP 6 - ANDROID SDK ENVIRONMENT VARIABLES
# ============================================================
Write-Header "Step 6/6 - Android SDK & Environment Variables"

$AndroidHome = "$env:LOCALAPPDATA\Android\Sdk"

Write-Info "Setting ANDROID_HOME = $AndroidHome"
[System.Environment]::SetEnvironmentVariable("ANDROID_HOME", $AndroidHome, "User")
$env:ANDROID_HOME = $AndroidHome

Add-ToUserPath "$AndroidHome\platform-tools"
Add-ToUserPath "$AndroidHome\cmdline-tools\latest\bin"
Add-ToUserPath "$AndroidHome\emulator"
Refresh-Path

if (Test-Path "$AndroidHome\platform-tools\adb.exe") {
    Write-Ok "adb found."
} else {
    Write-Info "adb not yet installed. It will be set up when Android Studio launches."
    Write-Info "Or after Studio setup run: sdkmanager 'platform-tools'"
}

# ============================================================
# VS CODE EXTENSIONS for Flutter + PHP dev
# ============================================================
Write-Header "Installing VS Code Extensions"
Refresh-Path

if (Test-Cmd "code") {
    $extensions = @(
        "Dart-Code.flutter",
        "Dart-Code.dart-code",
        "bmewburn.vscode-intelephense-client",
        "felixfbecker.php-debug",
        "onecentlin.laravel-blade",
        "amiralizadeh9480.laravel-extra-intellisense",
        "dbaeumer.vscode-eslint",
        "esbenp.prettier-vscode",
        "eamodio.gitlens",
        "ms-azuretools.vscode-docker"
    )

    foreach ($ext in $extensions) {
        Write-Info "Installing: $ext"
        code --install-extension $ext --force 2>&1 | Out-Null
        Write-Ok "Installed: $ext"
    }
} else {
    Write-Warn "VS Code CLI not on PATH yet - restart terminal, then run:"
    Write-Warn "  code --install-extension Dart-Code.flutter"
}

# ============================================================
# Flutter doctor
# ============================================================
Write-Header "Flutter Doctor"
Refresh-Path

if (Test-Cmd "flutter") {
    Write-Info "Running flutter doctor..."
    flutter doctor 2>&1
} else {
    Write-Warn "Flutter not on PATH. After restarting terminal, run: flutter doctor"
}

# ============================================================
# FINAL SUMMARY
# ============================================================
Write-Header "Installation Summary"
Refresh-Path

$checks = @(
    @{ Name = "Git";      Cmd = "git";      Arg = "--version" },
    @{ Name = "VS Code";  Cmd = "code";     Arg = "--version" },
    @{ Name = "PHP 8.2";  Cmd = "php";      Arg = "--version" },
    @{ Name = "Composer"; Cmd = "composer"; Arg = "--version" },
    @{ Name = "Node.js";  Cmd = "node";     Arg = "--version" },
    @{ Name = "Java 21";  Cmd = "java";     Arg = "--version" },
    @{ Name = "Flutter";  Cmd = "flutter";  Arg = "--version" },
    @{ Name = "Dart";     Cmd = "dart";     Arg = "--version" },
    @{ Name = "adb";      Cmd = "adb";      Arg = "--version" }
)

foreach ($c in $checks) {
    if (Test-Cmd $c.Cmd) {
        $ver = & $c.Cmd $c.Arg 2>&1 | Select-Object -First 1
        Write-Ok "$($c.Name): $ver"
    } else {
        Write-Warn "$($c.Name): NOT FOUND (may need terminal restart)"
    }
}

Write-Host "`n==========================================" -ForegroundColor Cyan
Write-Host "  NEXT STEPS AFTER RESTART" -ForegroundColor Cyan
Write-Host "==========================================`n" -ForegroundColor Cyan
Write-Host "  1. RESTART your terminal / VS Code" -ForegroundColor Yellow
Write-Host "  2. Run: flutter doctor" -ForegroundColor Yellow
Write-Host "     Accept Android licenses: flutter doctor --android-licenses" -ForegroundColor Gray
Write-Host "  3. Open Android Studio once to finish SDK setup" -ForegroundColor Yellow
Write-Host "  4. Create your Flutter project:" -ForegroundColor Yellow
Write-Host "     flutter create delivery_app" -ForegroundColor Gray
Write-Host "     cd delivery_app && flutter run" -ForegroundColor Gray
Write-Host "  5. Create your PHP/Laravel backend:" -ForegroundColor Yellow
Write-Host "     composer create-project laravel/laravel delivery-backend" -ForegroundColor Gray
Write-Host ""
Write-Ok "Setup complete! Please restart your terminal."
