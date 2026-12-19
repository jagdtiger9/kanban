<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import Button from 'primevue/button'
import { useConfirm } from 'primevue/useconfirm'
import { ApiError } from '../api/client'
import type { ProjectPayload } from '../api/projects'
import MembersDialog from './MembersDialog.vue'
import ProjectCreateDialog from './ProjectCreateDialog.vue'
import ProjectInfoDialog from './ProjectInfoDialog.vue'
import ProjectListItem from './ProjectListItem.vue'
import RenameProjectDialog from './RenameProjectDialog.vue'
import { useAuthStore } from '../stores/auth'
import { useProjectsStore } from '../stores/projects'
import { useUiStore } from '../stores/ui'
import { isGlobalAdmin } from '../utils/roles'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const projects = useProjectsStore()
const ui = useUiStore()
const confirm = useConfirm()

const isAdmin = computed(() => isGlobalAdmin(auth.user))

const showCreate = ref(false)
const renameTarget = ref<ProjectPayload | null>(null)
const membersTarget = ref<ProjectPayload | null>(null)
const infoTarget = ref<ProjectPayload | null>(null)
const actionError = ref<string | null>(null)
const projectsCollapsed = ref(true)

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') ui.closeSidebar()
}

watch(
    () => route.fullPath,
    () => {
        ui.closeSidebar()
    },
)

watch(membersTarget, (target) => {
    if (target === null) {
        projects.fetchProjects()
    }
})

onMounted(() => {
    document.addEventListener('keydown', onKeydown)
})

onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKeydown)
})

function onCreated(id: string): void {
    router.push({ name: 'project', params: { id } })
}

interface ConfirmOptions {
    header: string
    message: string
    acceptLabel: string
    danger: boolean
    action: () => Promise<void> | void
}

function ask(options: ConfirmOptions): void {
    confirm.require({
        header: options.header,
        message: options.message,
        acceptProps: { label: options.acceptLabel, severity: options.danger ? 'danger' : undefined },
        rejectProps: { label: 'Cancel', severity: 'secondary' },
        accept: async () => {
            actionError.value = null
            try {
                await options.action()
            } catch (e) {
                actionError.value = e instanceof ApiError ? e.message : 'Something went wrong'
            }
        },
    })
}

function askArchive(project: ProjectPayload): void {
    ask({
        header: 'Archive project',
        message: `Archive “${project.name}”? It disappears from the active list and can be restored later.`,
        acceptLabel: 'Archive',
        danger: false,
        action: () => projects.archiveProject(project.id),
    })
}

function askRestore(project: ProjectPayload): void {
    ask({
        header: 'Restore project',
        message: `Restore “${project.name}”?`,
        acceptLabel: 'Restore',
        danger: false,
        action: () => projects.restoreProject(project.id),
    })
}

function askDelete(project: ProjectPayload): void {
    ask({
        header: 'Delete project',
        message: `Permanently delete “${project.name}”? This cannot be undone.`,
        acceptLabel: 'Delete',
        danger: true,
        action: async () => {
            await projects.deleteProject(project.id)
            if (route.name === 'project' && route.params.id === project.id) {
                router.push({ name: 'board' })
            }
        },
    })
}

async function onFavourite(project: ProjectPayload, isFavourite: boolean): Promise<void> {
    actionError.value = null
    try {
        await projects.toggleFavourite(project.id, isFavourite)
    } catch (e) {
        actionError.value = e instanceof ApiError ? e.message : 'Something went wrong'
    }
}
</script>

