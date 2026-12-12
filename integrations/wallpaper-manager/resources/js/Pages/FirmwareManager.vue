<script setup>
import MainLayout from '../Layouts/MainLayout.vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import { computed, ref, watch } from 'vue'

const props = defineProps({
    domain: String,
    domainName: String,
    devices: Array,
    releases: Array,
    templates: Object,
    sources: Object,
    bulkUrl: String,
    assignUrl: String,
    uploadUrl: String,
    status: String,
})

const targets = ref({})
const pending = ref(null)
const assignmentError = ref('')
const selected = ref([])
const bulkTarget = ref('')
const selection = computed(() => {
    const ids = new Set(selected.value)
    return props.devices.filter(device => ids.has(device.id))
})
const allSelected = computed(() => props.devices.length > 0 && selection.value.length === props.devices.length)
const releaseCounts = computed(() => {
    const counts = new Map()
    for (const device of selection.value) {
        for (const id of device.available) {
            counts.set(id, (counts.get(id) ?? 0) + 1)
        }
    }
    return counts
})
const bulkReleases = computed(() => props.releases.filter(release => releaseCounts.value.has(release.id)))
const compatibleCount = computed(() => releaseCounts.value.get(bulkTarget.value) ?? 0)

watch(() => props.domain, () => {
    selected.value = []
    bulkTarget.value = ''
    assignmentError.value = ''
})

watch(compatibleCount, count => {
    if (!count) bulkTarget.value = ''
})

function selectAll(checked) {
    selected.value = checked ? props.devices.map(device => device.id) : []
}

function bulk(action) {
    const count = selection.value.length
    if (action === 'reboot' && !window.confirm(
        count === 1 ? 'Request a reboot for the selected phone now?' : 'Request a reboot for ' + count + ' selected phones now?'
    )) return

    pending.value = 'bulk'
    assignmentError.value = ''
    router.post(props.bulkUrl, {
        domain_uuid: props.domain,
        action,
        device_uuids: selection.value.map(device => device.id),
        release_id: action === 'reboot' ? null : bulkTarget.value,
    }, {
        preserveScroll: true,
        onError: errors => { assignmentError.value = Object.values(errors)[0] },
        onFinish: () => { pending.value = null },
    })
}

const releaseById = computed(() => new Map(props.releases.map(release => [release.id, release])))

watch(() => props.devices, devices => {
    targets.value = Object.fromEntries(devices.map(device => [device.id, device.release_id ?? '']))
    selected.value = selected.value.filter(id => Object.hasOwn(targets.value, id))
}, { immediate: true })

function assign(device, updateNow) {
    pending.value = device.id
    assignmentError.value = ''

    router.post(props.assignUrl, {
        domain_uuid: props.domain,
        device_uuid: device.id,
        release_id: targets.value[device.id] || null,
        update_now: updateNow,
    }, {
        preserveScroll: true,
        onError: errors => { assignmentError.value = Object.values(errors)[0] },
        onFinish: () => { pending.value = null },
    })
}

const upload = useForm({
    domain_uuid: props.domain,
    vendor: '',
    version: '',
    models: '',
    source_url: '',
    firmware: null,
})
const fileInput = ref(null)

watch(() => props.domain, domain => {
    upload.reset()
    upload.clearErrors()
    upload.domain_uuid = domain
    if (fileInput.value) fileInput.value.value = ''
})

function uploadRelease() {
    upload.post(props.uploadUrl, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            upload.reset('vendor', 'version', 'models', 'source_url', 'firmware')
            fileInput.value.value = ''
        },
    })
}
</script>

