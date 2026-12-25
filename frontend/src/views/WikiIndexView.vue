<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import Button from 'primevue/button'
import InputText from 'primevue/inputtext'
import { listWikiArticles } from '../api/wiki'
import type { WikiArticleSummary } from '../api/wiki'
import { useAuthStore } from '../stores/auth'
import { relativeTime } from '../utils/dates'
import { canEditWiki } from '../utils/roles'

const auth = useAuthStore()
const canEdit = computed(() => canEditWiki(auth.user))

const query = ref('')
const articles = ref<WikiArticleSummary[] | null>(null)
const error = ref<string | null>(null)

let searchTimer: ReturnType<typeof setTimeout> | null = null
let requestId = 0

async function load(): Promise<void> {
    const id = ++requestId
    error.value = null
    try {
        const result = await listWikiArticles(query.value.trim())
        if (id === requestId) {
            articles.value = result
        }
    } catch (e) {
        if (id === requestId) {
            error.value = e instanceof Error ? e.message : 'Failed to load wiki articles'
        }
    }
}

onMounted(load)

watch(query, () => {
    requestId++
    if (searchTimer !== null) clearTimeout(searchTimer)
    searchTimer = setTimeout(() => {
        searchTimer = null
        void load()
    }, 250)
})

onBeforeUnmount(() => {
    if (searchTimer !== null) clearTimeout(searchTimer)
})

function exactTime(iso: string): string {
    return new Date(iso).toLocaleString()
}
</script>

<template>
    <main class="flex flex-1 flex-col items-center overflow-y-auto p-6">
        <div class="w-full max-w-3xl space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-semibold">Wiki</h1>
                    <p class="mt-1 text-sm text-muted">Browse and search wiki articles.</p>
                </div>
                <Button
                    v-if="canEdit"
                    as="RouterLink"
                    to="/wiki/new"
                    label="Create article"
                    size="small"/>
            </div>

            <InputText
                v-model="query"
                type="search"
                placeholder="Search articles…"
                aria-label="Search wiki articles"
                class="w-full"/>

            <div
                v-if="error"
                class="flex items-center justify-between gap-3 rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-sm text-danger-text">
                <span>{{ error }}</span>
                <Button
                    severity="secondary" text size="small" label="Retry" class="shrink-0"
                    @click="load"/>
            </div>
            <p v-else-if="articles === null" class="text-sm text-faint">Loading…</p>
            <template v-else>
                <ul v-if="articles.length > 0" class="space-y-2">
                    <li v-for="article in articles" :key="article.slug">
                        <RouterLink
                            :to="{ name: 'wikiArticle', params: { slug: article.slug } }"
                            class="block rounded-xl border border-line bg-panel px-4 py-3 transition-colors hover:border-line-emphasis hover:bg-raised">
                            <div class="flex items-baseline justify-between gap-3">
                                <h2 class="min-w-0 truncate font-semibold">{{ article.title }}</h2>
                                <time
                                    :datetime="article.updatedAt"
                                    :title="exactTime(article.updatedAt)"
                                    class="shrink-0 text-xs text-faint">
                                    {{ relativeTime(article.updatedAt) }}
                                </time>
                            </div>
                            <p class="mt-1 truncate text-sm text-faint">{{ article.slug }}</p>
                        </RouterLink>
                    </li>
                </ul>
                <p v-else-if="query.trim() !== ''" class="text-sm text-faint">
                    No articles match “{{ query.trim() }}”.
                </p>
                <p v-else class="text-sm text-faint">No articles yet.</p>
            </template>
        </div>
    </main>
</template>
