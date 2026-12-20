<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Divider } from 'primevue'
import Button from 'primevue/button'
import InputText from 'primevue/inputtext'
import Select from 'primevue/select'
import { ApiError } from '../api/client'
import { useProjectsStore } from '../stores/projects'
import { detectedTimeZone, timeZoneOptions } from '../utils/timezones'

const props = defineProps<{ id: string }>()

const projects = useProjectsStore()
const project = computed(() => projects.projects.find((p) => p.id === props.id) ?? null)

const name = ref(project.value?.name ?? '')
const nameBusy = ref(false)
const nameError = ref<string | null>(null)
const nameSuccess = ref<string | null>(null)

watch(() => props.id, () => {
    name.value = project.value?.name ?? ''
    timezone.value = project.value?.timezone ?? detected
})

async function saveName(): Promise<void> {
    nameError.value = null
    nameSuccess.value = null
    nameBusy.value = true
    try {
        await projects.renameProject(props.id, name.value.trim())
        nameSuccess.value = 'Name updated'
    } catch (e) {
        nameError.value = e instanceof ApiError ? e.message : 'Failed to rename the project'
    } finally {
        nameBusy.value = false
    }
}

const detected = detectedTimeZone()
const allZones = timeZoneOptions()
if (detected !== null && !allZones.includes(detected)) {
    allZones.unshift(detected)
}
const timezoneOptions = [
    { label: 'Server default (UTC)', value: null },
    ...allZones.map((zone) => ({ label: zone, value: zone })),
] satisfies Array<{ label: string; value: string | null }>

const timezone = ref<string | null>(project.value?.timezone ?? detected)
const timezoneBusy = ref(false)
const timezoneError = ref<string | null>(null)
const showingDetected = computed(
    () => timezone.value !== null && timezone.value === detected && project.value?.timezone === null,
)

async function changeTimezone(value: string | null): Promise<void> {
    const previous = timezone.value
    timezone.value = value
    timezoneError.value = null
    timezoneBusy.value = true
    try {
        await projects.setProjectTimezone(props.id, value)
    } catch {
        timezone.value = previous
        timezoneError.value = 'Failed to save the time zone'
    } finally {
        timezoneBusy.value = false
    }
}
</script>

<template>
    <div class="w-full max-w-sm">
        <h1 class="mb-6 text-2xl font-semibold">General</h1>

        <form @submit.prevent="saveName">
            <label for="project-name" class="mb-1 block text-body">Name</label>
            <div class="flex items-center gap-2">
                <InputText
                    id="project-name"
                    v-model="name"
                    size="small"
                    class="min-w-0 flex-1"/>
                <Button
                    type="submit"
                    size="small"
                    label="Save"
                    :disabled="nameBusy || name.trim() === '' || name.trim() === project?.name"/>
            </div>
            <p v-if="nameError" class="mt-1 text-xs text-danger-text">{{ nameError }}</p>
            <p v-if="nameSuccess" class="mt-1 text-xs text-body">{{ nameSuccess }}</p>
        </form>

        <Divider/>

        <label for="project-timezone" class="mb-1 block text-body">Time zone</label>
        <Select
            :model-value="timezone"
            input-id="project-timezone"
            :options="timezoneOptions"
            option-label="label"
            option-value="value"
            filter
            size="small"
            :disabled="timezoneBusy"
            class="w-full"
            @update:model-value="changeTimezone"/>
        <p class="mt-1.5 text-xs text-muted">
            Recurring cards set to “Project time zone” are interpreted in this zone.
        </p>
        <p v-if="showingDetected" class="mt-1 text-xs text-muted">
            Detected from your browser — stored when you select it.
        </p>
        <p v-if="timezoneError" class="mt-1 text-xs text-danger-text">{{ timezoneError }}</p>
    </div>
</template>
