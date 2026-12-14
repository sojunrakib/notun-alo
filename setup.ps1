# ==============================================================
#  setup.ps1 -- Notun Alo One-Click Local Setup (Windows / XAMPP)
# ==============================================================
#  Run from the project root:
#    powershell -ExecutionPolicy Bypass -File .\setup.ps1
# ==============================================================

$ErrorActionPreference = "Continue"
$ProjectRoot = Split-Path -Parent $MyInvocation.MyCommand.Definition
Set-Location $ProjectRoot

Write-Host ""
Write-Host "=========================================" -ForegroundColor Cyan
Write-Host "  Notun Alo -- Local Environment Setup  " -ForegroundColor Cyan
Write-Host "=========================================" -ForegroundColor Cyan
Write-Host ""

# ---- Helper Functions ----------------------------------------

function Write-Step { param([string]$msg) Write-Host "  >> $msg" -ForegroundColor Yellow }
function Write-OK   { param([string]$msg) Write-Host "    [OK] $msg" -ForegroundColor Green }
function Write-Warn { param([string]$msg) Write-Host "    [WARN] $msg" -ForegroundColor DarkYellow }
function Write-Fail { param([string]$msg) Write-Host "    [FAIL] $msg" -ForegroundColor Red }

# ---- STEP 0: Resolve .env -----------------------------------

Write-Step "Checking .env file..."

if (-not (Test-Path "$ProjectRoot\.env")) {
    Copy-Item "$ProjectRoot\.env.example" "$ProjectRoot\.env"
    Write-Warn ".env was missing -- created from .env.example."
    Write-Warn "Press Enter to continue with defaults (root / no password)..."
    Read-Host
} else {
    Write-OK ".env found."
}

# ---- Load .env values ----------------------------------------

$envVars = @{}
Get-Content "$ProjectRoot\.env" | ForEach-Object {
    $line = $_.Trim()
    if ($line -and -not $line.StartsWith("#")) {
        $parts = $line -split "=", 2
        if ($parts.Length -eq 2) {
            $envVars[$parts[0].Trim()] = $parts[1].Trim()
        }
    }
}

$DB_HOST = if ($envVars["DB_HOST"]) { $envVars["DB_HOST"] } else { "127.0.0.1" }
$DB_PORT = if ($envVars["DB_PORT"]) { $envVars["DB_PORT"] } else { "3306" }
$DB_USER = if ($envVars["DB_USER"]) { $envVars["DB_USER"] } else { "root" }
$DB_PASS = if ($null -ne $envVars["DB_PASS"]) { $envVars["DB_PASS"] } else { "" }
$DB_NAME = if ($envVars["DB_NAME"]) { $envVars["DB_NAME"] } else { "notun_alo" }

Write-OK "Loaded: host=$DB_HOST port=$DB_PORT user=$DB_USER db=$DB_NAME"

# ---- STEP 1: Find mysql.exe ----------------------------------

Write-Step "Locating mysql.exe..."

$mysqlPaths = @(
    "C:\xampp\mysql\bin\mysql.exe",
    "C:\xampp7\mysql\bin\mysql.exe",
    "C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe",
    "C:\Program Files\MySQL\MySQL Server 8.4\bin\mysql.exe",
    "C:\Program Files (x86)\MySQL\MySQL Server 8.0\bin\mysql.exe",
    "C:\laragon\bin\mysql\mysql-8.0\bin\mysql.exe",
    "C:\wamp64\bin\mysql\mysql8.0.31\bin\mysql.exe"
)

$mysqlExe = $null
foreach ($path in $mysqlPaths) {
    if (Test-Path $path) { $mysqlExe = $path; break }
}

if (-not $mysqlExe) {
    try {
        $found = (Get-Command mysql -ErrorAction Stop).Source
        if ($found) { $mysqlExe = $found }
    } catch {}
}

if (-not $mysqlExe) {
    Write-Fail "mysql.exe not found. Please install XAMPP or MySQL and add it to PATH."
    Write-Host "  XAMPP download: https://www.apachefriends.org/" -ForegroundColor White
    exit 1
}

Write-OK "Found: $mysqlExe"

# ---- Build mysql CLI arg array -------------------------------

$mysqlArgs = @("-h", $DB_HOST, "-P", $DB_PORT, "-u", $DB_USER)
if ($DB_PASS -ne "") { $mysqlArgs += @("-p$DB_PASS") }

function Invoke-MySQL {
    param([string]$query)
    & $mysqlExe @mysqlArgs -e $query 2>&1
}

