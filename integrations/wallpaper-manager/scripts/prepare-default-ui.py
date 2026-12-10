#!/usr/bin/env python3

from pathlib import Path

root = Path(__file__).resolve().parent.parent

vue = root / "resources/js/Pages/WallpaperManager.vue"

source = vue.read_text()

def replace_once(content, old, new):
    if content.count(old) != 1:
        raise SystemExit("Missing or duplicate anchor:\n" + old)
    return content.replace(old, new, 1)

source = replace_once(
    source,
    "    status: String,",
    """    status: String,
    defaultSettings: Object,
    globalDefault: Object,"""
)

source = replace_once(
    source,
    "const activeTab = ref('library')",
    """const activeTab = ref('library')

const defaultMode = ref(
    props.defaultSettings?.mode ||
    (props.scope === 'global' ? 'unmanaged' : 'inherit')
)

const defaultLibraryUuid = ref(
    props.defaultSettings?.library_uuid || ''
)

watch(
    () => [props.scope, props.defaultSettings],
    () => {
        defaultMode.value =
            props.defaultSettings?.mode ||
            (props.scope === 'global' ? 'unmanaged' : 'inherit')

        defaultLibraryUuid.value =
            props.defaultSettings?.library_uuid || ''
    }
)

const defaultLibrary = computed(() =>
    props.libraries?.find(
        item => item.library_uuid === defaultLibraryUuid.value
    )
)

function saveDefault() {
    action('set_default', {
        default_mode: defaultMode.value,
        default_library_uuid:
            defaultMode.value === 'library'
                ? defaultLibraryUuid.value
                : null,
    })
}
"""
)

source = replace_once(
    source,
    "['inventory', 'Phone Inventory']",
    """['inventory', 'Phone Inventory'],
                        ['defaults', 'Default Settings']"""
)

source = replace_once(
    source,
    """        <section v-if="activeTab === 'inventory'\"""",
    """        <!-- FSPBX_WALLPAPER_DEFAULT_UI_V1 -->
        <section v-if="activeTab === 'defaults'"
                 class="wm-panel space-y-5">

            <h2 class="text-lg font-semibold">
                {{ scope === 'global'
                    ? 'Global Default Wallpaper'
                    : 'Customer Default Wallpaper' }}
            </h2>

            <p class="text-sm text-gray-500">
                Default wallpapers apply to compatible devices
                configured to inherit their wallpaper.
                Individual device overrides take priority.
            </p>

            <div class="space-y-3">

                <label v-if="scope !== 'global'"
                       class="flex items-center gap-2">
                    <input type="radio"
                           v-model="defaultMode"
                           value="inherit">
                    Inherit global default
                </label>

                <label class="flex items-center gap-2">
                    <input type="radio"
                           v-model="defaultMode"
                           value="library">
                    Select default wallpaper library
                </label>

                <label class="flex items-center gap-2">
                    <input type="radio"
                           v-model="defaultMode"
                           value="unmanaged">
                    Disable default wallpaper management
                </label>

            </div>

            <div v-if="defaultMode === 'library'"
                 class="space-y-3">

                <select v-model="defaultLibraryUuid"
                        class="wm-input">

                    <option value="" disabled>
                        Select wallpaper library
                    </option>

                    <option v-for="item in libraries"
                            :key="item.library_uuid"
                            :value="item.library_uuid"
                            :disabled="!item.master_path">
                        {{ item.name }}
                    </option>

                </select>

                <img v-if="defaultLibrary?.master_path"
                     :src="'/' + defaultLibrary.master_path"
                     alt="Default wallpaper preview"
                     class="wm-preview">

            </div>

            <div class="rounded-md bg-gray-100 p-3 text-sm">
                Saving default settings generates the required
                wallpaper resolutions but does not automatically
                synchronize telephones.
            </div>

            <button class="wm-button wm-primary"
                    :disabled="busy || (
                        defaultMode === 'library' &&
                        !defaultLibrary?.master_path
                    )"
                    @click="saveDefault">
                Save Default
            </button>

        </section>
        <!-- FSPBX_WALLPAPER_DEFAULT_UI_V1_END -->

        <section v-if="activeTab === 'inventory'\""""
)

source = replace_once(
    source,
    "Automatic telephone provisioning is disabled.",
    "Managed wallpapers are supplied during telephone provisioning."
)

vue.write_text(source)

print("DEFAULT SETTINGS UI PREPARED")
