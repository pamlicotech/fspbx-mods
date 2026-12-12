<script setup>
import axios from 'axios'
import { ref, computed, watch } from 'vue'

const props = defineProps({
    deviceUuid: {
        type: String,
        required: true,
    },
})

const data = ref(null)
const loading = ref(false)
const saving = ref(false)
const error = ref('')
const status = ref('')
const modelOverride = ref('')
const mode = ref('inherit')
const libraryUuid = ref('')
let requestId = 0

const endpoint = computed(() =>
    '/wallpaper-manager/devices/' +
    encodeURIComponent(props.deviceUuid)
)

const phone = computed(() => {
    const resolution = data.value.display_models[modelOverride.value]
    if (!modelOverride.value || resolution === undefined) {
        return data.value.automatic_phone
    }

    return {
        vendor: data.value.automatic_phone.vendor,
        model: modelOverride.value,
        resolution,
        source: 'manual',
        status: resolution ? 'identified' : 'no_display',
    }
})

const matchesSavedResolution = computed(() =>
    phone.value.resolution?.join('x') ===
    data.value.phone.resolution?.join('x')
)

const selected = computed(() =>
    data.value?.libraries?.find(
        library =>
            library.library_uuid === libraryUuid.value
    )
)

const inheritedPreview = computed(() =>
    data.value?.inherited_preview || null
)

function applyData(result) {
    data.value = result
    modelOverride.value = Object.hasOwn(
        result.display_models,
        result.assignment.model_override
    ) ? result.assignment.model_override : ''
    mode.value = result.assignment.mode
    libraryUuid.value =
        result.assignment.library_uuid || ''
}

function errorMessage(e) {
    return e.response?.data?.message
        || 'Wallpaper operation failed.'
}

async function load() {
    const id = ++requestId
    loading.value = true
    error.value = ''
    status.value = ''
    data.value = null

    try {
        const response = await axios.get(
            endpoint.value
        )

        if (id !== requestId) return

        applyData(response.data)

    } catch (e) {
        if (id === requestId) {
            error.value = errorMessage(e)
        }
    } finally {
        if (id === requestId) {
            loading.value = false
        }
    }
}

async function save() {
    const id = requestId
    saving.value = true
    error.value = ''
    status.value = ''

    try {
        const response = await axios.post(
            endpoint.value,
            {
                model_override: modelOverride.value || null,
                mode: mode.value,
                library_uuid:
                    mode.value === 'library'
                        ? libraryUuid.value
                        : null,
            }
        )

        if (id !== requestId) return

        applyData(response.data)

        const syncMessages = {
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
             'Synchronization status unavailable.')

    } catch (e) {
        if (id === requestId) {
            error.value = errorMessage(e)
        }
    } finally {
        saving.value = false
    }
}

watch(
    () => props.deviceUuid,
    load,
    { immediate: true }
)
</script>

