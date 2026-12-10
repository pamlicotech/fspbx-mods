#!/usr/bin/env python3

from pathlib import Path
import subprocess
import tempfile

root = Path(__file__).resolve().parent.parent

resolver = root / (
    "app/Services/Wallpaper/ProvisioningWallpaperResolver.php"
)

source = resolver.read_text()

start_marker = """        $assignment = DB::table('wallpaper_device_assignments')"""

end_marker = """        $inventory = new InventoryService("""

if source.count(start_marker) != 1:
    raise SystemExit("Assignment anchor not found or duplicated.")

if source.count(end_marker) != 1:
    raise SystemExit("Inventory anchor not found or duplicated.")

start = source.index(start_marker)
end = source.index(end_marker, start)

replacement = r"""        // FSPBX_WALLPAPER_INHERITANCE_V1
        $effective = app(
            WallpaperDefaultService::class
        )->resolve(
            (string) $device->device_uuid,
            (string) $device->domain_uuid
        );

        $library = $effective['library'];

        if (!$library) {
            return $settings;
        }
        // FSPBX_WALLPAPER_INHERITANCE_V1_END

"""

source = source[:start] + replacement + source[end:]

source = source.replace(
    "use App\\Models\\Wallpaper\\WallpaperLibrary;\n",
    ""
)

source = source.replace(
    "use Illuminate\\Support\\Facades\\DB;\n",
    ""
)

with tempfile.NamedTemporaryFile(
    mode="w", suffix=".php"
) as temp:
    temp.write(source)
    temp.flush()

    subprocess.run(
        ["php", "-l", temp.name],
        check=True
    )

resolver.write_text(source)

print("WALLPAPER INHERITANCE PATCH PREPARED")
print("Production provisioning remains unchanged.")
