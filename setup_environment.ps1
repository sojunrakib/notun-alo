# Notun Alo - Full Development Environment Setup Script
# Installs: Python 3.11, Node.js (JS/TS), Java 21, PHP 8.2
# Plus: pip packages, npm global tools, Python venv

param (
    [switch]$SkipPython,
    [switch]$SkipNode,
    [switch]$SkipJava,
    [switch]$SkipPHP
)

$ErrorActionPreference = "Continue"
$ProjectRoot = $PSScriptRoot

function Write-Header {
    param([string]$Title)
    Write-Host ""
    Write-Host "==========================================" -ForegroundColor Cyan
    Write-Host "  $Title" -ForegroundColor Cyan
    Write-Host "==========================================" -ForegroundColor Cyan
    Write-Host ""
}

function Write-Ok   { param([string]$msg) Write-Host "  [OK] $msg" -ForegroundColor Green }
function Write-Warn { param([string]$msg) Write-Host "  [!!] $msg" -ForegroundColor Yellow }
function Write-Info { param([string]$msg) Write-Host "  [..] $msg" -ForegroundColor White }

function Test-Cmd {
    param([string]$cmd)
    return [bool](Get-Command $cmd -ErrorAction SilentlyContinue)
}

function Refresh-Path {
    $env:PATH = [System.Environment]::GetEnvironmentVariable("PATH","Machine") + ";" +
                [System.Environment]::GetEnvironmentVariable("PATH","User")
}

Write-Header "Notun Alo - Environment Setup"
Write-Info "Project root: $ProjectRoot"
Write-Info "Time: $(Get-Date -Format 'yyyy-MM-dd HH:mm:ss')"

# ==========================================
# 1. PYTHON 3.11
# ==========================================
Write-Header "Step 1/4 - Python 3.11"

if (-not $SkipPython) {
    if (Test-Cmd "python") {
        $pyVer = python --version 2>&1
        Write-Ok "Python already installed: $pyVer"
    } else {
        Write-Info "Installing Python 3.11 via winget..."
        winget install --id Python.Python.3.11 --silent --accept-package-agreements --accept-source-agreements
        Refresh-Path
        if (Test-Cmd "python") {
            Write-Ok "Python installed: $(python --version 2>&1)"
        } else {
            Write-Warn "Python may need a terminal restart to appear on PATH."
        }
    }

    Write-Info "Setting up Python virtual environment (.venv)..."
    $venvPath = Join-Path $ProjectRoot ".venv"
    if (-not (Test-Path $venvPath)) {
        python -m venv $venvPath
        Write-Ok "Created .venv at $venvPath"
    } else {
        Write-Ok ".venv already exists."
    }

    Write-Info "Installing Python packages from requirements.txt..."
    $pip = Join-Path $venvPath "Scripts\pip.exe"
    if (Test-Path $pip) {
        & $pip install --upgrade pip --quiet
        & $pip install -r (Join-Path $ProjectRoot "requirements.txt")
        Write-Ok "Python packages installed."
    } else {
        Write-Warn "pip not found in .venv - try: .venv\Scripts\activate"
    }
} else {
    Write-Warn "Skipping Python (--SkipPython flag set)"
}

# ==========================================
# 2. NODE.JS (JavaScript + TypeScript)
# ==========================================
Write-Header "Step 2/4 - Node.js (JavaScript / TypeScript)"

if (-not $SkipNode) {
    if (Test-Cmd "node") {
        Write-Ok "Node.js already installed: $(node --version)"
        Write-Ok "npm: $(npm --version)"
    } else {
        Write-Info "Installing Node.js LTS via winget..."
        winget install --id OpenJS.NodeJS.LTS --silent --accept-package-agreements --accept-source-agreements
        Refresh-Path
        if (Test-Cmd "node") {
            Write-Ok "Node.js installed: $(node --version)"
        } else {
            Write-Warn "Node.js may need a terminal restart."
        }
    }

    Refresh-Path
    if (Test-Cmd "npm") {
        Write-Info "Installing global TypeScript tooling..."
        npm install -g typescript ts-node @types/node 2>&1 | Out-Null
        Write-Ok "TypeScript installed: $(tsc --version 2>&1)"
        Write-Ok "ts-node installed globally."

        $pkgJson = Join-Path $ProjectRoot "package.json"
        if (Test-Path $pkgJson) {
            Write-Info "Found package.json - running npm install..."
            npm install --prefix $ProjectRoot
            Write-Ok "npm dependencies installed."
        }
    }
} else {
    Write-Warn "Skipping Node.js (--SkipNode flag set)"
}

# ==========================================
# 3. JAVA 21 (LTS)
# ==========================================
Write-Header "Step 3/4 - Java 21 (LTS - Temurin OpenJDK)"