<template>
    <Head title="Firmware Manager" />
    <MainLayout />

    <main class="m-4 space-y-4">
        <div>
            <h1 class="text-2xl font-semibold text-gray-900">Firmware Manager</h1>
            <p class="text-sm text-gray-500">{{ domainName }}</p>
        </div>

        <p v-if="status && !assignmentError" role="status" class="rounded-md bg-blue-50 p-3 text-sm text-blue-900">
            {{ status }}
        </p>
        <p v-if="assignmentError" role="alert" class="rounded-md bg-red-50 p-3 text-sm text-red-800">
            {{ assignmentError }}
        </p>

        <section class="space-y-3 rounded-lg border bg-white p-4 shadow-sm">
            <div>
                <h2 class="text-lg font-semibold">Devices in this domain</h2>
                <p class="text-sm text-gray-600">
                    Choose a target version and select Request update to send a provisioning request.
                    Save target stages it for the phone’s next provisioning request.
                    A firmware update may restart the phone.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-3 rounded-md border bg-gray-50 p-3 text-sm">
                <label class="flex items-center gap-2 font-medium">
                    <input type="checkbox"
                           :checked="allSelected"
                           :indeterminate="selection.length > 0 && !allSelected"
                           :disabled="pending !== null || !devices.length"
                           @change="selectAll($event.target.checked)">
                    Select all
                </label>
                <span class="text-gray-600">{{ selection.length }} selected</span>
                <select v-model="bulkTarget" aria-label="Bulk target firmware"
                        :disabled="pending !== null || !bulkReleases.length"
                        class="rounded-md border-gray-300 text-sm">
                    <option value="">Choose target version</option>
                    <option v-for="release in bulkReleases" :key="release.id" :value="release.id">
                        {{ release.vendor }} {{ release.version }}{{ release.custom ? ' (Custom)' : '' }}
                    </option>
                </select>
                <span v-if="bulkTarget" class="text-gray-600">
                    Compatible with {{ compatibleCount }} of {{ selection.length }} selected
                </span>
                <button type="button" class="rounded-md border bg-white px-3 py-2 disabled:opacity-50"
                        :disabled="pending !== null || !compatibleCount" @click="bulk('configure')">
                    Configure only
                </button>
                <button type="button" class="rounded-md bg-indigo-600 px-3 py-2 text-white disabled:opacity-50"
                        :disabled="pending !== null || !compatibleCount" @click="bulk('update')">
                    Update now
                </button>
                <button type="button" class="rounded-md border border-red-300 bg-white px-3 py-2 text-red-800 disabled:opacity-50"
                        :disabled="pending !== null || !selection.length" @click="bulk('reboot')">
                    Reboot now
                </button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b text-gray-700">
                        <tr>
                            <th scope="col" class="p-2">Device</th>
                            <th scope="col" class="p-2">Model</th>
                            <th scope="col" class="p-2">Last reported version</th>
                            <th scope="col" class="p-2">Target version</th>
                            <th scope="col" class="p-2">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="device in devices" :key="device.id" class="border-b last:border-0">
                            <td class="p-2">
                                <label class="flex items-center gap-2">
                                    <input v-model="selected" type="checkbox" :value="device.id" :disabled="pending !== null">
                                    <span>
                                        <span class="block font-medium">{{ device.label || device.mac || 'Unnamed device' }}</span>
                                        <span v-if="device.label" class="block text-gray-500">{{ device.mac }}</span>
                                    </span>
                                </label>
                            </td>
                            <td class="p-2">
                                {{ device.model || 'Unknown' }}
                                <div class="capitalize text-gray-500">{{ device.vendor }}</div>
                            </td>
                            <td class="p-2">
                                {{ device.firmware || 'Unknown' }}
                                <div v-if="device.reported_at" class="text-xs text-gray-500">{{ device.reported_at }}</div>
                            </td>
                            <td class="p-2">
                                <select v-if="device.available.length || device.release_id"
                                        v-model="targets[device.id]"
                                        :aria-label="'Target firmware for ' + (device.label || device.mac)"
                                        :disabled="pending !== null"
                                        class="rounded-md border-gray-300 text-sm">
                                    <option value="">No target</option>
                                    <option v-if="device.release_id && !device.available.includes(device.release_id)"
                                            :value="device.release_id" disabled>
                                        Saved release unavailable
                                    </option>
                                    <option v-for="id in device.available" :key="id" :value="id">
                                        {{ releaseById.get(id).version }}{{ releaseById.get(id).custom ? ' (Custom)' : '' }}
                                    </option>
                                </select>
                                <p v-else class="text-gray-500">{{ device.problem || 'No compatible release in the catalog' }}</p>
                            </td>
                            <td class="p-2">
                                <div v-if="device.available.length || device.release_id" class="flex flex-wrap gap-2">
                                    <button type="button" class="rounded-md border px-3 py-2 disabled:opacity-50"
                                            :disabled="pending !== null || targets[device.id] === (device.release_id ?? '')"
                                            @click="assign(device, false)">
                                        Save target
                                    </button>
                                    <button type="button" class="rounded-md bg-indigo-600 px-3 py-2 text-white disabled:opacity-50"
                                            :disabled="pending !== null || !device.available.includes(targets[device.id])"
                                            @click="assign(device, true)">
                                        Request update
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!devices.length">
                            <td colspan="5" class="p-2 text-gray-500">No devices are configured in this domain.</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="space-y-3 rounded-lg border bg-white p-4 shadow-sm">
            <h2 class="text-lg font-semibold">Release catalog</h2>
            <ul v-if="releases.length" class="divide-y text-sm">
                <li v-for="release in releases" :key="release.id" class="flex flex-wrap items-center justify-between gap-2 py-2">
                    <div>
                        <strong class="capitalize">{{ release.vendor }} {{ release.version }}</strong>
                        <span v-if="release.custom" class="ml-2 text-gray-500">Custom</span>
                        <p class="text-gray-600">{{ release.models.join(', ') }}</p>
                    </div>
                    <div class="flex gap-4">
                        <a v-if="release.source" :href="release.source" class="text-indigo-700">Source</a>
                        <a :href="release.download" class="text-indigo-700">Download</a>
                    </div>
                </li>
            </ul>
            <p v-else class="text-sm text-gray-500">No firmware releases are available.</p>

            <details class="rounded-md border p-3">
                <summary class="cursor-pointer font-medium">Upload custom firmware for this domain</summary>
                <p class="my-2 text-sm text-gray-600">Firmware files are served through public download links.</p>
                <form class="grid gap-3 md:grid-cols-2" @submit.prevent="uploadRelease">
                    <label class="grid gap-1 text-sm">Manufacturer
                        <select v-model="upload.vendor" class="rounded-md border-gray-300" required>
                            <option value="" disabled>Select manufacturer</option>
                            <option v-for="vendor in Object.keys(templates)" :key="vendor" :value="vendor">{{ vendor }}</option>
                        </select>
                    </label>
                    <label class="grid gap-1 text-sm">Version
                        <input v-model="upload.version" maxlength="80" class="rounded-md border-gray-300" required>
                    </label>
                    <label class="grid gap-1 text-sm">Compatible models
                        <input v-model="upload.models" maxlength="2000" placeholder="T73W, T74W" class="rounded-md border-gray-300" required>
                    </label>
                    <label class="grid gap-1 text-sm">Source URL (optional)
                        <input v-model="upload.source_url" type="url" maxlength="2048" class="rounded-md border-gray-300">
                    </label>
                    <label class="grid gap-1 text-sm">Firmware file
                        <input ref="fileInput" type="file" required @change="upload.firmware = $event.target.files[0] ?? null">
                    </label>
                    <div class="flex items-end">
                        <button type="submit" :disabled="upload.processing" class="rounded-md bg-indigo-600 px-3 py-2 text-sm text-white disabled:opacity-50">
                            {{ upload.processing ? 'Uploading…' : 'Upload release' }}
                        </button>
                    </div>
                    <progress v-if="upload.progress" max="100" :value="upload.progress.percentage">Upload progress</progress>
                    <ul v-if="upload.hasErrors" role="alert" class="text-sm text-red-800 md:col-span-2">
                        <li v-for="(message, field) in upload.errors" :key="field">{{ message }}</li>
                    </ul>
                </form>
            </details>
            <details class="rounded-md border p-3">
                <summary class="cursor-pointer font-medium">Manufacturer firmware sources</summary>
                <ul class="mt-2 space-y-2 text-sm">
                    <li v-for="(names, vendor) in templates" :key="vendor">
                        <a v-if="sources[vendor]" :href="sources[vendor]" class="capitalize text-indigo-700">{{ vendor }}</a>
                        <strong v-else class="capitalize">{{ vendor }}</strong>
                        <span class="ml-2 text-gray-600">{{ names.join(', ') }}</span>
                    </li>
                </ul>
            </details>
        </section>
    </main>
</template>
