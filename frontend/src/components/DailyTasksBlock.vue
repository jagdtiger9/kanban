<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import { completeCard, uncompleteCard } from '../api/board'
import type { OccurrenceState } from '../api/board'
import type { DailyCardItem, DailyPayload } from '../api/daily'
import { useAuthStore } from '../stores/auth'
import { fromYmd } from '../utils/dates'

interface DailyCardGroup {
    key: string
    title: string
    items: DailyCardItem[]
    empty: string
}

const COMPACT_LIMIT = 5

const props = defineProps<{ daily: DailyPayload; compact?: boolean }>()
const router = useRouter()
const auth = useAuthStore()

const groups = computed<DailyCardGroup[]>(() => [
    {
        key: 'tasks',
        title: 'Tasks',
        items: props.daily.tasks,
        empty: 'No tasks for today. Open a column menu on a board and pick Off / All / Assigned under Daily tasks.',
    },
    {
        key: 'recurrent',
        title: 'Recurrent tasks',
        items: props.daily.recurrentTasks,
        empty: 'Nothing recurring is pending right now.',
    },
    {
        key: 'stickers',
        title: 'Stickers',
        items: props.daily.stickers,
        empty: 'No active stickers.',
    },
])

const visibleGroups = computed<DailyCardGroup[]>(() =>
    props.compact === true
        ? groups.value.filter((group) => group.items.length > 0)
        : groups.value,
)

const hasCards = computed<boolean>(() => groups.value.some((group) => group.items.length > 0))

function shownItems(group: DailyCardGroup): DailyCardItem[] {
    return props.compact === true ? group.items.slice(0, COMPACT_LIMIT) : group.items
}

function openCard(item: DailyCardItem): void {
    void router.push({
        name: 'project',
        params: { id: item.projectId },
        query: { card: item.cardId },
    })
}

const toggleError = ref<string | null>(null)
const savingCards = new Set<string>()

function canToggle(item: DailyCardItem): boolean {
    return item.executorId === null || item.executorId === auth.user?.id
}

function occurrenceTimeTitle(item: DailyCardItem): string {
    return item.occurrenceTime ?? ''
}

function occurrenceTitle(item: DailyCardItem): string {
    const period = item.occurrencePeriod ?? ''
    if (item.occurrenceState === 'pending') {
        return canToggle(item)
            ? `Mark completed for ${period}`
            : `Waiting to be completed for ${period}`
    }
    return canToggle(item) ? 'Mark uncompleted' : `Completed for ${period}`
}

function itemsByCard(cardId: string): DailyCardItem[] {
    return [...props.daily.tasks, ...props.daily.recurrentTasks]
        .filter((candidate) => candidate.cardId === cardId && candidate.occurrenceState !== null)
}

async function toggleOccurrence(item: DailyCardItem): Promise<void> {
    const state = item.occurrenceState
    if (state === null || !canToggle(item) || savingCards.has(item.cardId)) return
    const next: OccurrenceState = state === 'pending' ? 'completed' : 'pending'
    const previous = itemsByCard(item.cardId)
        .map((candidate) => [candidate, candidate.occurrenceState] as const)
    toggleError.value = null
    for (const [candidate] of previous) candidate.occurrenceState = next
    savingCards.add(item.cardId)
    try {
        if (next === 'completed') await completeCard(item.cardId)
        else await uncompleteCard(item.cardId)
    } catch (e) {
        for (const [candidate, previousState] of previous) candidate.occurrenceState = previousState
        toggleError.value = e instanceof Error ? e.message : 'Failed to update occurrence'
    } finally {
        savingCards.delete(item.cardId)
    }
}

function formatDueDate(ymd: string): string {
    const date = fromYmd(ymd)
    return date === null ? ymd : date.toLocaleDateString(undefined, { day: 'numeric', month: 'short' })
}
</script>

