#!/usr/bin/env python3

import argparse
import os
import shutil
import subprocess
import tempfile
from pathlib import Path
from datetime import datetime

parser = argparse.ArgumentParser()
parser.add_argument("--apply", action="store_true")
args = parser.parse_args()

root = Path(
    os.environ.get("FSPBX_DIR", "/var/www/fspbx")
)

provider = root / "app/Providers/AppServiceProvider.php"

expected = (
    Path(__file__).resolve().parent.parent /
    "manifest/fspbx-base-commit.txt"
).read_text().strip()

current = subprocess.check_output(
    ["git", "-C", str(root), "rev-parse", "HEAD"],
    text=True
).strip()

if current != expected:
    raise SystemExit("Unsupported FSPBX version.")

content = provider.read_text()

marker = "// FSPBX_WALLPAPER_MENU_V1"

anchor = "        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);"

block = """        // FSPBX_WALLPAPER_MENU_V1
        $this->app->make(\\App\\Support\\ModuleMenuItems::class)
            ->addToAdvanced(
                'Wallpaper Manager',
                '/wallpaper-manager',
                'domain_all'
            );
        // FSPBX_WALLPAPER_MENU_V1_END

"""

if marker in content:
    print("Wallpaper Manager menu already installed.")
    raise SystemExit(0)

if content.count(anchor) != 1:
    raise SystemExit(
        "Expected provider anchor not found exactly once."
    )

updated = content.replace(
    anchor,
    block + anchor,
    1
)

print("FSPBX compatibility: PASSED")
print("Service provider anchor: PASSED")
print("Menu: Advanced > Wallpaper Manager")
print("Permission: domain_all")

with tempfile.NamedTemporaryFile(
    mode="w", suffix=".php", delete=False
) as temporary:
    temporary.write(updated)
    testfile = temporary.name

try:
    subprocess.run(
        ["php", "-l", testfile],
        check=True
    )
finally:
    os.unlink(testfile)

if not args.apply:
    print("DRY RUN COMPLETE")
    print("No changes made.")
    raise SystemExit(0)

if os.geteuid() != 0:
    raise SystemExit("Run as root.")

backup = (
    Path("/var/backups/fspbx-wallpaper") /
    ("menu-" + datetime.now().strftime("%Y%m%d-%H%M%S-%f"))
)

backup.mkdir(parents=True, mode=0o700)

shutil.copy2(provider, backup / provider.name)

try:
    provider.write_text(updated)

    subprocess.run(
        ["php", "-l", str(provider)],
        check=True
    )
except BaseException:
    shutil.copy2(backup / provider.name, provider)
    raise

print("MENU INSTALLATION COMPLETE")
print("Backup:", backup)
