#!/usr/bin/env python3

from pathlib import Path
import subprocess
import tempfile

root = Path(__file__).resolve().parent.parent

controller = root / (
    "app/Http/Controllers/WallpaperManagerController.php"
)

source = controller.read_text()

def replace_once(content, old, new):
    if content.count(old) != 1:
        raise SystemExit("Missing or duplicate anchor:\n" + old)
    return content.replace(old, new, 1)

source = replace_once(
    source,
    "use App\\Services\\Wallpaper\\WallpaperService;",
    """use App\\Services\\Wallpaper\\WallpaperService;
use App\\Services\\Wallpaper\\WallpaperDefaultService;"""
)

source = replace_once(
    source,
    "                    'inventory' => $inventory,",
    """                    'inventory' => $inventory,
                    'defaultSettings' => app(
                        WallpaperDefaultService::class
                    )->getDefault($domain),
                    'globalDefault' => app(
                        WallpaperDefaultService::class
                    )->getDefault(null),"""
)

source = replace_once(
    source,
    "restore,resize_mode,delete_size'",
    "restore,resize_mode,delete_size,set_default'"
)

source = replace_once(
    source,
    "        if ($data['action'] === 'create') {",
    r"""        // FSPBX_WALLPAPER_DEFAULT_SETTINGS_V1
        if ($data['action'] === 'set_default') {
            $input = $request->validate([
                'default_mode' =>
                    $domain === null
                        ? 'required|in:library,unmanaged'
                        : 'required|in:inherit,library,unmanaged',

                'default_library_uuid' =>
                    'nullable|required_if:default_mode,library|uuid',
            ]);

            try {
                $uuid = null;

                if ($input['default_mode'] === 'library') {
                    $selected = $this->libraries($domain)
                        ->whereKey($input['default_library_uuid'])
                        ->firstOrFail();

                    abort_unless(
                        $selected->master_path,
                        422,
                        'The selected library requires a master image.'
                    );

                    $this->service()->generateRequired(
                        $selected,
                        $this->inventory($domain)
                    );

                    $uuid = $selected->library_uuid;
                }

                app(
                    WallpaperDefaultService::class
                )->setDefault(
                    $domain,
                    $input['default_mode'],
                    $uuid
                );

            } catch (\Throwable $e) {
                report($e);

                return back()->withErrors([
                    'wallpaper' =>
                        'Unable to save default wallpaper. Verify the selected library and image files.',
                ]);
            }

            return redirect()->route(
                'wallpaper-manager.index',
                [
                    'scope' => $scope,
                    'library' => $data['library'] ?? null,
                    'native' => 1,
                ]
            )->with(
                'status',
                'Default wallpaper saved. No synchronization requests were sent.'
            );
        }
        // FSPBX_WALLPAPER_DEFAULT_SETTINGS_V1_END

        if ($data['action'] === 'create') {"""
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

controller.write_text(source)

print("DEFAULT SETTINGS CONTROLLER PREPARED")
