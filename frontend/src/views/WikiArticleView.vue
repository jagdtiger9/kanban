<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import Button from 'primevue/button'
import { ApiError } from '../api/client'
import { getWikiArticle } from '../api/wiki'
import type { WikiArticlePayload } from '../api/wiki'
import { useAuthStore } from '../stores/auth'
import { relativeTime } from '../utils/dates'
import { MARKDOWN_CLASS } from '../utils/markdown'
import { canEditWiki } from '../utils/roles'
import { renderWikiMarkdown } from '../utils/wikiMarkdown'

const HIGHLIGHT_MS = 1600

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const canEdit = computed(() => canEditWiki(auth.user))
const slug = computed(() => route.params.slug as string)
const editPath = computed(() => `/wiki/${encodeURIComponent(slug.value)}/edit`)

const article = ref<WikiArticlePayload | null>(null)
const error = ref<string | null>(null)
const notFound = ref(false)
const contentEl = ref<HTMLElement | null>(null)

const renderedContent = computed<string>(() =>
    article.value === null
        ? ''
        : renderWikiMarkdown(article.value.content, article.value.resolvedTargets),
)

let requestId = 0
let highlightTimer: ReturnType<typeof setTimeout> | null = null
let highlighted: HTMLElement | null = null

function clearHighlight(): void {
    if (highlightTimer !== null) {
        clearTimeout(highlightTimer)
        highlightTimer = null
    }
    if (highlighted !== null) {
        highlighted.classList.remove('wiki-target-highlight')
        highlighted = null
    }
}

function highlightTarget(target: HTMLElement): void {
    clearHighlight()
    target.classList.add('wiki-target-highlight')
    highlighted = target
    highlightTimer = setTimeout(() => {
        target.classList.remove('wiki-target-highlight')
        highlighted = null
        highlightTimer = null
    }, HIGHLIGHT_MS)
}

function scrollToHash(): void {
    const hash = route.hash
    if (hash.length < 2 || contentEl.value === null) return
    const id = hash.slice(1)
    const target = Array.from(contentEl.value.querySelectorAll<HTMLElement>('[id]'))
        .find((element) => element.id === id)
    if (target === undefined) return
    target.scrollIntoView({ behavior: 'smooth', block: 'start' })
    highlightTarget(target)
}

async function load(currentSlug: string): Promise<void> {
    const id = ++requestId
    error.value = null
    notFound.value = false
    article.value = null
    clearHighlight()
    try {
        const result = await getWikiArticle(currentSlug)
        if (id !== requestId) return
        article.value = result
        await nextTick()
        if (id === requestId) scrollToHash()
    } catch (e) {
        if (id !== requestId) return
        if (e instanceof ApiError && e.status === 404) {
            notFound.value = true
        } else {
            error.value = e instanceof Error ? e.message : 'Failed to load the article'
        }
    }
}

watch(slug, (current) => {
    void load(current)
}, { immediate: true })

watch(() => route.hash, () => {
    void nextTick(scrollToHash)
})

onBeforeUnmount(clearHighlight)

function reload(): void {
    void load(slug.value)
}

function onContentClick(event: MouseEvent): void {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return
    }
    if (!(event.target instanceof Element)) return
    const anchor = event.target.closest('a[data-wiki-link]')
    if (!(anchor instanceof HTMLAnchorElement)) return
    const href = anchor.getAttribute('href')
    if (href === null) return
    if (href.startsWith('#')) {
        event.preventDefault()
        if (route.hash === href) {
            scrollToHash()
        } else {
            void router.push({ name: 'wikiArticle', params: { slug: slug.value }, hash: href })
        }
    } else if (href.startsWith('/wiki/')) {
        event.preventDefault()
        void router.push(href)
    }
}

function exactTime(iso: string): string {
    return new Date(iso).toLocaleString()
}
</script>

<template>
    <main class="flex flex-1 flex-col items-center overflow-y-auto p-6">
        <div class="w-full max-w-5xl space-y-6">
            <RouterLink to="/wiki" class="text-sm text-brand-text hover:underline">← Wiki</RouterLink>

            <div
                v-if="notFound"
                class="rounded-xl border border-line bg-panel p-6 text-center">
                <p class="text-lg font-semibold">Article not found</p>
                <p class="mt-1 break-words text-sm text-muted">No wiki article exists at “{{ slug }}”.</p>
                <RouterLink
                    v-if="canEdit"
                    to="/wiki/new"
                    class="mt-4 inline-block font-medium text-brand-text hover:underline">
                    Create article
                </RouterLink>
            </div>

            <div
                v-else-if="error"
                class="flex items-center justify-between gap-3 rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-sm text-danger-text">
                <span>{{ error }}</span>
                <Button
                    severity="secondary" text size="small" label="Retry" class="shrink-0"
                    @click="reload"/>
            </div>

            <p v-else-if="article === null" class="text-sm text-faint">Loading…</p>

            <template v-else>
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="min-w-0">
                        <h1 class="break-words text-2xl font-semibold">{{ article.title }}</h1>
                        <p class="mt-1 text-sm text-faint">
                            Updated
                            <time
                                :datetime="article.updatedAt"
                                :title="exactTime(article.updatedAt)">
                                {{ relativeTime(article.updatedAt) }}
                            </time>
                        </p>
                    </div>
                    <Button
                        v-if="canEdit"
                        as="RouterLink"
                        :to="editPath"
                        label="Edit"
                        size="small"/>
                </div>

                <article class="rounded-xl border border-line bg-panel p-4 sm:p-6">
                    <div
                        ref="contentEl"
                        :class="['markdown-body', MARKDOWN_CLASS]"
                        v-html="renderedContent"
                        @click="onContentClick"/>
                </article>

                <section v-if="article.backlinks.length > 0" class="space-y-2">
                    <h2 class="text-xs font-semibold uppercase tracking-wide text-faint">Backlinks</h2>
                    <ul class="space-y-1">
                        <li v-for="link in article.backlinks" :key="link.slug">
                            <RouterLink
                                :to="{ name: 'wikiArticle', params: { slug: link.slug } }"
                                class="text-brand-text hover:underline">
                                {{ link.title }}
                            </RouterLink>
                        </li>
                    </ul>
                </section>
            </template>
        </div>
    </main>
</template>
