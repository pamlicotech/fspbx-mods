#!/usr/bin/env python3

from pathlib import Path
import subprocess
import tempfile

root = Path(__file__).resolve().parent.parent

controller = root / (
    "app/Http/Controllers/DeviceWallpaperController.php"
)

vue = root / (
    "resources/js/Pages/components/DeviceWallpaper.vue"
)

php = controller.read_text()
js = vue.read_text()

def replace_once(content, old, new):
    if content.count(old) != 1:
        raise SystemExit("Missing or duplicate anchor:\n" + old)
    return content.replace(old, new, 1)

php = replace_once(
    php,
    """        return $this->show(
            $request,
            $deviceUuid
        );""",
    r"""        // FSPBX_WALLPAPER_AUTO_SYNC_V1
        // The assignment has already been committed.
        try {
            $sync = app(
                \App\Services\Wallpaper\WallpaperSyncService::class
            )->synchronize(
                $deviceUuid,
                (string) $device->domain_uuid
            );
        } catch (\Throwable $e) {
            report($e);

            $sync = [
                'status' => 'failed',
                'queued' => 0,
            ];
        }

        $result = $this->show(
            $request,
            $deviceUuid
        )->getData(true);

        $result['sync'] = $sync;

        return response()->json($result);
        // FSPBX_WALLPAPER_AUTO_SYNC_V1_END"""
)

js = replace_once(
    js,
    """        status.value =
            'Wallpaper assignment saved. ' +
            'Automatic provisioning is not enabled.'""",
    """        const syncMessages = {
            queued: 'Synchronization queued.',
            not_registered: 'No matching telephone registration found. The wallpaper will be available at the next provisioning request.',
            no_line: 'No telephone line is configured.',
            ambiguous: 'Multiple registrations found. Automatic synchronization was skipped to avoid affecting another telephone.',
            unsupported: 'Synchronization is not supported for this registration.',
            failed: 'Synchronization failed. The wallpaper assignment remains saved.',
        }

        status.value =
            'Wallpaper assignment saved. ' +
            (syncMessages[response.data.sync?.status] ||
             'Synchronization status unavailable.')"""
)

js = replace_once(
    js,
    """                Saving a wallpaper does not restart the phone
                or modify its other configuration settings.""",
    """                Saving a wallpaper requests automatic
                synchronization without requesting a reboot.
                The telephone applies the wallpaper when
                it completes provisioning."""
)

with tempfile.NamedTemporaryFile(
    mode="w", suffix=".php"
) as temp:
    temp.write(php)
    temp.flush()
    subprocess.run(
        ["php", "-l", temp.name],
        check=True
    )

controller.write_text(php)
vue.write_text(js)

print("AUTO-SYNC PATCH PREPARED")
print("Production files unchanged.")
