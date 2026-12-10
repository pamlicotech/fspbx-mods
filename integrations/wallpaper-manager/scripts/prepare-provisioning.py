#!/usr/bin/env python3

from pathlib import Path
import subprocess
import tempfile

root = Path(__file__).resolve().parent.parent

relative = Path(
    "app/Http/Controllers/ProvisioningController.php"
)

source = Path("/var/www/fspbx") / relative

target = root / relative

content = source.read_text()

marker = "// FSPBX_WALLPAPER_MANAGER_PROVISION_V1"

if marker in content:
    raise SystemExit("Live controller already patched.")

anchor = "            $body = Blade::render($tpl->content, $vars);"

if content.count(anchor) != 1:
    raise SystemExit("Provisioning render anchor not unique.")

block = r"""            // FSPBX_WALLPAPER_MANAGER_PROVISION_V1
            try {
                if (in_array(
                    $vars['flavor'] ?? '',
                    ['mac.cfg', 'mac.xml'],
                    true
                )) {
                    $vars['settings'] = app(
                        \App\Services\Wallpaper\ProvisioningWallpaperResolver::class
                    )->resolve(
                        $device,
                        $tpl,
                        $vars['settings'] ?? []
                    );
                }
            } catch (\Throwable $e) {
                // Wallpaper failures must not prevent provisioning.
                report($e);
            }
            // FSPBX_WALLPAPER_MANAGER_PROVISION_V1_END

"""

content = content.replace(
    anchor,
    block + anchor,
    1
)

with tempfile.NamedTemporaryFile(
    mode="w",
    suffix=".php"
) as f:
    f.write(content)
    f.flush()
    subprocess.run(
        ["php", "-l", f.name],
        check=True
    )

target.parent.mkdir(
    parents=True,
    exist_ok=True
)

target.write_text(content)

print("PROVISIONING PATCH: PREPARED")
print("Production controller unchanged.")
