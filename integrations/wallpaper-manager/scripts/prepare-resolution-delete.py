#!/usr/bin/env python3

from pathlib import Path
import subprocess

root = Path(__file__).resolve().parent.parent

service = root / "app/Services/Wallpaper/WallpaperService.php"

controller = root / (
    "app/Http/Controllers/WallpaperManagerController.php"
)

vue = root / "resources/js/Pages/WallpaperManager.vue"

def replace(content, old, new):
    if content.count(old) != 1:
        raise SystemExit(
            f"Expected exactly one anchor: {old[:100]}"
        )
    return content.replace(old, new, 1)

s = service.read_text()
c = controller.read_text()
v = vue.read_text()

if "public function deleteSize(" in s:
    raise SystemExit("Deletion already installed in source.")

s = replace(
    s,
    "    public function generateRequired(",
    """    public function deleteSize(
        WallpaperLibrary $library,
        int $width,
        int $height
    ): bool {
        $this->validateSize($width, $height);

        return DB::transaction(function () use (
            $library, $width, $height
        ) {
            $library = $this->lockLibrary($library);

            $variant = $library->variants()
                ->where('width', $width)
                ->where('height', $height)
                ->first();

            if (!$variant) {
                return false;
            }

            // Preserve versioned files and existing public URLs.
            return (bool) $variant->delete();
        });
    }

    public function generateRequired("""
)

c = replace(
    c,
    "generate_all,custom,revert,restore,resize_mode'",
    "generate_all,custom,revert,restore,resize_mode,delete_size'"
)

c = replace(
    c,
    "['generate', 'custom', 'revert', 'restore'],",
    "['generate', 'custom', 'revert', 'restore', 'delete_size'],"
)

c = replace(
    c,
    "                    'quantity' => $size['quantity'],",
    """                    'quantity' => $size['quantity'],
                    'has_variant' => $variant !== null,"""
)

c = replace(
    c,
    "                case 'resize_mode':",
    """                case 'delete_size':
                    $inventory = $this->inventory($domain);
                    $key = $width . 'x' . $height;

                    $quantity = (int) (
                        $inventory['resolutions'][$key]['quantity']
                        ?? 0
                    );

                    if ($quantity > 0 &&
                        !$request->boolean('confirm_in_use')) {
                        throw \\\\Illuminate\\\\Validation\\\\ValidationException::withMessages([
                            'wallpaper' =>
                                "This resolution is required by {$quantity} configured phones. Confirm deletion first.",
                        ]);
                    }

                    $deleted = $service->deleteSize(
                        $library, $width, $height
                    );

                    $message = $deleted
                        ? 'Resolution deleted. Existing image URLs preserved.'
                        : 'Resolution does not exist.';

                    break;

                case 'resize_mode':""".replace(
                    chr(92)*2, chr(92)
                )
)

v = replace(
    v,
    "function uploadCustom(size, event) {",
    """function deleteResolution(size) {
    const message = size.quantity > 0
        ? `Delete ${size.width} x ${size.height}? `
          + `This resolution is required by `
          + `${size.quantity} configured phone(s). `
          + `You may need to regenerate it later.`
        : `Delete unused ${size.width} x ${size.height} resolution?`

    if (!window.confirm(message)) return

    action('delete_size', {
        width: size.width,
        height: size.height,
        confirm_in_use: size.quantity > 0 ? 1 : 0,
    })
}

function uploadCustom(size, event) {"""
)

v = replace(
    v,
    """                            Restore Custom
                        </button>""",
    """                            Restore Custom
                        </button>

                        <button
                            v-if="size.has_variant"
                            class="wm-button wm-danger"
                            :disabled="busy"
                            @click="deleteResolution(size)">
                            Delete
                        </button>"""
)

v = replace(
    v,
    ".wm-primary {",
    """.wm-danger {
    color: #b91c1c;
    border-color: #fecaca;
}
.wm-danger:hover {
    background: #fef2f2;
}
.wm-primary {"""
)

# Validate PHP before replacing development files.
import tempfile

for content in [s, c]:
    with tempfile.NamedTemporaryFile(
        mode="w", suffix=".php"
    ) as f:
        f.write(content)
        f.flush()
        subprocess.run(["php", "-l", f.name], check=True)

service.write_text(s)
controller.write_text(c)
vue.write_text(v)

print("RESOLUTION DELETE PREPARATION: PASSED")
