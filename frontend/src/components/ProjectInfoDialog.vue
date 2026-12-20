<script setup lang="ts">
import { onMounted, ref } from 'vue'
import Button from 'primevue/button'
import * as projectsApi from '../api/projects'
import { MARKDOWN_CLASS, renderMarkdown } from '../utils/markdown'
import Modal from './Modal.vue'

const props = defineProps<{ projectId: string }>()

const emit = defineEmits<{ close: [] }>()

const loading = ref(true)
const error = ref(false)
const info = ref('')

onMounted(async () => {
    try {
        info.value = (await projectsApi.getProject(props.projectId)).project.info
    } catch {
        error.value = true
    } finally {
        loading.value = false
    }
})
</script>

<template>
    <Modal size="lg" @close="emit('close')">
        <template #title>Workflow notes</template>

        <div class="max-h-[60vh] min-h-40 overflow-y-auto rounded-lg bg-raised/50 p-3">
            <p v-if="loading" class="text-faint">Loading…</p>
            <p v-else-if="error" class="text-danger-text">Failed to load workflow notes.</p>
            <p v-else-if="!info" class="text-faint">No workflow notes yet.</p>
            <div
                v-else
                :class="['markdown-body', MARKDOWN_CLASS]"
                v-html="renderMarkdown(info)"/>
        </div>

        <div class="mt-5 flex justify-end">
            <Button severity="secondary" label="Close" size="small" @click="emit('close')"/>
        </div>
    </Modal>
</template>
