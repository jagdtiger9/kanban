<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import Button from 'primevue/button'
import { getDaily } from '../api/daily'
import type { DailyPayload } from '../api/daily'
import { markUserEventSeen } from '../api/userEvents'
import type { UserEventItem } from '../api/userEvents'
import DailyTasksBlock from '../components/DailyTasksBlock.vue'
import { useDateTime } from '../composables/useDateTime'
import { useUserEventsStore } from '../stores/userEvents'
import { fromYmd } from '../utils/dates'
import { userEventVerb } from '../utils/userEventVerbs'

const router = useRouter()
const events = useUserEventsStore()
const { relativeTime } = useDateTime()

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

onMounted(load)

const todayLabel = computed<string>(() => {
    const date = fromYmd(daily.value?.date ?? null)
    return date === null
        ? ''
        : date.toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'long' })
})

function openEvent(item: UserEventItem): void {
    if (item.projectId === null) return
    item.seenAt = new Date().toISOString()
    if (events.items.some((candidate) => candidate.id === item.id)) {
        void events.markItemSeen(item.id)
    } else {
        // The daily feed can contain events outside the drawer's first page.
        void markUserEventSeen(item.id).catch(() => {
            // Best effort: the next load restores the server-side state.
        })
    }
    void router.push({
        name: 'project',
        params: { id: item.projectId },
        query: item.cardId !== null ? { card: item.cardId } : {},
    })
}
</script>

<template>
    <main class="flex flex-1 flex-col items-center overflow-y-auto p-6">
        <div class="w-full max-w-3xl space-y-6">
            <div>
                <h1 class="text-2xl font-semibold">Daily</h1>
                <p class="mt-1 text-sm text-muted">
                    <template v-if="todayLabel !== ''">Everything on your plate for {{ todayLabel }}.</template>
                    <template v-else>Everything on your plate today.</template>
                </p>
            </div>

            <p v-if="error" class="rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-sm text-danger-text">
                {{ error }}
                <Button severity="secondary" text size="small" class="mt-1" label="Retry" @click="load"/>
            </p>
            <p v-else-if="daily === null" class="text-sm text-faint">Loading…</p>
            <template v-else>
                <section class="space-y-2">
                    <h2 class="text-xs font-semibold uppercase tracking-wide text-faint">New events</h2>
                    <p v-if="daily.events.length === 0" class="text-sm text-faint">No unseen events — you're all caught up.</p>
                    <ul v-else class="space-y-1">
                        <li v-for="item in daily.events" :key="item.id" class="flex items-start gap-2">
                            <span
                                class="mt-2.5 size-2 shrink-0 rounded-full"
                                :class="item.seenAt === null ? 'bg-warn' : 'bg-transparent'"/>
                            <button
                                type="button"
                                class="min-w-0 flex-1 cursor-pointer rounded-lg px-2 py-2 text-left transition-colors hover:bg-raised"
                                :class="item.seenAt === null ? 'bg-raised/60' : ''"
                                @click="openEvent(item)">
                                <span class="block text-sm leading-snug text-body">
                                    <span class="font-medium text-strong">{{ item.actorName ?? 'Someone' }}</span>
                                    {{ userEventVerb(item) }}
                                </span>
                                <span class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-faint">
                                    <span
                                        v-if="item.projectName !== null"
                                        class="inline-flex items-center gap-1 rounded-full bg-brand/15 px-2 py-0.5 font-medium text-brand-text">
                                        <i class="fa-solid fa-folder text-[0.625rem]" aria-hidden="true"/>
                                        {{ item.projectName }}
                                    </span>
                                    {{ relativeTime(item.occurredOn) }}
                                </span>
                            </button>
                        </li>
                    </ul>
                </section>

                <DailyTasksBlock :daily="daily"/>
            </template>
        </div>
    </main>
</template>
