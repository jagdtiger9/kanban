<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import Button from 'primevue/button'
import Select from 'primevue/select'
import { useToast } from 'primevue/usetoast'
import * as projectsApi from '../api/projects'
import type { ProjectDetail } from '../api/projects'
import { useProjectsStore } from '../stores/projects'
import { MARKDOWN_CLASS, renderMarkdown } from '../utils/markdown'
import { detectedTimeZone, timeZoneOptions } from '../utils/timezones'
import MarkdownEditorDialog from './MarkdownEditorDialog.vue'
import Modal from './Modal.vue'

const props = defineProps<{ projectId: string }>()

const emit = defineEmits<{ close: [] }>()

const toast = useToast()
const projectsStore = useProjectsStore()

const loading = ref(true)
const detail = ref<ProjectDetail | null>(null)
const info = ref('')
const editing = ref(false)
const saving = ref(false)

const isAdmin = computed(() => detail.value?.project.role === 'admin')

const detected = detectedTimeZone()
const allZones = timeZoneOptions()
if (detected !== null && !allZones.includes(detected)) {
    allZones.unshift(detected)
}
const timezoneOptions = [
    { label: 'Server default (UTC)', value: null },
    ...allZones.map((zone) => ({ label: zone, value: zone })),
] satisfies Array<{ label: string; value: string | null }>

const timezone = ref<string | null>(null)
const timezoneSaving = ref(false)
const showingDetected = computed(
    () => timezone.value !== null && timezone.value === detected && detail.value?.project.timezone === null,
)

onMounted(async () => {
    try {
        detail.value = await projectsApi.getProject(props.projectId)
        info.value = detail.value.project.info
        timezone.value = detail.value.project.timezone ?? detected
    } catch {
        toast.add({ severity: 'error', summary: 'Failed to load project info', life: 4000 })
    } finally {
        loading.value = false
    }
})

async function saveInfo(text: string): Promise<void> {
    saving.value = true
    try {
        await projectsStore.updateProjectInfo(props.projectId, text)
        info.value = text
        editing.value = false
        toast.add({ severity: 'success', summary: 'Project info saved', life: 3000 })
    } catch {
        toast.add({ severity: 'error', summary: 'Failed to save project info', life: 4000 })
    } finally {
        saving.value = false
    }
}

async function changeTimezone(value: string | null): Promise<void> {
    const previous = timezone.value
    timezone.value = value
    if (detail.value !== null) {
        detail.value.project.timezone = value
    }
    timezoneSaving.value = true
    try {
        await projectsStore.setProjectTimezone(props.projectId, value)
        toast.add({ severity: 'success', summary: 'Project time zone saved', life: 3000 })
    } catch {
        timezone.value = previous
        if (detail.value !== null) {
            detail.value.project.timezone = previous
        }
        toast.add({ severity: 'error', summary: 'Failed to save project time zone', life: 4000 })
    } finally {
        timezoneSaving.value = false
    }
}
</script>

<template>
    <Modal size="lg" @close="emit('close')">
        <template #title>Project info</template>

        <!-- Info edit block -->
        <section>
            <div class="mb-2 flex items-center justify-between gap-3">
                <h3 class="section-heading">Workflow notes</h3>
                <Button
                    v-if="isAdmin && !loading"
                    label="Edit"
                    icon="fa-solid fa-pen-to-square"
                    severity="primary"
                    text
                    size="small"
                    @click="editing = true"/>
            </div>
            <div class="max-h-[60vh] min-h-40 overflow-y-auto rounded-lg bg-raised/50 p-3">
                <p v-if="loading" class="text-faint">Loading…</p>
                <p v-else-if="!info" class="text-faint">No workflow notes yet.</p>
                <div
                    v-else
                    :class="['markdown-body', MARKDOWN_CLASS]"
                    v-html="renderMarkdown(info)"/>
            </div>
        </section>

        <section v-if="isAdmin" class="mt-5 border-t border-line pt-4">
            <label for="project-timezone" class="section-heading mb-2 block">Time zone</label>
            <Select
                :model-value="timezone"
                input-id="project-timezone"
                :options="timezoneOptions"
                option-label="label"
                option-value="value"
                filter
                :disabled="loading || timezoneSaving"
                class="w-full"
                @update:model-value="changeTimezone"/>
            <p class="mt-1.5 text-xs text-muted">
                Recurring cards set to “Project time zone” are interpreted in this zone.
            </p>
            <p v-if="showingDetected" class="mt-1 text-xs text-muted">
                Detected from your browser — stored when you select it.
            </p>
        </section>

        <div class="mt-5 flex justify-end">
            <Button severity="secondary" label="Close" size="small" @click="emit('close')"/>
        </div>

        <MarkdownEditorDialog
            v-if="editing"
            :text="info"
            title="Edit project info"
            :saving="saving"
            @save="saveInfo"
            @close="editing = false"/>
    </Modal>
</template>
