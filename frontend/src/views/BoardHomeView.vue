<script setup lang="ts">
import { onMounted, ref } from 'vue'
import Button from 'primevue/button'
import { getDaily } from '../api/daily'
import type { DailyPayload } from '../api/daily'
import DailyTasksBlock from '../components/DailyTasksBlock.vue'
import NewsFeed from '../components/NewsFeed.vue'

const daily = ref<DailyPayload | null>(null)
const loading = ref(false)
const error = ref<string | null>(null)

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
</script>

<template>
    <main class="flex min-w-0 flex-1 flex-col">
        <div class="border-b border-line px-4 py-3 sm:px-6 sm:py-4">
<!--            <h1 class="text-xl font-semibold sm:text-2xl">Home</h1>-->
            <p class="mt-1 text-muted">Keep your daily tasks flow in check - one sweep at a time.</p>
        </div>
        <div class="flex min-h-0 flex-1 flex-col lg:flex-row">
            <section class="flex max-h-96 min-h-0 shrink-0 flex-col border-b border-line lg:max-h-none lg:w-80 lg:border-r lg:border-b-0">
                <header class="flex items-center justify-between gap-2 border-b border-line px-4 py-3">
                    <h2 class="text-sm font-semibold">Today</h2>
                    <RouterLink to="/daily" class="text-xs text-brand-text hover:underline">Daily view</RouterLink>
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
            <NewsFeed/>
        </div>
    </main>
</template>