<template>
    <p v-if="compact === true && !hasCards" class="text-sm text-faint">Nothing on your plate today.</p>
    <p v-if="toggleError !== null" class="rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-sm text-danger-text">
        {{ toggleError }}
    </p>
    <section v-for="group in visibleGroups" :key="group.key" class="space-y-2">
        <h2 class="text-xs font-semibold uppercase tracking-wide text-faint">
            {{ group.title }}<span v-if="compact === true"> ({{ group.items.length }})</span>
        </h2>
        <p v-if="group.items.length === 0" class="text-sm text-faint">{{ group.empty }}</p>
        <ul v-else class="space-y-1">
            <li v-for="item in shownItems(group)" :key="item.cardId">
                <div class="flex flex-col gap-1 w-full rounded-lg border bg-panel/60 transition-colors hover:bg-raised">
                    <button
                        type="button"
                        class="min-w-0 flex-1 cursor-pointer text-left line-clamp-3 p-2"
                        @click="openCard(item)">
                        <p class="font-medium" :class="item.occurrenceState === 'completed' ? 'line-through text-muted' : 'text-strong'">
                            {{ item.cardTitle }}
                        </p>
                    </button>
                    <div class="flex justify-between items-start p-2 pt-0">
                        <button
                            type="button"
                            class="min-w-0 flex-1 cursor-pointer rounded-lg text-left"
                            @click="openCard(item)">
                            <span class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-faint">
                                <span
                                    class="inline-flex items-center gap-1 rounded-full bg-brand/15 px-2 py-0.5 font-medium text-brand-text">
                                    <i class="fa-solid fa-folder text-[0.625rem]" aria-hidden="true"/>
                                    {{ item.projectName }}
                                </span>
                                <span
                                    class="inline-flex items-center gap-1 rounded-full border border-line-strong bg-raised px-2 py-0.5 font-medium text-body">
                                    <i class="fa-solid fa-table-columns text-[0.625rem]" aria-hidden="true"/>
                                    {{ item.columnName }}
                                </span>
                                <span v-if="item.dueDate !== null">due {{ formatDueDate(item.dueDate) }}</span>
                            </span>
                        </button>

                        <div
                            v-if="item.occurrenceState !== null && item.occurrenceTime !== null"
                            class="flex shrink-0 items-center gap-1">
                            <span
                                class="occurrence-time-chip mt-0.5 shrink-0 rounded-full bg-brand/15 px-1.5 py-0.5 text-xs font-semibold text-brand-text"
                                :title="occurrenceTimeTitle(item)"
                                :aria-label="occurrenceTimeTitle(item)"
                                @click.stop="toggleOccurrence(item)">
                                {{ item.occurrenceTime }}
                            </span>
                            <button
                                v-if="canToggle(item)"
                                type="button"
                                class="occurrence-pill mt-0.5 shrink-0 cursor-pointer rounded-full px-1.5 py-0.5 text-sm font-semibold"
                                :class="item.occurrenceState === 'pending' ? 'bg-brand/15 text-brand-text' : 'bg-active text-muted'"
                                :title="occurrenceTitle(item)"
                                :aria-label="occurrenceTitle(item)"
                                @click.stop="toggleOccurrence(item)">
                                <i :class="item.occurrenceState === 'pending' ? 'fa-regular fa-circle-check' : 'fa-solid fa-circle-check'" aria-hidden="true"/>
                            </button>
                            <span
                                v-else
                                class="occurrence-pill mt-0.5 shrink-0 rounded-full px-1.5 py-0.5 text-sm font-semibold"
                                :class="item.occurrenceState === 'pending' ? 'bg-brand/15 text-brand-text' : 'bg-active text-muted'"
                                :title="occurrenceTitle(item)"
                                :aria-label="occurrenceTitle(item)">
                                <i :class="item.occurrenceState === 'pending' ? 'fa-regular fa-circle-check' : 'fa-solid fa-circle-check'" aria-hidden="true"/>
                            </span>
                        </div>
                    </div>
                </div>
            </li>
        </ul>
        <RouterLink
            v-if="compact === true && group.items.length > COMPACT_LIMIT"
            to="/daily"
            class="inline-block text-xs text-brand-text hover:underline">
            View all
        </RouterLink>
    </section>
</template>
