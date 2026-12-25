<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { listNews } from '../../api/news'
import type { NewsPostPayload } from '../../api/news'
import { useDateTime } from '../../composables/useDateTime'
import { MARKDOWN_CLASS, renderMarkdown } from '../../utils/markdown'
import HomeBlock from './HomeBlock.vue'

const posts = ref<NewsPostPayload[]>([])
const { formatDate } = useDateTime()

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
    <HomeBlock v-if="posts.length > 0" title="News" :summary="`latest ${formatDate(posts[0].createdAt, { day: 'numeric', month: 'short' })}`">
        <ul class="divide-y divide-line">
            <li v-for="post in posts" :key="post.id" class="flex gap-4 px-4 py-3">
                <span class="w-14 shrink-0 text-xs text-faint">{{ formatDate(post.createdAt, { day: 'numeric', month: 'short' }) }}</span>
                <div class="min-w-0 flex-1 text-sm" :class="['markdown-body', MARKDOWN_CLASS]" v-html="renderMarkdown(post.body)"></div>
            </li>
        </ul>
    </HomeBlock>
</template>
