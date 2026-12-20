<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import Select from 'primevue/select'
import { ApiError } from '../api/client'
import { getMyCards } from '../api/daily'
import type { MyCardItem, MyCardsPayload, MyCardsView } from '../api/daily'
import HomeCardRow from './HomeCardRow.vue'
import type { DueTone } from './HomeCardRow.vue'

const props = defineProps<{ view: MyCardsView; title: string }>()

const page = ref<MyCardsPayload | null>(null)
const error = ref<string | null>(null)
const projectId = ref<string | null>(null)

async function load(): Promise<void> {
    page.value = null
    error.value = null
    try {
        page.value = await getMyCards(props.view)
    } catch (e) {
        error.value = e instanceof ApiError ? e.message : 'Failed to load cards'
    }
}

function filtered(cards: MyCardItem[]): MyCardItem[] {
    return projectId.value === null ? cards : cards.filter((card) => card.projectId === projectId.value)
}

const all = computed<MyCardItem[]>(() => {
    const p = page.value
    return p === null ? [] : [...p.overdue, ...p.today, ...p.week, ...p.later, ...p.noDue, ...p.cards]
})

// Board filter offers only boards that have cards in this slice.
const boards = computed(() => {
    const byId = new Map<string, string>()
    for (const card of all.value) byId.set(card.projectId, card.projectName)
    return [...byId].map(([id, name]) => ({ id, name })).sort((a, b) => a.name.localeCompare(b.name))
})

interface Group {
    key: string
    title: string
    titleClass: string
    tone: DueTone
    cards: MyCardItem[]
}

const groups = computed<Group[]>(() => {
    const p = page.value
    if (p === null) return []
    const list: Group[] = [
        { key: 'overdue', title: 'Overdue', titleClass: 'text-danger-text', tone: 'danger', cards: filtered(p.overdue) },
        { key: 'today', title: 'Today', titleClass: 'text-warn-text', tone: 'warn', cards: filtered(p.today) },
        { key: 'week', title: 'This week', titleClass: 'text-faint', tone: 'muted', cards: filtered(p.week) },
        { key: 'later', title: 'Later', titleClass: 'text-faint', tone: 'muted', cards: filtered(p.later) },
        { key: 'noDue', title: 'No due date', titleClass: 'text-faint', tone: 'faint', cards: filtered(p.noDue) },
        { key: 'cards', title: '', titleClass: '', tone: 'muted', cards: filtered(p.cards) },
    ]
    return list.filter((group) => group.cards.length > 0)
})

watch(() => props.view, () => {
    projectId.value = null
    void load()
}, { immediate: true })
</script>

<template>
    <div class="w-full max-w-3xl">
        <header class="mb-6 flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold">{{ title }}</h1>
            <Select
                v-if="boards.length > 1"
                v-model="projectId"
                :options="boards"
                option-label="name"
                option-value="id"
                placeholder="All boards"
                show-clear
                size="small"
                class="w-56"/>
        </header>

        <p v-if="error" class="text-sm text-danger-text">{{ error }}</p>
        <p v-else-if="page === null" class="text-faint">Loading…</p>
        <p v-else-if="groups.length === 0" class="text-faint">No cards here.</p>
        <div v-else class="flex flex-col gap-6">
            <section v-for="group in groups" :key="group.key">
                <h2 v-if="group.title" class="mb-2 text-xs font-semibold uppercase tracking-wider" :class="group.titleClass">
                    {{ group.title }} · {{ group.cards.length }}
                </h2>
                <ul class="flex flex-col gap-2">
                    <HomeCardRow
                        v-for="card in group.cards"
                        :key="card.cardId"
                        :card="card"
                        :today="page.date"
                        :tone="group.tone"
                        show-roles
                        boxed/>
                </ul>
            </section>
        </div>
    </div>
</template>
