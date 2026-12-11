<script setup>
import MainLayout from '../Layouts/MainLayout.vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import { ref, computed, watch } from 'vue'

const props = defineProps({
    scope: String,
    domainName: String,
    libraries: Array,
    library: Object,
    inventory: Object,
    usage: Object,
    sizes: Array,
    masterUrl: String,
    indexUrl: String,
    actionUrl: String,
    status: String,
    defaultSettings: Object,
    globalDefault: Object,
})

const activeTab = ref('library')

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

const busy = ref(false)
const copied = ref('')
const selectedLibrary = ref(
    props.library?.library_uuid || ''
)

const newLibrary = useForm({
    scope: props.scope,
    action: 'create',
    name: '',
})

const masterForm = useForm({
    scope: props.scope,
    action: 'master',
    library: props.library?.library_uuid,
    image: null,
})

const customSize = ref({
    width: 320,
    height: 240,
})

const mode = ref(
    props.library?.resize_mode || 'fit'
)

// FSPBX_WALLPAPER_FORM_SYNC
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

const requiredSizes = computed(() =>
    Object.keys(
        props.inventory?.resolutions || {}
    ).length
)

function navigate(scope, library = null) {
    const query = {
        scope,
        native: 1,
    }

    if (library) {
        query.library = library
    }

    router.get(props.indexUrl, query)
}

function createLibrary() {
    newLibrary.post(props.actionUrl, {
        preserveScroll: true,
        onSuccess: () => newLibrary.reset('name'),
    })
}

function uploadMaster() {
    masterForm.post(props.actionUrl, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => masterForm.reset('image'),
    })
}

function action(name, extra = {}) {
    router.post(props.actionUrl, {
        scope: props.scope,
        library: props.library?.library_uuid,
        action: name,
        ...extra,
    }, {
        preserveScroll: true,
        onStart: () => busy.value = true,
        onFinish: () => busy.value = false,
    })
}

