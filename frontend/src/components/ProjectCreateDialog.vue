<script setup lang="ts">
import { computed, ref } from 'vue'
import Button from 'primevue/button'
import InputText from 'primevue/inputtext'
import { ApiError } from '../api/client'
import type { ProjectTemplateId } from '../api/projects'
import { useProjectsStore } from '../stores/projects'
import { PROJECT_TEMPLATES } from '../utils/projectTemplates'
import Modal from './Modal.vue'

const props = defineProps<{ template?: ProjectTemplateId }>()

const emit = defineEmits<{ close: []; created: [id: string] }>()

const projects = useProjectsStore()

const name = ref('')
const error = ref<string | null>(null)
const submitting = ref(false)

const templateInfo = computed(() =>
    props.template === undefined ? null : PROJECT_TEMPLATES.find((t) => t.id === props.template) ?? null,
)

async function submit(): Promise<void> {
    error.value = null
    submitting.value = true
    try {
        const project = await projects.createProject(name.value, props.template)
        emit('created', project.id)
        emit('close')
    } catch (e) {
        error.value = e instanceof ApiError ? e.message : 'Something went wrong'
    } finally {
        submitting.value = false
    }
}
</script>

<template>
    <Modal @close="emit('close')">
        <template #title>New project</template>
        <form class="space-y-4" @submit.prevent="submit">
            <p v-if="error" class="rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-danger-text">
                {{ error }}
            </p>
            <div v-if="templateInfo" class="flex items-start gap-3 rounded-lg border border-line bg-panel/60 px-3 py-2">
                <i class="mt-0.5 text-muted" :class="templateInfo.icon" aria-hidden="true"></i>
                <span class="min-w-0 flex-1">
                    <span class="block font-medium text-strong">{{ templateInfo.title }}</span>
                    <span class="block text-xs text-faint">{{ templateInfo.description }}</span>
                </span>
            </div>
            <div>
                <label for="project-name" class="mb-1 block font-medium text-body">Name</label>
                <InputText id="project-name" v-model="name" autofocus placeholder="e.g. Website redesign" class="w-full"/>
            </div>
            <div class="flex justify-end gap-2">
                <Button severity="secondary" label="Cancel" @click="emit('close')"/>
                <Button type="submit" label="Create" :disabled="submitting"/>
            </div>
        </form>
    </Modal>
</template>
