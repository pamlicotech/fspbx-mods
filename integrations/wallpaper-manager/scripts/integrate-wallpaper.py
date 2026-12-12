#!/usr/bin/env python3

import argparse
import os
import subprocess
import tempfile
from pathlib import Path

parser = argparse.ArgumentParser()
parser.add_argument("--apply", action="store_true")
parser.add_argument("--module", choices=("wallpaper", "firmware", "both"), default="both")
args = parser.parse_args()

pkg = Path(__file__).resolve().parent.parent
root = Path(os.environ.get("FSPBX_DIR", "/var/www/fspbx"))

expected = (pkg / "manifest/fspbx-base-commit.txt").read_text().strip()

current = subprocess.check_output(
    ["git", "-C", str(root), "rev-parse", "HEAD"],
    text=True
).strip()

if current != expected:
    raise SystemExit("Unsupported FSPBX version.")

if args.apply and os.geteuid() != 0:
    raise SystemExit("Run as root.")

changes = {}

def insert_once(content, anchor, block):
    if content.count(anchor) != 1:
        raise SystemExit(
            "Missing or duplicate anchor:\n" + anchor
        )
    return content.replace(anchor, block + anchor, 1)

def extract_block(source, start, end):
    if source.count(start) != 1 or source.count(end) != 1:
        raise SystemExit("Invalid packaged integration markers.")

    begin = source.rfind("\n", 0, source.index(start)) + 1
    finish = source.index(end) + len(end)

    return source[begin:finish] + "\n\n"

# Provisioning controller

relative = Path(
    "app/Http/Controllers/ProvisioningController.php"
)

target = root / relative
source = (pkg / relative).read_text()
content = target.read_text()

for module, marker, label in [
    ("wallpaper", "// FSPBX_WALLPAPER_MANAGER_PROVISION_V1", "Wallpaper provisioning"),
    ("firmware", "// FSPBX_FIRMWARE_MANAGER_PROVISION_V1", "Firmware provisioning"),
]:
    if args.module not in ("both", module):
        continue

    endmarker = marker + "_END"
    block = extract_block(source, marker + "\n", endmarker)

    if marker + "\n" not in content:
        content = insert_once(
            content,
            "            $body = Blade::render($tpl->content, $vars);",
            block
        )
        changes[target] = content
        print(f"{label}: READY")
    elif block.rstrip() in content:
        print(f"{label}: ALREADY INSTALLED")
    else:
        raise SystemExit(f"Existing {label.lower()} patch differs.")

if args.module != "firmware":
    # Device configuration form

    relative = Path(
        "resources/js/Pages/components/forms/UpdateDeviceForm.vue"
    )

    target = root / relative
    source = (pkg / relative).read_text()
    content = target.read_text()
    original = content

    marker = "<!-- FSPBX_WALLPAPER_DEVICE_TAB -->"

    start = source.rfind("\n", 0, source.index(marker)) + 1
    finish = source.index("/>", start) + 2
    tab = source[start:finish] + "\n"

    anchor = next(
        line for line in content.splitlines(keepends=True)
        if '<FormTab name="advanced"' in line
    )

    if marker not in content:
        content = insert_once(content, anchor, tab)
    elif tab.strip() not in content:
        raise SystemExit("Existing wallpaper tab differs.")

    start = source.index('<StaticElement name="wallpaper_panel">')
    start = source.rfind("\n", 0, start) + 1

    finish = source.index("</StaticElement>", start)
    finish += len("</StaticElement>")

    panel = source[start:finish] + "\n\n"

    anchor = next(
        line for line in content.splitlines(keepends=True)
        if '<StaticElement name="h4"' in line
    )

    if '<StaticElement name="wallpaper_panel">' not in content:
        content = insert_once(content, anchor, panel)
    elif panel.strip() not in content:
        raise SystemExit("Existing wallpaper panel differs.")

    import_line = "import DeviceWallpaper from '../DeviceWallpaper.vue'"

    if import_line not in content:
        content = insert_once(
            content,
            "<script setup>\n",
            ""
        )
        content = content.replace(
            "<script setup>\n",
            "<script setup>\n" + import_line + "\n\n",
            1
        )

    if content != original:
        changes[target] = content
        print("Device wallpaper integration: READY")
    else:
        print("Device wallpaper integration: ALREADY INSTALLED")

# Validate all prepared PHP files before writing.

for target, content in changes.items():
    if target.suffix == ".php":
        with tempfile.NamedTemporaryFile(
            mode="w", suffix=".php"
        ) as temp:
            temp.write(content)
            temp.flush()
            subprocess.run(
                ["php", "-l", temp.name],
                check=True
            )

if not args.apply:
    print("DRY RUN COMPLETE")
    print("No production files changed.")
    raise SystemExit(0)

# Applying requires an existing installer backup directory.

backup_env = os.environ.get("WALLPAPER_BACKUP")

if not backup_env:
    raise SystemExit("WALLPAPER_BACKUP must be set.")

backup = Path(backup_env)

if not backup.is_dir():
    raise SystemExit("Installer backup directory missing.")

import shutil

for target, content in changes.items():
    relative = target.relative_to(root)
    saved = backup / relative

    saved.parent.mkdir(parents=True, exist_ok=True)

    if not saved.exists():
        shutil.copy2(target, saved)

    temporary = target.with_name(target.name + ".wallpaper-new")

    shutil.copy2(target, temporary)
    temporary.write_text(content)

    os.replace(temporary, target)

    print("Integrated:", relative)

print("WALLPAPER SOURCE INTEGRATION COMPLETE")