if (-not $SkipJava) {
    if (Test-Cmd "java") {
        $javaVer = java --version 2>&1 | Select-Object -First 1
        Write-Ok "Java already installed: $javaVer"
    } else {
        Write-Info "Installing Java 21 (Temurin/OpenJDK) via winget..."
        winget install --id EclipseAdoptium.Temurin.21.JDK --silent --accept-package-agreements --accept-source-agreements
        Refresh-Path
        if (Test-Cmd "java") {
            Write-Ok "Java installed: $(java --version 2>&1 | Select-Object -First 1)"
        } else {
            Write-Warn "Java may need a terminal restart to appear on PATH."
        }
    }
} else {
    Write-Warn "Skipping Java (--SkipJava flag set)"
}

# ==========================================
# 4. PHP 8.2
# ==========================================
Write-Header "Step 4/4 - PHP 8.2"

if (-not $SkipPHP) {
    if (Test-Cmd "php") {
        $phpVer = php --version 2>&1 | Select-Object -First 1
        Write-Ok "PHP already installed: $phpVer"
    } else {
        Write-Info "Installing PHP 8.2 via winget..."
        winget install --id PHP.PHP.8.2 --silent --accept-package-agreements --accept-source-agreements
        Refresh-Path
        if (Test-Cmd "php") {
            Write-Ok "PHP installed: $(php --version 2>&1 | Select-Object -First 1)"
        } else {
            Write-Warn "PHP may need a terminal restart. Alternatively, install XAMPP."
        }
    }
} else {
    Write-Warn "Skipping PHP (--SkipPHP flag set)"
}

# ==========================================
# .env setup
# ==========================================
Write-Header ".env Setup"

$envFile    = Join-Path $ProjectRoot ".env"
$envExample = Join-Path $ProjectRoot ".env.example"

if (-not (Test-Path $envFile)) {
    if (Test-Path $envExample) {
        Copy-Item $envExample $envFile
        Write-Ok ".env created from .env.example"
        Write-Warn "ACTION REQUIRED: Edit .env with your DB credentials and GEMINI_API_KEY"
    } else {
        Write-Warn ".env.example not found - skipping .env creation"
    }
} else {
    Write-Ok ".env already exists."
}

# ==========================================
# Summary
# ==========================================
Write-Header "Installation Summary"

Refresh-Path

$checks = @(
    @{ Name = "Python 3.11"; Cmd = "python";  ArgStr = "--version" },
    @{ Name = "pip";         Cmd = "pip";     ArgStr = "--version" },
    @{ Name = "Node.js";     Cmd = "node";    ArgStr = "--version" },
    @{ Name = "npm";         Cmd = "npm";     ArgStr = "--version" },
    @{ Name = "TypeScript";  Cmd = "tsc";     ArgStr = "--version" },
    @{ Name = "Java 21";     Cmd = "java";    ArgStr = "--version" },
    @{ Name = "PHP 8.2";     Cmd = "php";     ArgStr = "--version" }
)

foreach ($c in $checks) {
    if (Test-Cmd $c.Cmd) {
        $ver = & $c.Cmd $c.ArgStr 2>&1 | Select-Object -First 1
        Write-Ok "$($c.Name): $ver"
    } else {
        Write-Warn "$($c.Name): NOT FOUND (may need terminal restart)"
    }
}

Write-Host ""
Write-Host "==========================================" -ForegroundColor Cyan
Write-Host "  NEXT STEPS" -ForegroundColor Cyan
Write-Host "==========================================" -ForegroundColor Cyan
Write-Host ""
Write-Host "  1. Restart your terminal to refresh PATH" -ForegroundColor Yellow
Write-Host "  2. Edit .env with your credentials:" -ForegroundColor Yellow
Write-Host "       DB_HOST, DB_USER, DB_PASS, GEMINI_API_KEY" -ForegroundColor Gray
Write-Host ""
Write-Host "  3. Activate the Python virtual environment:" -ForegroundColor Yellow
Write-Host "       .venv\Scripts\activate" -ForegroundColor Gray
Write-Host ""
Write-Host "  4. Start the AI/RAG service:" -ForegroundColor Yellow
Write-Host "       python ingest.py    (first time only - indexes documents)" -ForegroundColor Gray
Write-Host "       python app.py       (starts Flask on :5000)" -ForegroundColor Gray
Write-Host ""
Write-Host "  5. Or start everything with Docker:" -ForegroundColor Yellow
Write-Host "       docker compose up -d" -ForegroundColor Gray
Write-Host ""
Write-Host "  6. Open in browser:" -ForegroundColor Yellow
Write-Host "       http://localhost:8080/  (Docker)" -ForegroundColor Gray
Write-Host "       http://localhost/notun-alo-main/  (XAMPP)" -ForegroundColor Gray
Write-Host ""
Write-Ok "Setup script finished!"
