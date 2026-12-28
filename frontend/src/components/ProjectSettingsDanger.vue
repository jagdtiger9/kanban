<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import { Divider } from 'primevue'
import Button from 'primevue/button'
import { useConfirm } from 'primevue/useconfirm'
import { ApiError } from '../api/client'
import { useAuthStore } from '../stores/auth'
import { useProjectsStore } from '../stores/projects'
import { isGlobalAdmin } from '../utils/roles'

const props = defineProps<{ id: string }>()

const router = useRouter()
const auth = useAuthStore()
const projects = useProjectsStore()
const confirm = useConfirm()

const project = computed(() => projects.projects.find((p) => p.id === props.id) ?? null)
// A project admin deletes only a board without cards; the server explains when it has some.
const canDelete = computed(() => project.value?.role === 'admin' || isGlobalAdmin(auth.user))
const error = ref<string | null>(null)

function ask(header: string, message: string, label: string, danger: boolean, action: () => Promise<void>): void {
    confirm.require({
        header,
        message,
        acceptProps: { label, severity: danger ? 'danger' : undefined },
        rejectProps: { label: 'Cancel', severity: 'secondary' },
        accept: async () => {
            error.value = null
            try {
                await action()
                await router.push({ name: 'board' })
            } catch (e) {
                error.value = e instanceof ApiError ? e.message : 'Something went wrong'
            }
        },
    })
}

function askArchive(): void {
    ask(
        'Archive project',
        `Archive “${project.value?.name}”? It disappears from the active list and can be restored later.`,
        'Archive',
        false,
        () => projects.archiveProject(props.id),
    )
}

function askDelete(): void {
    ask(
        'Delete project',
        `Permanently delete “${project.value?.name}”? This cannot be undone.`,
        'Delete',
        true,
        () => projects.deleteProject(props.id),
    )
}
</script>

<template>
    <div class="w-full max-w-sm">
        <h1 class="mb-6 text-2xl font-semibold">Danger zone</h1>

        <p v-if="error" class="mb-3 text-xs text-danger-text">{{ error }}</p>

        <p class="mb-2 text-body">Archive hides the project from the active list. It can be restored from the left column.</p>
        <Button severity="secondary" size="small" label="Archive project" @click="askArchive"/>

        <template v-if="canDelete">
            <Divider/>
            <p class="mb-2 text-body">Delete removes the project for good. A board with cards cannot be deleted: archive and delete its cards first.</p>
            <Button severity="danger" size="small" label="Delete project" @click="askDelete"/>
        </template>
    </div>
</template>
