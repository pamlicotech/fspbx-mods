#!/usr/bin/env python3

from pathlib import Path
import subprocess

root = Path(__file__).resolve().parent.parent

controller = root / (
    "app/Http/Controllers/"
    "WallpaperManagerController.php"
)

vue = root / (
    "resources/js/Pages/WallpaperManager.vue"
)

content = controller.read_text()

marker = "// FSPBX_WALLPAPER_NATIVE_UI_V1"

if marker not in content:

    anchor = "        return view('wallpaper-manager.index', ["

    if content.count(anchor) != 1:
        raise SystemExit(
            "Controller anchor not found exactly once."
        )

    block = """        // FSPBX_WALLPAPER_NATIVE_UI_V1
        if ($request->boolean('native')) {
            $service = $this->service();
            $baseUrl = config('app.url');

            $variantMap = $variants->keyBy(
                fn ($v) => $v->width . 'x' . $v->height
            );

            $nativeSizes = [];

            foreach ($sizes as $key => $size) {
                $variant = $variantMap->get($key);
                $path = $variant?->activePath();

                $nativeSizes[] = [
                    'key' => $key,
                    'width' => $size['width'],
                    'height' => $size['height'],
                    'quantity' => $size['quantity'],
                    'custom_enabled' =>
                        (bool) $variant?->custom_enabled,
                    'has_custom' =>
                        !empty($variant?->custom_path),
                    'url' => $path
                        ? $service->publicUrl($path, $baseUrl)
                        : null,
                ];
            }

            return \\Inertia\\Inertia::render(
                'WallpaperManager',
                [
                    'scope' => $scope,
                    'domainName' => $domain === null
                        ? 'Global Wallpapers'
                        : session('domain_name'),
                    'libraries' => $libraries,
                    'library' => $library,
                    'inventory' => $inventory,
                    'sizes' => $nativeSizes,
                    'masterUrl' => $library?->master_path
                        ? $service->publicUrl(
                            $library->master_path,
                            $baseUrl
                        )
                        : null,
                    'indexUrl' => route(
                        'wallpaper-manager.index'
                    ),
                    'actionUrl' => route(
                        'wallpaper-manager.action',
                        ['native' => 1]
                    ),
                    'status' => session('status'),
                ]
            );
        }
        // FSPBX_WALLPAPER_NATIVE_UI_V1_END

"""

    content = content.replace(
        anchor,
        block + anchor,
        1
    )

    # Preserve the native interface across form submissions.
    import re

    pattern = (
        r"('library'\s*=>\s*"
        r"\$library->library_uuid,)"
        r"(\s*\]\s*\)\s*->with\('status',)"
    )

    content, count = re.subn(
        pattern,
        lambda m: (
            m.group(1)
            + "\n                'native' => "
              "$request->boolean('native') ? 1 : null,"
            + m.group(2)
        ),
        content
    )

    if count != 2:
        raise SystemExit(
            f"Expected 2 redirect anchors; found {count}."
        )

    controller.write_text(content)

    print("INERTIA CONTROLLER INTEGRATION: COMPLETE")

else:
    print("INERTIA CONTROLLER ALREADY UPDATED")

subprocess.run(
    ["php", "-l", str(controller)],
    check=True
)

# Keep form values synchronized with the selected library.
content = vue.read_text()

if "// FSPBX_WALLPAPER_FORM_SYNC" not in content:

    old = "import { ref, computed } from 'vue'"
    new = "import { ref, computed, watch } from 'vue'"

    if content.count(old) != 1:
        raise SystemExit("Vue import anchor not found.")

    content = content.replace(old, new, 1)

    anchor = "const requiredSizes = computed(() =>"

    block = """// FSPBX_WALLPAPER_FORM_SYNC
watch(
    () => [
        props.scope,
        props.library?.library_uuid,
        props.library?.resize_mode
    ],
    () => {
        selectedLibrary.value =
            props.library?.library_uuid || ''

        newLibrary.scope = props.scope
        masterForm.scope = props.scope
        masterForm.library =
            props.library?.library_uuid || null

        masterForm.image = null
        mode.value =
            props.library?.resize_mode || 'fit'
    }
)

"""

    if content.count(anchor) != 1:
        raise SystemExit("Vue form anchor not found.")

    content = content.replace(
        anchor,
        block + anchor,
        1
    )

    vue.write_text(content)

    print("VUE FORM SYNCHRONIZATION: COMPLETE")

else:
    print("VUE FORM SYNCHRONIZATION ALREADY UPDATED")

print("NATIVE UI PREPARATION COMPLETE")
