<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { listNews } from '../api/news'
import type { NewsPostPayload } from '../api/news'
import { MARKDOWN_CLASS, renderMarkdown } from '../utils/markdown'

const posts = ref<NewsPostPayload[]>([])

function date(iso: string): string {
    return new Date(iso).toLocaleDateString(undefined, { day: 'numeric', month: 'short' })
}

onMounted(async () => {
    try {
        posts.value = await listNews(1, 3)
    } catch {
        // News are optional: no block when they cannot load.
        posts.value = []
    }
})
</script>

<template>
    <section v-if="posts.length > 0" class="flex flex-col gap-2">
        <h2 class="font-semibold text-strong">News</h2>
        <ul class="divide-y divide-line overflow-hidden rounded-xl border border-line bg-panel shadow-card">
            <li v-for="post in posts" :key="post.id" class="flex gap-4 px-4 py-3">
                <span class="w-14 shrink-0 text-xs text-faint">{{ date(post.createdAt) }}</span>
                <div class="min-w-0 flex-1 text-sm" :class="['markdown-body', MARKDOWN_CLASS]" v-html="renderMarkdown(post.body)"></div>
            </li>
        </ul>
    </section>
</template>