function Import-SQLFile {
    param([string]$sqlFile, [string]$dbName = $DB_NAME)
    $allArgs = $mysqlArgs + @($dbName)
    Get-Content $sqlFile -Raw | & $mysqlExe @allArgs 2>&1
}

# ---- STEP 2: Test connection ---------------------------------

Write-Step "Testing MySQL connection..."

$result = & $mysqlExe @mysqlArgs -e "SELECT 1;" 2>&1
if ($LASTEXITCODE -ne 0) {
    Write-Fail "Cannot connect to MySQL at ${DB_HOST}:${DB_PORT} as ${DB_USER}."
    Write-Fail "Make sure XAMPP MySQL (or your MySQL server) is running."
    Write-Host "  Start XAMPP Control Panel >> Start MySQL." -ForegroundColor White
    exit 1
}
Write-OK "MySQL is reachable."

# ---- STEP 3: Create database if missing ----------------------

Write-Step "Ensuring database '$DB_NAME' exists..."
& $mysqlExe @mysqlArgs -e "CREATE DATABASE IF NOT EXISTS ``$DB_NAME`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" 2>&1 | Out-Null
Write-OK "Database '$DB_NAME' ready."

# ---- STEP 4: Check if tables already exist ------------------

Write-Step "Checking if schema is already imported..."

$tableCheck = & $mysqlExe @mysqlArgs $DB_NAME -e "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='$DB_NAME';" --skip-column-names 2>&1
$tableCount = [int]($tableCheck -join "" -replace '\D', '0')

if ($tableCount -eq 0) {
    # ---- STEP 5a: Fresh import --------------------------------
    Write-Step "Importing full schema (clean_merged_notun_alo.sql)..."

    $sqlFile = "$ProjectRoot\clean_merged_notun_alo.sql"
    if (-not (Test-Path $sqlFile)) {
        $sqlFile = "$ProjectRoot\database\notun_alo.sql"
    }
    if (-not (Test-Path $sqlFile)) {
        Write-Fail "SQL schema file not found! Expected: clean_merged_notun_alo.sql"
        exit 1
    }

    # Strip DEFINER and SESSION sql_require_primary_key (MySQL 8 compat)
    $sql = Get-Content $sqlFile -Raw -Encoding UTF8
    $sql = $sql -replace '(?i)\s+DEFINER\s*=\s*\S+', ''
    $sql = $sql -replace '(?im)^SET\s+SESSION\s+sql_require_primary_key\s*=[^;]+;', ''
    $tmpFile = "$env:TEMP\notunalo_import.sql"
    [System.IO.File]::WriteAllText($tmpFile, $sql, [System.Text.Encoding]::UTF8)

    $allArgs = $mysqlArgs + @($DB_NAME)
    Get-Content $tmpFile -Raw -Encoding UTF8 | & $mysqlExe @allArgs 2>&1 | Out-Null

    if ($LASTEXITCODE -eq 0) {
        Write-OK "Schema imported successfully."
        Remove-Item $tmpFile -ErrorAction SilentlyContinue
    } else {
        Write-Warn "Schema import had warnings (may be OK if tables were partially created)."
        Remove-Item $tmpFile -ErrorAction SilentlyContinue
    }
} else {
    Write-OK "$tableCount table(s) already exist -- skipping fresh import."
}

# ---- STEP 5b: Run migrations ---------------------------------

Write-Step "Running migrations_ai.sql (AI assignment tables)..."
Import-SQLFile "$ProjectRoot\migrations_ai.sql" | Out-Null
if ($LASTEXITCODE -eq 0) {
    Write-OK "migrations_ai.sql applied."
} else {
    Write-Warn "migrations_ai.sql: some statements may have been skipped (safe if already applied)."
}

Write-Step "Running add_category.sql (products category column)..."
Import-SQLFile "$ProjectRoot\add_category.sql" | Out-Null
if ($LASTEXITCODE -eq 0) {
    Write-OK "add_category.sql applied."
} else {
    Write-Warn "add_category.sql: column may already exist (safe)."
}

Write-Step "Running alter_pickups_category_to_varchar.sql (category migration)..."
Import-SQLFile "$ProjectRoot\database\alter_pickups_category_to_varchar.sql" | Out-Null
if ($LASTEXITCODE -eq 0) {
    Write-OK "alter_pickups_category_to_varchar.sql applied."
} else {
    Write-Warn "alter_pickups_category_to_varchar.sql: check output above."
}

