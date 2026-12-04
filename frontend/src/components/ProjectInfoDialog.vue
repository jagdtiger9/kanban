<script setup lang="ts">
import { onMounted, ref } from 'vue'
import Button from 'primevue/button'
import { useToast } from 'primevue/usetoast'
import * as projectsApi from '../api/projects'
import type { ProjectDetail } from '../api/projects'
import { useProjectsStore } from '../stores/projects'
import { MARKDOWN_CLASS, renderMarkdown } from '../utils/markdown'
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

onMounted(async () => {
    try {
        detail.value = await projectsApi.getProject(props.projectId)
        info.value = detail.value.project.info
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
</script>

<template>
    <Modal size="lg" @close="emit('close')">
        <template #title>Project info</template>

        <div class="max-h-[60vh] min-h-40 overflow-y-auto">
            <p v-if="loading" class="text-faint">Loading…</p>
            <p v-else-if="!info" class="text-faint">No workflow notes yet.</p>
            <div
                v-else
                :class="['markdown-body', MARKDOWN_CLASS]"
                v-html="renderMarkdown(info)"/>
        </div>

        <div class="mt-4 flex justify-end gap-2">
            <Button
                v-if="detail?.project.role === 'admin'"
                label="Edit" outlined size="small" @click="editing = true"/>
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
