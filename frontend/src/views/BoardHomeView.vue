<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import Button from 'primevue/button'
import { getDaily } from '../api/daily'
import type { DailyPayload } from '../api/daily'
import type { ProjectTemplateId } from '../api/projects'
import DailyTasksBlock from '../components/DailyTasksBlock.vue'
import NewsFeed from '../components/NewsFeed.vue'
import ProjectCreateDialog from '../components/ProjectCreateDialog.vue'
import ProjectTemplatesBlock from '../components/ProjectTemplatesBlock.vue'

const router = useRouter()

const daily = ref<DailyPayload | null>(null)
const loading = ref(false)
const error = ref<string | null>(null)
const createTemplate = ref<ProjectTemplateId | null>(null)

async function loadDaily(): Promise<void> {
    if (loading.value) return
    loading.value = true
    error.value = null
    try {
        daily.value = await getDaily()
    } catch (e) {
        error.value = e instanceof Error ? e.message : 'Failed to load the daily overview'
    } finally {
        loading.value = false
    }
}

onMounted(loadDaily)

function openCreate(id: ProjectTemplateId): void {
    createTemplate.value = id
}

function onCreated(id: string): void {
    void router.push({ name: 'project', params: { id } })
}
</script>

<template>
    <main class="flex min-w-0 flex-1 flex-col">
        <div class="border-b border-line px-4 py-3 sm:px-6 sm:py-4">
            <p class="text-lg text-muted">Keep your daily tasks flow in check.</p>
        </div>
        <div
            class="flex w-full min-h-0 max-w-7xl flex-1 flex-col gap-4 overflow-y-auto p-4 sm:p-6 lg:grid lg:grid-cols-12 lg:overflow-hidden">
            <section
                class="flex max-h-96 min-h-0 shrink-0 flex-col overflow-hidden rounded-xl border border-line bg-panel shadow-card lg:col-span-3 lg:max-h-none">
                <header class="flex items-center justify-between gap-2 border-b border-line px-4 py-3">
                    <h2 class="font-semibold">Today</h2>
                    <RouterLink to="/daily" class="text-brand-text hover:underline">Today view</RouterLink>
                </header>
                <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-4">
                    <div
                        v-if="error"
                        class="flex items-center justify-between gap-3 rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-sm text-danger-text">
                        <span>{{ error }}</span>
                        <Button
                            severity="secondary" text size="small" label="Retry" class="shrink-0"
                            @click="loadDaily"/>
                    </div>
                    <p v-else-if="daily === null" class="text-sm text-faint">Loading…</p>
                    <DailyTasksBlock v-else :daily="daily" compact/>
                </div>
            </section>
            <section
                class="flex max-h-96 min-h-0 shrink-0 flex-col overflow-hidden rounded-xl border border-line bg-panel shadow-card lg:col-span-3 lg:max-h-none">
                <header class="border-b border-line px-4 py-3">
                    <h2 class="font-semibold">Start new project</h2>
                </header>
                <div class="min-h-0 flex-1 space-y-4 overflow-y-auto p-4">
                    <ProjectTemplatesBlock @select="openCreate"/>
                </div>
            </section>
            <section
                class="flex h-120 min-h-0 shrink-0 flex-col overflow-hidden rounded-xl border border-line bg-panel shadow-card lg:col-span-6 lg:h-auto">
                <header class="border-b border-line px-4 py-3">
                    <h2 class="font-semibold">Feed</h2>
                </header>
                <NewsFeed class="min-h-0 flex-1"/>
            </section>
        </div>
        <p class="shrink-0 border-t border-line px-4 py-2 text-sm sm:px-6">
            <RouterLink :to="{ name: 'homeNew' }" class="text-brand-text hover:underline">New home page</RouterLink>
        </p>
        <ProjectCreateDialog
            v-if="createTemplate !== null"
            :template="createTemplate"
            @close="createTemplate = null"
            @created="onCreated"/>
    </main>
</template>