function deleteResolution(size) {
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

function uploadCustom(size, event) {
    const file = event.target.files?.[0]

    if (!file) return

    action('custom', {
        width: size.width,
        height: size.height,
        image: file,
    })

    event.target.value = ''
}

async function copyUrl(url) {
    try {
        await navigator.clipboard.writeText(url)
        copied.value = url

        setTimeout(() => {
            copied.value = ''
        }, 1500)
    } catch {
        window.prompt('Copy image URL:', url)
    }
}
</script>

<template>
    <Head title="Wallpaper Manager" />

    <MainLayout />

    <div class="m-4 space-y-4">

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-semibold text-gray-900">
                    Wallpaper Manager
                </h1>
                <p class="text-sm text-gray-500">
                    {{ domainName }}
                </p>
            </div>

            <div class="flex gap-2">
                <button
                    class="wm-button"
                    :class="scope === 'domain' ? 'wm-primary' : ''"
                    @click="navigate('domain')">
                    Customer Wallpapers
                </button>

                <button
                    class="wm-button"
                    :class="scope === 'global' ? 'wm-primary' : ''"
                    @click="navigate('global')">
                    Global Wallpapers
                </button>
            </div>
        </div>

        <div v-if="status"
             class="rounded-md bg-green-50 p-4 text-sm text-green-800">
            {{ status }}
        </div>

        <div v-if="Object.keys($page.props.errors || {}).length"
             class="rounded-md bg-red-50 p-4 text-sm text-red-800">
            <div v-for="(error, key) in $page.props.errors"
                 :key="key">
                {{ error }}
            </div>
        </div>

        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">

            <div class="wm-panel">
                <p class="text-sm text-gray-500">Configured Devices</p>
                <p class="text-3xl font-semibold">
                    {{ inventory.total }}
                </p>
            </div>

            <div class="wm-panel">
                <p class="text-sm text-gray-500">Identified Phones</p>
                <p class="text-3xl font-semibold text-green-700">
                    {{ inventory.identified }}
                </p>
            </div>

            <div class="wm-panel">
                <p class="text-sm text-gray-500">Required Resolutions</p>
                <p class="text-3xl font-semibold">
                    {{ requiredSizes }}
                </p>
            </div>

            <div class="wm-panel">
                <p class="text-sm text-gray-500">Unknown Devices</p>
                <p class="text-3xl font-semibold text-amber-600">
                    {{ inventory.unknown }}
                </p>
            </div>

        </div>

        <div class="border-b border-gray-200">
            <div class="flex flex-wrap gap-4">
                <button
                    v-for="tab in [
                        ['library', 'Wallpaper Library'],
                        ['resolutions', 'Resolution Manager'],
                        ['inventory', 'Phone Inventory'],
                        ['defaults', 'Default Settings']
                    ]"
                    :key="tab[0]"
                    class="border-b-2 px-3 py-3 text-sm font-medium"
                    :class="activeTab === tab[0]
                        ? 'border-indigo-600 text-indigo-600'
                        : 'border-transparent text-gray-500'"
                    @click="activeTab = tab[0]">
                    {{ tab[1] }}
                </button>
            </div>
        </div>

        <section class="wm-panel">

            <div class="flex flex-wrap items-center gap-3">
                <select v-model="selectedLibrary"
                        class="wm-input"
                        @change="navigate(scope, selectedLibrary)">
                    <option disabled value="">
                        Select wallpaper library
                    </option>

                    <option
                        v-for="item in libraries"
                        :key="item.library_uuid"
                        :value="item.library_uuid">
                        {{ item.name }}
                    </option>
                </select>

                <form class="flex flex-wrap gap-2"
                      @submit.prevent="createLibrary">

                    <input
                        v-model="newLibrary.name"
                        required
                        maxlength="150"
                        placeholder="New library name"
                        class="wm-input">

                    <button
                        class="wm-button wm-primary"
                        :disabled="newLibrary.processing">
                        Create Library
                    </button>
                </form>
            </div>

        </section>

        <!-- FSPBX_WALLPAPER_USAGE_V1 -->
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
                 class="wm-panel space-y-4">

            <h2 class="text-lg font-semibold">
                Master Image — {{ library.name }}
            </h2>

            <div class="grid gap-5 lg:grid-cols-2">

                <div>
                    <img
                        v-if="masterUrl"
                        :src="masterUrl"
                        alt="Master wallpaper"
                        class="wm-preview">

                    <div v-else
                         class="rounded-lg bg-gray-100 p-12 text-center text-gray-500">
                        No master image uploaded
                    </div>

                    <p v-if="masterUrl"
                       class="mt-2 text-sm text-gray-500">
                        {{ library.master_width }}
                        ×
                        {{ library.master_height }}
                    </p>
                </div>

                <div class="space-y-4">

                    <div v-if="masterUrl"
                         class="flex flex-wrap gap-2">

                        <button class="wm-button"
                                @click="copyUrl(masterUrl)">
                            {{ copied === masterUrl
                                ? 'Copied!'
                                : 'Copy URL' }}
                        </button>

                        <a class="wm-button"
                           :href="masterUrl"
                           target="_blank"
                           rel="noopener noreferrer">
                            View
                        </a>
                    </div>

                    <form class="space-y-3"
                          @submit.prevent="uploadMaster">

                        <input
                            type="file"
                            accept="image/png,image/jpeg"
                            required
                            @change="masterForm.image = $event.target.files[0]">

                        <button
                            class="wm-button wm-primary"
                            :disabled="masterForm.processing">
                            Upload / Replace Master
                        </button>
                    </form>

                    <div class="flex flex-wrap gap-2">

                        <select v-model="mode"
                                class="wm-input">
                            <option value="fit">Fit</option>
                            <option value="crop">Crop</option>
                            <option value="stretch">Stretch</option>
                        </select>

                        <button class="wm-button"
                                :disabled="busy"
                                @click="action('resize_mode', {
                                    resize_mode: mode
                                })">
                            Save Resize Mode
                        </button>
                    </div>

                    <p class="text-sm text-gray-500">
                        Replacing the master image does not
                        overwrite protected custom wallpapers.
                    </p>
                </div>

            </div>
        </section>

        <section v-if="activeTab === 'resolutions' && library"
                 class="space-y-4">

            <div class="wm-panel flex flex-wrap items-center justify-between gap-3">

                <h2 class="text-lg font-semibold">
                    Resolution Manager
                </h2>

                <button class="wm-button wm-primary"
                        :disabled="busy || !masterUrl"
                        @click="action('generate_all')">
                    Regenerate Required Sizes
                </button>
            </div>

            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">

                <article v-for="size in sizes"
                         :key="size.key"
                         class="wm-panel space-y-3">

                    <div class="flex justify-between gap-2">
                        <h3 class="text-lg font-semibold">
                            {{ size.width }} × {{ size.height }}
                        </h3>

                        <span v-if="size.custom_enabled"
                              class="text-sm font-medium text-green-700">
                            Protected Custom
                        </span>
                    </div>

                    <div class="grid grid-cols-2 gap-2 text-sm">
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
                    </div>

                    <img v-if="size.url"
                         :src="size.url"
                         alt="Wallpaper preview"
                         class="wm-preview">

                    <div v-else
                         class="rounded-lg bg-gray-100 p-8 text-center text-gray-500">
                        Not generated
                    </div>

                    <div v-if="size.url"
                         class="flex flex-wrap gap-2">

                        <button class="wm-button"
                                @click="copyUrl(size.url)">
                            {{ copied === size.url
                                ? 'Copied!'
                                : 'Copy URL' }}
                        </button>

                        <a class="wm-button"
                           :href="size.url"
                           target="_blank"
                           rel="noopener noreferrer">
                            View
                        </a>

                        <a class="wm-button"
                           :href="size.url"
                           download>
                            Download
                        </a>
                    </div>

                    <label class="block text-sm font-medium">
                        Upload Custom Image
                        <input type="file"
                               class="mt-2 block w-full text-sm"
                               accept="image/png,image/jpeg"
                               :disabled="busy"
                               @change="uploadCustom(size, $event)">
                    </label>

                    <div class="flex flex-wrap gap-2">

                        <button
                            v-if="!size.custom_enabled"
                            class="wm-button"
                            :disabled="busy || !masterUrl"
                            @click="action('generate', size)">
                            Generate
                        </button>

                        <button
                            v-if="size.custom_enabled"
                            class="wm-button"
                            :disabled="busy || !masterUrl"
                            @click="action('revert', size)">
                            Revert to Master
                        </button>

                        <button
                            v-else-if="size.has_custom"
                            class="wm-button"
                            :disabled="busy"
                            @click="action('restore', size)">
                            Restore Custom
                        </button>

                        <button
                            v-if="size.has_variant"
                            class="wm-button wm-danger"
                            :disabled="busy || size.assigned_quantity > 0"
                            :title="size.assigned_quantity > 0
                                ? 'Resolution is assigned to phones'
                                : 'Delete unused resolution'"
                            @click="deleteResolution(size)">
                            Delete
                        </button>
                    </div>

                </article>
            </div>

            <div class="wm-panel">
                <h3 class="mb-3 font-semibold">
                    Generate Additional Resolution
                </h3>

                <form class="flex flex-wrap gap-2"
                      @submit.prevent="action('generate', customSize)">

                    <input type="number"
                           v-model.number="customSize.width"
                           min="1" max="4096" required
                           class="wm-input w-28">

                    <span class="self-center">×</span>

                    <input type="number"
                           v-model.number="customSize.height"
                           min="1" max="4096" required
                           class="wm-input w-28">

                    <button class="wm-button wm-primary"
                            :disabled="busy || !masterUrl">
                        Generate Size
                    </button>
                </form>
            </div>

        </section>

        <!-- FSPBX_WALLPAPER_DEFAULT_UI_V1 -->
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

        <section v-if="activeTab === 'inventory'"
                 class="wm-panel">

            <div class="mb-4 flex items-center justify-between">

                <h2 class="text-lg font-semibold">
                    Identified Telephone Models
                </h2>

                <button class="wm-button"
                        @click="navigate(scope, selectedLibrary)">
                    Rescan Inventory
                </button>
            </div>

            <table class="w-full text-left text-sm">
                <thead class="border-b text-gray-500">
                    <tr>
                        <th class="p-3">Model</th>
                        <th class="p-3">Quantity</th>
                    </tr>
                </thead>

                <tbody>
                    <tr v-for="(quantity, model) in inventory.models"
                        :key="model"
                        class="border-b">
                        <td class="p-3">{{ model }}</td>
                        <td class="p-3">{{ quantity }}</td>
                    </tr>
                </tbody>
            </table>

            <p v-if="inventory.unknown"
               class="mt-4 text-sm text-amber-700">
                {{ inventory.unknown }} devices require model identification.
            </p>

        </section>

        <p class="text-xs text-gray-500">
            Wallpaper Manager v0.2 development preview.
            Managed wallpapers are supplied during telephone provisioning.
        </p>

    </div>
</template>

<style scoped>
.wm-panel {
    background: white;
    border: 1px solid #e5e7eb;
    border-radius: 8px;
    padding: 18px;
}
.wm-button {
    display: inline-block;
    padding: 8px 12px;
    border: 1px solid #d1d5db;
    border-radius: 6px;
    background: white;
    font-size: 14px;
    text-decoration: none;
    cursor: pointer;
}
.wm-danger {
    color: #b91c1c;
    border-color: #fecaca;
}
.wm-danger:hover {
    background: #fef2f2;
}
.wm-primary {
    color: white;
    background: #4f46e5;
    border-color: #4f46e5;
}
.wm-input {
    border: 1px solid #d1d5db;
    border-radius: 6px;
    padding: 8px 12px;
    font-size: 14px;
}
.wm-preview {
    width: 100%;
    height: 200px;
    object-fit: contain;
    background: #f3f4f6;
    border-radius: 6px;
}
button:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}
</style>
