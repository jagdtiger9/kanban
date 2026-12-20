<script setup lang="ts">
import { onBeforeUnmount, onMounted, watch } from 'vue'
import { useRoute } from 'vue-router'
import Button from 'primevue/button'
import { useUiStore } from '../stores/ui'

const route = useRoute()
const ui = useUiStore()

const items: { label: string; name: string }[] = [
    { label: 'Active', name: 'myCards' },
    { label: 'Executor', name: 'myCardsExecutor' },
    { label: 'Assignee', name: 'myCardsAssignee' },
    { label: 'Created by me', name: 'myCardsCreated' },
]

const otherItems: { label: string; name: string }[] = [
    { label: 'Drafts', name: 'myCardsDrafts' },
    { label: 'Archive', name: 'myCardsArchived' },
]

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') ui.closeSidebar()
}

watch(
    () => route.fullPath,
    () => {
        ui.closeSidebar()
    },
)

onMounted(() => {
    document.addEventListener('keydown', onKeydown)
})

onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKeydown)
})
</script>

<template>
    <div v-if="ui.sidebarOpen" @click="ui.closeSidebar()"
         class="fixed inset-0 z-30 bg-black/60 lg:hidden"/>
    <aside
        id="app-drawer"
        class="fixed inset-y-0 left-0 z-40 flex w-72 max-w-[calc(100vw-3rem)] shrink-0 flex-col gap-4 overflow-y-auto border-r border-line bg-panel p-4 transition-transform duration-200 lg:static lg:z-auto lg:w-60 lg:bg-panel/40"
        :class="{ 'max-lg:-translate-x-full': !ui.sidebarOpen }">
        <div class="flex items-center justify-between lg:hidden">
            <h2 class="text-xs font-semibold uppercase tracking-wider text-faint">Menu</h2>
            <Button
                @click="ui.closeSidebar()"
                aria-label="Close menu" severity="secondary" text size="small" label="✕"/>
        </div>

        <RouterLink to="/" class="text-muted transition-colors hover:text-body">← Home</RouterLink>

        <h2 class="text-xs font-semibold uppercase tracking-wider text-faint">My cards</h2>
        <nav class="flex flex-col gap-0.5">
            <RouterLink
                v-for="item in items"
                :key="item.name"
                :to="{ name: item.name }"
                class="rounded-lg px-2 py-1.5 text-body transition-colors hover:bg-raised hover:text-strong"
                exact-active-class="bg-raised font-medium text-strong">
                {{ item.label }}
            </RouterLink>
        </nav>

        <nav class="flex flex-col gap-0.5 border-t border-line pt-4">
            <RouterLink
                v-for="item in otherItems"
                :key="item.name"
                :to="{ name: item.name }"
                class="rounded-lg px-2 py-1.5 text-body transition-colors hover:bg-raised hover:text-strong"
                exact-active-class="bg-raised font-medium text-strong">
                {{ item.label }}
            </RouterLink>
        </nav>
    </aside>
</template>
