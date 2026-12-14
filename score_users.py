"""Compatibility entry point for the shared activity-based churn policy.

Set PHP_BINARY if PHP is not on PATH. Database configuration comes from .env
through the existing PHP config. The retired model cannot overwrite these rules.
"""
import os
from pathlib import Path
import shutil
import subprocess


def main():
    php = os.environ.get("PHP_BINARY") or shutil.which("php")
    if not php and Path("C:/xampp/php/php.exe").is_file():
        php = "C:/xampp/php/php.exe"
    if not php:
        raise SystemExit("PHP was not found. Set PHP_BINARY to your PHP executable.")
    script = Path(__file__).resolve().parent / "database" / "refresh_churn_scores.php"
    raise SystemExit(subprocess.run([php, str(script)], check=False).returncode)


if __name__ == "__main__":
    main()