<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import Button from 'primevue/button'
import { getDaily } from '../../api/daily'
import type { DailyPayload } from '../../api/daily'
import DailyTasksBlock from '../DailyTasksBlock.vue'
import HomeBlock from './HomeBlock.vue'

const daily = ref<DailyPayload | null>(null)
const loading = ref(false)
const error = ref<string | null>(null)

async function load(): Promise<void> {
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

// Due tasks plus recurring ones still waiting for this period.
const summary = computed(() => {
    const d = daily.value
    if (d === null) return ''
    const left = d.tasks.length + d.recurrentTasks.filter((task) => task.occurrenceState === 'pending').length
    return left === 0 ? 'nothing left' : `${left} to do`
})

onMounted(load)
</script>

<template>
    <HomeBlock title="Today" :summary="summary">
        <template #actions>
            <RouterLink :to="{ name: 'daily' }" class="text-sm text-brand-text hover:underline">Today view</RouterLink>
        </template>
        <div class="p-4">
            <div
                v-if="error"
                class="flex items-center justify-between gap-3 rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-sm text-danger-text">
                <span>{{ error }}</span>
                <Button
                    severity="secondary" text size="small" label="Retry" class="shrink-0"
                    @click="load"/>
            </div>
            <p v-else-if="daily === null" class="text-sm text-faint">Loading…</p>
            <DailyTasksBlock v-else :daily="daily" compact/>
        </div>
    </HomeBlock>
</template>