<template>
    <div class="space-y-5">

        <h4 class="text-lg font-semibold text-gray-900">
            Device Wallpaper
        </h4>

        <div v-if="error"
             class="rounded bg-red-50 p-3 text-sm text-red-700">
            {{ error }}
        </div>

        <div v-if="status"
             class="rounded bg-green-50 p-3 text-sm text-green-700">
            {{ status }}
        </div>

        <p v-if="loading" class="text-sm text-gray-500">
            Loading wallpaper settings...
        </p>

        <div v-if="data && !loading"
             class="space-y-5">

            <div class="grid grid-cols-2 gap-4 rounded-lg bg-white p-4">

                <div>
                    <p class="text-xs text-gray-500">
                        Manufacturer
                    </p>
                    <p class="font-medium uppercase">
                        {{ phone.vendor }}
                    </p>
                </div>

                <div>
                    <p class="text-xs text-gray-500">
                        Model
                    </p>
                    <p class="font-medium">
                        {{ phone.model || 'Unknown' }}
                    </p>
                </div>

                <div>
                    <p class="text-xs text-gray-500">
                        Display Resolution
                    </p>

                    <p class="font-medium">
                        {{ phone.resolution
                            ? phone.resolution.join(' × ')
                            : 'Unknown / unsupported' }}
                    </p>
                </div>

                <div>
                    <p class="text-xs text-gray-500">
                        Model Detection
                    </p>
                    <p class="font-medium">
                        {{ phone.source === 'manual' ? 'Manual selection' : phone.source || 'Unknown' }}
                    </p>
                </div>

            </div>

            <div v-if="Object.keys(data.display_models).length">
                <label for="wallpaper-model" class="block text-sm font-semibold">
                    Phone model for wallpaper
                </label>
                <select id="wallpaper-model"
                        v-model="modelOverride"
                        :disabled="saving"
                        class="mt-1 block w-full rounded-md border-gray-300 text-sm">
                    <option value="">Automatic detection</option>
                    <option v-for="(resolution, model) in data.display_models"
                            :key="model"
                            :value="model">
                        {{ model }}{{ resolution ? ' (' + resolution.join(' × ') + ')' : '' }}
                    </option>
                </select>
            </div>

            <div v-if="phone.status === 'unknown'"
                 class="rounded bg-amber-50 p-3 text-sm text-amber-800">
                Select a phone model to set its display resolution before assigning a wallpaper.
            </div>

            <div v-if="phone.status === 'no_display'"
                 class="rounded bg-gray-100 p-3 text-sm">
                This device does not support wallpapers.
            </div>

            <div class="space-y-3">

                <label class="block text-sm font-semibold">
                    Wallpaper Assignment
                </label>

                <label class="flex items-center gap-2">
                    <input type="radio"
                           v-model="mode"
                           value="inherit">
                    Inherit customer or global default
                </label>

                <label class="flex items-center gap-2">
                    <input type="radio"
                           v-model="mode"
                           value="library"
                           :disabled="phone.status !== 'identified'">
                    Select wallpaper library
                </label>

                <label class="flex items-center gap-2">
                    <input type="radio"
                           v-model="mode"
                           value="unmanaged">
                    Do not manage wallpaper
                </label>

            </div>

            <div v-if="mode === 'library'"
                 class="space-y-3">

                <select
                    v-model="libraryUuid"
                    class="block w-full rounded-md border-gray-300 text-sm">

                    <option value="" disabled>
                        Select a wallpaper
                    </option>

                    <optgroup label="Customer Wallpapers">
                        <option
                            v-for="item in data.libraries.filter(
                                l => l.scope === 'customer'
                            )"
                            :key="item.library_uuid"
                            :value="item.library_uuid">
                            {{ item.name }}
                        </option>
                    </optgroup>

                    <optgroup label="Global Wallpapers">
                        <option
                            v-for="item in data.libraries.filter(
                                l => l.scope === 'global'
                            )"
                            :key="item.library_uuid"
                            :value="item.library_uuid">
                            {{ item.name }}
                        </option>
                    </optgroup>

                </select>

                <div v-if="matchesSavedResolution && selected?.preview"
                     class="space-y-2">

                    <img
                        :src="selected.preview"
                        alt="Telephone wallpaper preview"
                        class="max-h-64 max-w-full rounded-md border bg-white object-contain">

                    <a :href="selected.preview"
                       target="_blank"
                       rel="noopener noreferrer"
                       class="text-sm text-indigo-600">
                        View Full Image
                    </a>
                </div>

                <p v-else-if="selected?.has_master"
                   class="text-sm text-gray-500">
                    The correct resolution will be generated
                    when you save this assignment.
                </p>

                <p v-else-if="selected"
                   class="text-sm text-amber-700">
                    This library does not contain a master image.
                </p>

            </div>

            <!-- FSPBX_WALLPAPER_DEVICE_PREVIEW_V1 -->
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
                    v-if="matchesSavedResolution && inheritedPreview?.library?.ready"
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

                <p v-if="phone.resolution"
                   class="text-xs text-gray-500">
                    Telephone resolution:
                    {{ phone.resolution.join(' × ') }}
                </p>

            </div>

            <div v-if="mode === 'unmanaged'"
                 class="rounded-lg border bg-white p-3 text-sm text-gray-500">
                Wallpaper Manager will not override the existing
                telephone wallpaper configuration.
            </div>
            <!-- FSPBX_WALLPAPER_DEVICE_PREVIEW_V1_END -->

            <div class="flex items-center justify-between gap-3">

                <a href="/wallpaper-manager"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="text-sm text-indigo-600">
                    Open Wallpaper Manager
                </a>

                <button
                    type="button"
                    class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500 disabled:opacity-50"
                    :disabled="saving || (
                        mode === 'library' &&
                        (!selected ||
                         (matchesSavedResolution && !selected.has_master && !selected.ready) ||
                         phone.status !== 'identified')
                    )"
                    @click="save">

                    {{ saving
                        ? 'Saving...'
                        : 'Save Wallpaper' }}

                </button>

            </div>

            <p class="text-xs text-gray-500">
                Saving a wallpaper requests automatic
                synchronization without requesting a reboot.
                The telephone applies the wallpaper when
                it completes provisioning.
            </p>

        </div>
    </div>
</template>
