<script setup lang="ts">
import { ref } from 'vue'
import type { Component } from 'vue'
import type Sortable from 'sortablejs'
import HomeBlockSlot from '../components/home/HomeBlockSlot.vue'
import HomeBoards from '../components/home/HomeBoards.vue'
import HomeHelp from '../components/home/HomeHelp.vue'
import HomeMyCards from '../components/home/HomeMyCards.vue'
import HomeNews from '../components/home/HomeNews.vue'
import HomeToday from '../components/home/HomeToday.vue'
import HomeUnread from '../components/home/HomeUnread.vue'
import { useSortable } from '../composables/useSortable'

type BlockId = 'help' | 'boards' | 'today' | 'myCards' | 'unread' | 'news'

const TITLES: Record<BlockId, string> = {
    help: 'Справка по компоненту',
    boards: 'My boards',
    today: 'Today',
    myCards: 'My cards',
    unread: 'Unread',
    news: 'News',
}

const BLOCKS: Record<BlockId, Component> = {
    help: HomeHelp,
    boards: HomeBoards,
    today: HomeToday,
    myCards: HomeMyCards,
    unread: HomeUnread,
    news: HomeNews,
}

// Nothing is saved: a reload brings the default order back.
const order = ref<BlockId[]>(['help', 'boards', 'today', 'myCards', 'unread', 'news'])
// Closed blocks: bricks at the bottom in arrival order; each remembers where it came from.
const closed = ref<{ id: BlockId; index: number }[]>([])

function close(id: BlockId): void {
    const index = order.value.indexOf(id)
    order.value = order.value.filter((other) => other !== id)
    closed.value = [...closed.value, { id, index }]
}

function reopen(id: BlockId): void {
    const entry = closed.value.find((item) => item.id === id)
    if (entry === undefined) return
    closed.value = closed.value.filter((item) => item.id !== id)
    const next = [...order.value]
    next.splice(Math.min(entry.index, next.length), 0, id)
    order.value = next
}

const grid = ref<HTMLElement | null>(null)

function onEnd(event: Sortable.SortableEvent): void {
    const { item, from, oldIndex, newIndex } = event
    if (oldIndex === undefined || newIndex === undefined || oldIndex === newIndex) return
    // Put the node back where Vue left it and let the re-render move it.
    from.removeChild(item)
    from.insertBefore(item, from.children[oldIndex] ?? null)
    const next = [...order.value]
    const [moved] = next.splice(oldIndex, 1)
    next.splice(newIndex, 0, moved)
    order.value = next
}

useSortable({
    root: grid,
    // The block header is the handle; its links and buttons stay clickable.
    options: () => ({
        handle: '.home-drag',
        filter: 'a, button',
        preventOnFilter: false,
        ghostClass: 'opacity-40',
        onEnd,
    }),
})
</script>

<template>
    <main class="min-w-0 flex-1 overflow-y-auto">
        <div class="mx-auto flex max-w-7xl flex-col gap-6 p-4 sm:p-6">
            <div ref="grid" class="grid grid-cols-1 items-start gap-6 lg:grid-cols-2">
                <HomeBlockSlot v-for="id in order" :key="id" @close="close(id)">
                    <component :is="BLOCKS[id]"/>
                </HomeBlockSlot>
            </div>
            <div v-if="closed.length > 0" class="flex flex-wrap gap-3">
                <button
                    v-for="item in closed"
                    :key="item.id"
                    type="button"
                    class="cursor-pointer rounded-xl border border-line bg-active px-4 py-3 font-semibold text-strong shadow-card transition-colors hover:border-line-emphasis dark:bg-raised"
                    :title="`Open ${TITLES[item.id]}`"
                    @click="reopen(item.id)">
                    {{ TITLES[item.id] }}
                </button>
            </div>
            <p class="text-sm">
                <RouterLink :to="{ name: 'board' }" class="text-muted hover:text-body">Old home page</RouterLink>
            </p>
        </div>
    </main>
</template>
