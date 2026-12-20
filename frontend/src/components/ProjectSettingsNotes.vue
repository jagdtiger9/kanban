<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import Button from 'primevue/button'
import * as projectsApi from '../api/projects'
import { ApiError } from '../api/client'
import { useProjectsStore } from '../stores/projects'
import { MARKDOWN_CLASS, renderMarkdown } from '../utils/markdown'
import MarkdownEditorDialog from './MarkdownEditorDialog.vue'

const props = defineProps<{ id: string }>()

const projects = useProjectsStore()

const info = ref('')
const loading = ref(true)
const error = ref<string | null>(null)
const editing = ref(false)
const saving = ref(false)

async function load(): Promise<void> {
    loading.value = true
    error.value = null
    try {
        info.value = (await projectsApi.getProject(props.id)).project.info
    } catch (e) {
        error.value = e instanceof ApiError ? e.message : 'Failed to load workflow notes'
    } finally {
        loading.value = false
    }
}

async function save(text: string): Promise<void> {
    saving.value = true
    error.value = null
    try {
        await projects.updateProjectInfo(props.id, text)
        info.value = text
        editing.value = false
    } catch (e) {
        error.value = e instanceof ApiError ? e.message : 'Failed to save workflow notes'
    } finally {
        saving.value = false
    }
}

onMounted(load)
watch(() => props.id, load)
</script>

<template>
    <div class="w-full max-w-3xl">
        <div class="mb-6 flex items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold">Workflow notes</h1>
            <Button
                v-if="!loading"
                label="Edit"
                icon="fa-solid fa-pen-to-square"
                text
                size="small"
                @click="editing = true"/>
        </div>

        <p v-if="error" class="mb-3 text-xs text-danger-text">{{ error }}</p>
        <div class="min-h-40 rounded-lg bg-raised/50 p-3">
            <p v-if="loading" class="text-faint">Loading…</p>
            <p v-else-if="!info" class="text-faint">No workflow notes yet.</p>
            <div
                v-else
                :class="['markdown-body', MARKDOWN_CLASS]"
                v-html="renderMarkdown(info)"/>
        </div>

        <MarkdownEditorDialog
            v-if="editing"
            :text="info"
            title="Edit workflow notes"
            :saving="saving"
            @save="save"
            @close="editing = false"/>
    </div>
</template>
