#!/usr/bin/env python3

from pathlib import Path
import subprocess
import tempfile

root = Path(__file__).resolve().parent.parent

controller = root / "app/Http/Controllers/DeviceWallpaperController.php"
vue = root / "resources/js/Pages/components/DeviceWallpaper.vue"

php = controller.read_text()
js = vue.read_text()

def replace_once(source, old, new):
    if source.count(old) != 1:
        raise SystemExit("Missing or duplicate anchor:\n" + old)
    return source.replace(old, new, 1)

php = replace_once(
    php,
    "        return response()->json([\n            'device_uuid'",
    r"""        // FSPBX_WALLPAPER_DEVICE_PREVIEW_V1
        $defaults = app(
            \App\Services\Wallpaper\WallpaperDefaultService::class
        );

        $customer = $defaults->getDefault(
            (string) $device->domain_uuid
        );

        $inherited = $customer['mode'] === 'inherit'
            ? $defaults->getDefault(null)
            : $customer;

        $inheritedLibrary = $inherited['mode'] === 'library'
            ? $libraries->firstWhere(
                'library_uuid',
                $inherited['library_uuid']
            )
            : null;

        $inheritedPreview = [
            'source' => $inheritedLibrary
                ? ($customer['mode'] === 'inherit'
                    ? 'Global default'
                    : 'Customer default')
                : 'No managed default',
            'library' => $inheritedLibrary,
        ];
        // FSPBX_WALLPAPER_DEVICE_PREVIEW_V1_END

        return response()->json([
            'inherited_preview' => $inheritedPreview,
            'device_uuid'"""
)

php = replace_once(
    php,
    "                    'ready' => (bool) $path,",
    """                    'ready' => $path &&
                        is_readable(public_path($path)),"""
)

php = replace_once(
    php,
    """                    'preview' => $path
""",
    """                    'master_preview' => $library->master_path
                        ? $service->publicUrl(
                            $library->master_path,
                            config('app.url')
                        )
                        : null,
                    'preview' => $path
"""
)

js = replace_once(
    js,
    "function applyData(result) {",
    """const inheritedPreview = computed(() =>
    data.value?.inherited_preview || null
)

function applyData(result) {"""
)

js = replace_once(
    js,
    """            <div class="flex items-center justify-between gap-3">""",
    """            <!-- FSPBX_WALLPAPER_DEVICE_PREVIEW_V1 -->
            <div v-if="mode === 'inherit'"
                 class="rounded-lg border bg-white p-4 space-y-2">

                <h4 class="text-sm font-semibold">
                    Wallpaper Preview
                </h4>

                <p class="text-xs text-gray-500">
                    {{ inheritedPreview?.source }}
                </p>

                <p v-if="inheritedPreview?.library"
                   class="text-sm font-medium">
                    {{ inheritedPreview.library.name }}
                </p>

                <img
                    v-if="inheritedPreview?.library?.ready"
                    :src="inheritedPreview.library.preview"
                    alt="Inherited telephone wallpaper"
                    class="max-h-40 max-w-full rounded border object-contain">

                <template v-else-if="inheritedPreview?.library?.master_preview">
                    <img
                        :src="inheritedPreview.library.master_preview"
                        alt="Master wallpaper"
                        class="max-h-40 max-w-full rounded border object-contain">

                    <p class="text-xs text-amber-700">
                        Master image preview only.
                        The telephone resolution is not ready.
                    </p>
                </template>

                <p v-else class="text-sm text-gray-500">
                    No managed wallpaper preview is available.
                </p>

                <p v-if="data.phone.resolution"
                   class="text-xs text-gray-500">
                    Telephone resolution:
                    {{ data.phone.resolution.join(' × ') }}
                </p>

            </div>

            <div v-if="mode === 'unmanaged'"
                 class="rounded-lg border bg-white p-3 text-sm text-gray-500">
                Wallpaper Manager will not override the existing
                telephone wallpaper configuration.
            </div>
            <!-- FSPBX_WALLPAPER_DEVICE_PREVIEW_V1_END -->

            <div class="flex items-center justify-between gap-3">"""
)

with tempfile.NamedTemporaryFile(
    mode="w", suffix=".php"
) as temp:
    temp.write(php)
    temp.flush()
    subprocess.run(["php", "-l", temp.name], check=True)

controller.write_text(php)
vue.write_text(js)

print("DEVICE WALLPAPER PREVIEW PATCH PREPARED")
print("Production files unchanged.")