<template>
    <div v-if="ui.sidebarOpen" @click="ui.closeSidebar()"
         class="fixed inset-0 z-30 bg-black/60 lg:hidden"/>
    <aside
        id="app-drawer"
        class="fixed inset-y-0 left-0 z-40 flex w-72 max-w-[calc(100vw-3rem)] shrink-0 flex-col gap-4 overflow-y-auto border-r border-line bg-panel p-4 transition-transform duration-200 lg:static lg:z-auto lg:w-60 lg:bg-panel/40"
        :class="{ 'max-lg:-translate-x-full': !ui.sidebarOpen }">
        <div class="flex items-center justify-between lg:hidden">
            <h2 class="text-xs font-semibold uppercase tracking-wider text-faint">Menu</h2>
            <Button
                @click="ui.closeSidebar()"
                aria-label="Close menu" severity="secondary" text size="small" label="✕"/>
        </div>

        <ul v-if="projects.favouriteProjects.length > 0" class="space-y-0.5">
            <ProjectListItem
                v-for="project in projects.favouriteProjects"
                :key="project.id"
                :project="project"
                :can-delete="isAdmin"
                @favourite="onFavourite(project, $event)"
                @members="membersTarget = project"
                @info="infoTarget = project"
                @rename="renameTarget = project"
                @archive="askArchive(project)"
                @delete="askDelete(project)"/>
        </ul>

        <div class="flex items-center justify-between">
            <button
                type="button"
                class="flex cursor-pointer items-center gap-1.5 font-semibold text-muted hover:text-body"
                :aria-expanded="!projectsCollapsed" aria-controls="other-projects"
                @click="projectsCollapsed = !projectsCollapsed">
                <span class="w-4 text-base leading-none">{{ projectsCollapsed ? '▸' : '▾' }}</span>
                Projects
            </button>
            <Button
                aria-label="New project"
                severity="secondary"
                text
                size="small"
                label="+ New"
                @click="showCreate = true"/>
        </div>

        <p v-if="actionError"
           class="rounded-lg border border-danger/40 bg-danger/10 px-2 py-1.5 text-xs text-danger-text">
            {{ actionError }}
        </p>

        <p v-if="projects.error"
           class="rounded-lg border border-danger/40 bg-danger/10 px-2 py-1.5 text-xs text-danger-text">
            {{ projects.error }}
            <Button
                severity="secondary"
                text
                size="small"
                class="mt-1"
                label="Retry"
                @click="projects.fetchProjects()"/>
        </p>
        <p v-else-if="!projects.initialized" class="text-faint">Loading…</p>
        <template v-else>
            <ul v-show="!projectsCollapsed" id="other-projects" class="space-y-0.5">
                <ProjectListItem
                    v-for="project in projects.otherProjects"
                    :key="project.id"
                    :project="project"
                    :can-delete="isAdmin"
                    @favourite="onFavourite(project, $event)"
                    @members="membersTarget = project"
                    @info="infoTarget = project"
                    @rename="renameTarget = project"
                    @archive="askArchive(project)"
                    @delete="askDelete(project)"/>
            </ul>
            <div v-if="projects.activeProjects.length === 0"
                 class="rounded-lg border border-dashed border-line-strong px-3text-center">
                <p class="text-faint">No projects yet.</p>
                <Button
                    text
                    size="small"
                    class="mt-1"
                    label="Create your first project"
                    @click="showCreate = true"/>
            </div>
        </template>

        <template v-if="projects.archivedProjects.length > 0">
            <h2 class="text-xs font-semibold uppercase tracking-wider text-faint">Archived</h2>
            <ul class="space-y-0.5">
                <li v-for="project in projects.archivedProjects"
                    :key="project.id"
                    class="flex items-center rounded-lg px-2 py-1.5 hover:bg-raised">
                    <span class="min-w-0 flex-1 truncate text-faint">{{ project.name }}</span>
                    <Button
                        severity="secondary"
                        text
                        size="small"
                        label="Restore"
                        @click="askRestore(project)"/>
                </li>
            </ul>
        </template>

        <RouterLink
            to="/daily"
            class="text-body transition-colors hover:border-line-emphasis hover:text-strong">
            Today
        </RouterLink>

    </aside>

    <ProjectCreateDialog v-if="showCreate" @close="showCreate = false" @created="onCreated"/>
    <RenameProjectDialog
        v-if="renameTarget"
        :project-id="renameTarget.id"
        :initial-name="renameTarget.name"
        @close="renameTarget = null"/>
    <MembersDialog v-if="membersTarget" :project-id="membersTarget.id" @close="membersTarget = null"/>
    <ProjectInfoDialog v-if="infoTarget" :project-id="infoTarget.id" @close="infoTarget = null"/>
</template>
