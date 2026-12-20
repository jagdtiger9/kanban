<script setup lang="ts">
import HomeBoards from '../components/HomeBoards.vue'
import HomeMyCards from '../components/HomeMyCards.vue'
import HomeNews from '../components/HomeNews.vue'
import HomeUnread from '../components/HomeUnread.vue'
</script>

<template>
    <main class="min-w-0 flex-1 overflow-y-auto">
        <div class="mx-auto flex max-w-7xl flex-col gap-6 p-4 sm:p-6">
            <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-5">
                <HomeMyCards class="lg:col-span-3"/>
                <HomeUnread class="lg:col-span-2"/>
            </div>
            <HomeBoards/>
            <HomeNews/>
            <p class="flex flex-wrap gap-4 text-sm">
                <RouterLink :to="{ name: 'daily' }" class="text-brand-text hover:underline">Today</RouterLink>
                <RouterLink :to="{ name: 'homeV1' }" class="text-muted hover:text-body">Old home page</RouterLink>
            </p>
        </div>
    </main>
</template>