Write-Step "Running patch_missing_tables.sql (emission_factors + views)..."
Import-SQLFile "$ProjectRoot\database\patch_missing_tables.sql" | Out-Null
if ($LASTEXITCODE -eq 0) { Write-OK "patch_missing_tables.sql applied." } else { Write-Warn "patch_missing_tables.sql: check output above." }

Write-Step "Running emission_factors.sql (upgraded emission data)..."
Import-SQLFile "$ProjectRoot\database\emission_factors.sql" | Out-Null
if ($LASTEXITCODE -eq 0) { Write-OK "emission_factors.sql applied." } else { Write-Warn "emission_factors.sql: check output above." }

Write-Step "Running seed_active_platform.sql (200 users, 500+ pickups, realistic activity)..."
Import-SQLFile "$ProjectRoot\database\seed_active_platform.sql" | Out-Null
if ($LASTEXITCODE -eq 0) { Write-OK "seed_active_platform.sql applied." } else { Write-Warn "seed_active_platform.sql: may have partial conflicts (safe)." }

# ---- STEP 6: Verify key tables --------------------------------

Write-Step "Verifying core tables..."

$tables = @("users","pickups","products","rewards","emission_factors","orders","notifications")
$allOk  = $true
foreach ($tbl in $tables) {
    $check = & $mysqlExe @mysqlArgs $DB_NAME -e "SELECT 1 FROM ``$tbl`` LIMIT 1;" --skip-column-names 2>&1
    if ($LASTEXITCODE -eq 0) {
        Write-OK "Table '$tbl' OK"
    } else {
        Write-Fail "Table '$tbl' missing or inaccessible."
        $allOk = $false
    }
}

# ---- STEP 7: Verify pickups.category is VARCHAR --------------

Write-Step "Verifying pickups.category column type..."

$colType = & $mysqlExe @mysqlArgs $DB_NAME `
    -e "SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='$DB_NAME' AND TABLE_NAME='pickups' AND COLUMN_NAME='category';" `
    --skip-column-names 2>&1
$colType = ($colType | Select-Object -Last 1).Trim()

if ($colType -match "^varchar") {
    Write-OK "pickups.category = $colType  [CORRECT]"
} elseif ($colType -match "^enum") {
    Write-Warn "pickups.category is still $colType -- migration may need re-run."
    $allOk = $false
} else {
    Write-Warn "pickups.category type: '$colType'"
}

# ---- STEP 8: XAMPP htdocs junction ---------------------------

Write-Step "Checking XAMPP htdocs link..."

$htdocsTarget = "C:\xampp\htdocs\notun-alo-main"
if (Test-Path "C:\xampp\htdocs") {
    if (-not (Test-Path $htdocsTarget)) {
        try {
            New-Item -ItemType Junction -Path $htdocsTarget -Target $ProjectRoot -ErrorAction Stop | Out-Null
            Write-OK "Created junction: C:\xampp\htdocs\notun-alo-main"
        } catch {
            Write-Warn "Could not create junction. Run as Administrator or copy the folder manually."
        }
    } else {
        Write-OK "htdocs junction already exists."
    }
} else {
    Write-Warn "XAMPP htdocs not found at C:\xampp\htdocs -- skipping junction."
    Write-Warn "Point your web server document root to: $ProjectRoot"
}

# ---- Final Summary -------------------------------------------

Write-Host ""
Write-Host "=========================================" -ForegroundColor Cyan
if ($allOk) {
    Write-Host "  [DONE] Setup complete!                 " -ForegroundColor Green
} else {
    Write-Host "  [WARN] Setup finished with warnings     " -ForegroundColor DarkYellow
}
Write-Host "=========================================" -ForegroundColor Cyan
Write-Host ""
Write-Host "  Next steps:" -ForegroundColor White
Write-Host "  1. Start XAMPP >> Start Apache + MySQL" -ForegroundColor White
Write-Host "  2. Open:  http://localhost/notun-alo-main/" -ForegroundColor Cyan
Write-Host "  3. Login: admin1@gmail.com  /  password" -ForegroundColor White
Write-Host "     or:    user@notunalo.com /  password" -ForegroundColor White
Write-Host ""
Write-Host "  Optional -- Enable AI Chatbot (Gemini):" -ForegroundColor White
Write-Host "  * Add GEMINI_API_KEY to .env" -ForegroundColor White
Write-Host ""
Write-Host "  Optional -- Docker (no XAMPP needed):" -ForegroundColor White
Write-Host "  * docker compose up -d" -ForegroundColor White
Write-Host "  * Open: http://localhost:8080/" -ForegroundColor Cyan
Write-Host ""
