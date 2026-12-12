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
parser.add_argument("--module", choices=("wallpaper", "firmware", "both"), default="both")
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

anchor = "        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);"

updated = content

for module, title, uri in [
    ("WALLPAPER", "Wallpaper Manager", "/wallpaper-manager"),
    ("FIRMWARE", "Firmware Manager", "/firmware-manager"),
]:
    if args.module not in ("both", module.lower()):
        continue

    marker = f"// FSPBX_{module}_MENU_V1"
    if marker in updated:
        print(f"{title} menu already installed.")
        continue

    if updated.count(anchor) != 1:
        raise SystemExit("Expected provider anchor not found exactly once.")

    block = f"""        {marker}
        $this->app->make(\\App\\Support\\ModuleMenuItems::class)
            ->addToAdvanced(
                '{title}',
                '{uri}',
                'domain_all'
            );
        {marker}_END

"""
    updated = updated.replace(anchor, block + anchor, 1)
    print(f"Menu: Advanced > {title}")

if content == updated:
    raise SystemExit(0)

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
