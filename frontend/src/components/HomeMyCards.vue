<script setup lang="ts">
import { computed, onMounted } from 'vue'
import type { MyCardItem } from '../api/daily'
import { useMyCardsStore } from '../stores/myCards'
import HomeCardRow from './HomeCardRow.vue'
import type { DueTone } from './HomeCardRow.vue'

const NO_DUE_SHOWN = 3

const myCards = useMyCardsStore()

interface Group {
    key: string
    title: string
    titleClass: string
    tone: DueTone
    cards: MyCardItem[]
    more: number
}

const groups = computed<Group[]>(() => {
    const page = myCards.page
    if (page === null) return []
    const list: Group[] = [
        { key: 'overdue', title: 'Overdue', titleClass: 'text-danger-text', tone: 'danger', cards: page.overdue, more: 0 },
        { key: 'today', title: 'Today', titleClass: 'text-warn-text', tone: 'warn', cards: page.today, more: 0 },
        { key: 'week', title: 'This week', titleClass: 'text-faint', tone: 'muted', cards: page.week, more: 0 },
        {
            key: 'noDue',
            title: 'No due date',
            titleClass: 'text-faint',
            tone: 'faint',
            cards: page.noDue.slice(0, NO_DUE_SHOWN),
            more: Math.max(0, page.noDue.length - NO_DUE_SHOWN),
        },
    ]
    return list.filter((group) => group.cards.length > 0)
})

const counters = computed(() => {
    const page = myCards.page
    return page === null ? null : { overdue: page.overdue.length, today: page.today.length, week: page.week.length }
})

onMounted(myCards.load)
</script>

<template>
    <section class="flex min-w-0 flex-col overflow-hidden rounded-xl border border-line bg-panel shadow-card">
        <header class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 border-b border-line px-4 py-3">
            <h2 class="font-semibold text-strong">My cards</h2>
            <RouterLink :to="{ name: 'myCards' }" class="text-sm text-brand-text hover:underline">All my cards</RouterLink>
            <p v-if="counters" class="w-full text-xs text-muted">
                <span class="text-danger-text">Overdue {{ counters.overdue }}</span> ·
                <span class="text-warn-text">Today {{ counters.today }}</span> ·
                This week {{ counters.week }}
            </p>
        </header>

        <p v-if="myCards.error" class="px-4 py-3 text-sm text-danger-text">{{ myCards.error }}</p>
        <p v-else-if="myCards.page === null" class="px-4 py-3 text-faint">Loading…</p>
        <p v-else-if="groups.length === 0" class="px-4 py-3 text-faint">Nothing assigned to you. Enjoy the quiet.</p>
        <div v-else class="py-1">
            <div v-for="group in groups" :key="group.key">
                <h3 class="px-4 pt-3 pb-1 text-xs font-semibold uppercase tracking-wider" :class="group.titleClass">{{ group.title }}</h3>
                <ul>
                    <HomeCardRow
                        v-for="card in group.cards"
                        :key="card.cardId"
                        :card="card"
                        :today="myCards.page?.date ?? ''"
                        :tone="group.tone"/>
                </ul>
                <RouterLink
                    v-if="group.more > 0"
                    :to="{ name: 'myCards' }"
                    class="block px-4 py-2 text-sm text-brand-text hover:underline">All ({{ group.more }} more)</RouterLink>
            </div>
        </div>
    </section>
</template>
