<script setup lang="ts">
import { computed, onMounted } from 'vue'
import type { MyCardItem } from '../../api/daily'
import { useMyCardsStore } from './useMyCards'
import HomeBlock from './HomeBlock.vue'
import type { SummaryTone } from './HomeBlock.vue'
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

const summary = computed<{ text: string; tone: SummaryTone }>(() => {
    const page = myCards.page
    if (page === null) return { text: '', tone: 'muted' }
    const parts: string[] = []
    if (page.overdue.length > 0) parts.push(`${page.overdue.length} overdue`)
    if (page.today.length > 0) parts.push(`${page.today.length} today`)
    if (page.week.length > 0) parts.push(`${page.week.length} this week`)
    if (parts.length === 0) return { text: 'nothing due soon', tone: 'muted' }
    return {
        text: parts.join(' · '),
        tone: page.overdue.length > 0 ? 'danger' : page.today.length > 0 ? 'warn' : 'muted',
    }
})

onMounted(myCards.load)
</script>

<template>
    <HomeBlock title="My cards" :summary="summary.text" :summary-tone="summary.tone">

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
                <!-- Where the whole list goes is not decided yet. -->
                <a v-if="group.more > 0" href="#" class="block px-4 py-2 text-sm text-brand-text hover:underline">All ({{ group.more }} more)</a>
            </div>
        </div>
    </HomeBlock>
</template>
