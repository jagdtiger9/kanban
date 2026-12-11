<script setup lang="ts">
import { computed } from 'vue'
import { useRouter } from 'vue-router'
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

function isMine(item: DailyCardItem): boolean {
    return item.executorId !== null && item.executorId === auth.user?.id
}

function formatDueDate(ymd: string): string {
    const date = fromYmd(ymd)
    return date === null ? ymd : date.toLocaleDateString(undefined, { day: 'numeric', month: 'short' })
}
</script>

<template>
    <p v-if="compact === true && !hasCards" class="text-sm text-faint">Nothing on your plate today.</p>
    <section v-for="group in visibleGroups" :key="group.key" class="space-y-2">
        <h2 class="text-xs font-semibold uppercase tracking-wide text-faint">
            {{ group.title }}<span v-if="compact === true"> ({{ group.items.length }})</span>
        </h2>
        <p v-if="group.items.length === 0" class="text-sm text-faint">{{ group.empty }}</p>
        <ul v-else class="space-y-1">
            <li v-for="item in shownItems(group)" :key="item.cardId">
                <button
                    type="button"
                    class="flex w-full cursor-pointer items-start gap-3 rounded-lg border border-line bg-panel/60 px-3 py-2 text-left transition-colors hover:bg-raised"
                    @click="openCard(item)">
                    <div class="min-w-0 flex-1">
                        <p class="font-medium text-strong">{{ item.cardTitle }}</p>
                        <span class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-faint">
                            <span
                                class="inline-flex items-center rounded-full border border-line px-2 py-0.5 text-muted">{{ item.projectName }}</span>
                            <span>{{ item.columnName }}</span>
                            <span v-if="item.dueDate !== null">due {{ formatDueDate(item.dueDate) }}</span>
                            <span
                                v-if="item.occurrenceTime !== null"
                                class="inline-flex items-center rounded-full bg-brand/15 px-2 py-0.5 text-brand-text">
                                {{ item.occurrenceTime }}
                            </span>
                            <span
                                v-if="item.occurrenceState === 'pending'"
                                class="inline-flex items-center rounded-full bg-warn/15 px-2 py-0.5 text-warn-text">
                                pending
                            </span>
                            <span v-if="isMine(item)" class="inline-flex items-center rounded-full bg-raised px-2 py-0.5 text-body">you</span>
                        </span>
                    </div>
                </button>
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
