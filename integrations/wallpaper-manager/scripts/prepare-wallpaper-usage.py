#!/usr/bin/env python3

from pathlib import Path
import subprocess
import tempfile

root = Path(__file__).resolve().parent.parent

controller = root / "app/Http/Controllers/WallpaperManagerController.php"
vue = root / "resources/js/Pages/WallpaperManager.vue"

php = controller.read_text()
js = vue.read_text()

def replace_once(source, old, new):
    if source.count(old) != 1:
        raise SystemExit("Missing or duplicate anchor:\n" + old)
    return source.replace(old, new, 1)

php = replace_once(
    php,
    "use App\\Services\\Wallpaper\\WallpaperDefaultService;",
    """use App\\Services\\Wallpaper\\WallpaperDefaultService;
use App\\Services\\Wallpaper\\WallpaperUsageService;"""
)

php = replace_once(
    php,
    """        $inventory = $this->inventory($domain);

        $variants = $library""",
    """        $inventory = $this->inventory($domain);

        // FSPBX_WALLPAPER_USAGE_V1
        $usage = $library
            ? app(WallpaperUsageService::class)->summarize($library)
            : null;

        $variants = $library"""
)

php = replace_once(
    php,
    "                    'quantity' => $size['quantity'],",
    """                    'quantity' => $size['quantity'],
                    'assigned_quantity' =>
                        $usage['resolutions'][$key]['quantity'] ?? 0,"""
)

php = replace_once(
    php,
    """                    'inventory' => $inventory,
                    'defaultSettings'""",
    """                    'inventory' => $inventory,
                    'usage' => $usage,
                    'defaultSettings'"""
)

start = php.index("                case 'delete_size':")
end = php.index(
    "                    $deleted = $service->deleteSize(",
    start
)

php = php[:start] + """                case 'delete_size':
                    $usage = app(
                        WallpaperUsageService::class
                    )->summarize($library);

                    $key = $width . 'x' . $height;

                    $quantity = (int) (
                        $usage['resolutions'][$key]['quantity']
                        ?? 0
                    );

                    if ($quantity > 0) {
                        throw \\Illuminate\\Validation\\ValidationException::withMessages([
                            'wallpaper' =>
                                "Cannot delete this resolution. It is assigned to {$quantity} configured phones.",
                        ]);
                    }

""" + php[end:]

js = replace_once(
    js,
    "    inventory: Object,",
    """    inventory: Object,
    usage: Object,"""
)

start = js.index("function deleteResolution(size) {")
end = js.index("function uploadCustom(size, event)", start)

js = js[:start] + """function deleteResolution(size) {
    if (size.assigned_quantity > 0) {
        window.alert(
            'This resolution is assigned to configured phones.'
        )
        return
    }

    if (!window.confirm(
        `Delete unused ${size.width} x ${size.height} resolution?`
    )) return

    action('delete_size', {
        width: size.width,
        height: size.height,
    })
}

""" + js[end:]

js = replace_once(
    js,
    """        <section v-if="activeTab === 'library' && library"
""",
    """        <!-- FSPBX_WALLPAPER_USAGE_V1 -->
        <section v-if="library && usage && (
                     activeTab === 'library' ||
                     activeTab === 'resolutions'
                 )"
                 class="wm-panel space-y-3">

            <h2 class="text-lg font-semibold">
                Wallpaper Usage — {{ library.name }}
            </h2>

            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">

                <div>
                    <p class="text-sm text-gray-500">
                        Assigned Phones
                    </p>
                    <p class="text-2xl font-semibold text-green-700">
                        {{ usage.assigned }}
                    </p>
                </div>

                <div>
                    <p class="text-sm text-gray-500">
                        Global Inheritance
                    </p>
                    <p class="text-2xl font-semibold">
                        {{ usage.global }}
                    </p>
                </div>

                <div>
                    <p class="text-sm text-gray-500">
                        Customer Inheritance
                    </p>
                    <p class="text-2xl font-semibold">
                        {{ usage.customer }}
                    </p>
                </div>

                <div>
                    <p class="text-sm text-gray-500">
                        Individual Assignments
                    </p>
                    <p class="text-2xl font-semibold">
                        {{ usage.device }}
                    </p>
                </div>

            </div>

            <p v-if="usage.unknown"
               class="text-sm text-amber-700">
                {{ usage.unknown }} additional assigned devices
                require model identification.
            </p>

            <p v-if="usage.no_display"
               class="text-sm text-gray-500">
                {{ usage.no_display }} assigned devices
                have no supported display.
            </p>

            <p class="text-xs text-gray-500">
                Counts reflect configured assignments,
                including offline phones, not confirmed
                wallpaper downloads.
            </p>

        </section>
        <!-- FSPBX_WALLPAPER_USAGE_V1_END -->

        <section v-if="activeTab === 'library' && library"
"""
)

js = replace_once(
    js,
    """                    <p class="text-sm text-gray-500">
                        {{ size.quantity }} configured phones
                    </p>""",
    """                    <div class="grid grid-cols-2 gap-2 text-sm">
                        <div>
                            <p class="text-gray-500">
                                Compatible Phones
                            </p>
                            <p class="font-semibold">
                                {{ size.quantity }}
                            </p>
                        </div>
                        <div>
                            <p class="text-gray-500">
                                Assigned Phones
                            </p>
                            <p class="font-semibold text-green-700">
                                {{ size.assigned_quantity }}
                            </p>
                        </div>
                    </div>"""
)

js = replace_once(
    js,
    """                            :disabled="busy"
                            @click="deleteResolution(size)">""",
    """                            :disabled="busy || size.assigned_quantity > 0"
                            :title="size.assigned_quantity > 0
                                ? 'Resolution is assigned to phones'
                                : 'Delete unused resolution'"
                            @click="deleteResolution(size)">"""
)

with tempfile.NamedTemporaryFile(
    mode="w", suffix=".php"
) as temp:
    temp.write(php)
    temp.flush()
    subprocess.run(["php", "-l", temp.name], check=True)

controller.write_text(php)
vue.write_text(js)

print("WALLPAPER USAGE UI PATCH PREPARED")
print("Production controller and frontend unchanged.")
