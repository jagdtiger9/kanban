<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import Button from 'primevue/button'
import { useConfirm } from 'primevue/useconfirm'
import { ApiError } from '../api/client'
import type { ProjectPayload } from '../api/projects'
import { useMyCardsStore } from '../stores/myCards'
import { useProjectsStore } from '../stores/projects'
import HomeBoardTile from './HomeBoardTile.vue'
import ProjectCreateDialog from './ProjectCreateDialog.vue'

const router = useRouter()
const projects = useProjectsStore()
const myCards = useMyCardsStore()
const confirm = useConfirm()

const showAll = ref(false)
const showArchive = ref(false)
const creating = ref(false)
const error = ref<string | null>(null)

// Favourites first; the rest behind "All". No favourites yet — show everything.
const shown = computed<ProjectPayload[]>(() =>
    showAll.value || projects.favouriteProjects.length === 0
        ? [...projects.favouriteProjects, ...projects.otherProjects]
        : projects.favouriteProjects,
)
const hiddenCount = computed(() =>
    projects.favouriteProjects.length === 0 ? 0 : projects.otherProjects.length,
)

function askRestore(project: ProjectPayload): void {
    confirm.require({
        header: 'Restore project',
        message: `Restore “${project.name}”?`,
        acceptProps: { label: 'Restore' },
        rejectProps: { label: 'Cancel', severity: 'secondary' },
        accept: async () => {
            error.value = null
            try {
                await projects.restoreProject(project.id)
            } catch (e) {
                error.value = e instanceof ApiError ? e.message : 'Something went wrong'
            }
        },
    })
}

function onCreated(id: string): void {
    void router.push({ name: 'project', params: { id } })
}
</script>

<template>
    <section class="flex flex-col gap-3">
        <header class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="font-semibold text-strong">My boards</h2>
            <div class="flex items-center gap-1">
                <Button
                    v-if="hiddenCount > 0"
                    severity="secondary" text size="small"
                    :label="showAll ? 'Favourites only' : `All (${hiddenCount} more)`"
                    @click="showAll = !showAll"/>
                <Button size="small" icon="fa-solid fa-plus" label="New" @click="creating = true"/>
            </div>
        </header>

        <p v-if="error" class="text-sm text-danger-text">{{ error }}</p>
        <p v-if="!projects.initialized" class="text-faint">Loading…</p>
        <p v-else-if="shown.length === 0" class="text-faint">No boards yet — create the first one.</p>
        <div v-else class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <HomeBoardTile
                v-for="project in shown"
                :key="project.id"
                :project="project"
                :mine="myCards.countByProject[project.id] ?? 0"/>
        </div>

        <div v-if="projects.archivedProjects.length > 0">
            <button
                type="button"
                class="cursor-pointer text-sm text-muted hover:text-body"
                :aria-expanded="showArchive"
                @click="showArchive = !showArchive">
                {{ showArchive ? '▾' : '▸' }} Archive ({{ projects.archivedProjects.length }})
            </button>
            <ul v-if="showArchive" class="mt-2 space-y-0.5">
                <li
                    v-for="project in projects.archivedProjects"
                    :key="project.id"
                    class="flex items-center gap-2 rounded-lg px-2 py-1 hover:bg-raised">
                    <span class="min-w-0 flex-1 truncate text-faint">{{ project.name }}</span>
                    <Button severity="secondary" text size="small" label="Restore" @click="askRestore(project)"/>
                </li>
            </ul>
        </div>

        <ProjectCreateDialog v-if="creating" @close="creating = false" @created="onCreated"/>
    </section>
</template>
