<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { onBeforeRouteLeave, onBeforeRouteUpdate, useRoute, useRouter } from 'vue-router'
import Button from 'primevue/button'
import InputText from 'primevue/inputtext'
import { useConfirm } from 'primevue/useconfirm'
import { ApiError } from '../api/client'
import { getWikiArticle, saveWikiArticle, slugifyWikiTitle } from '../api/wiki'
import type { WikiArticlePayload } from '../api/wiki'
import MdEditor from '../components/MdEditor.vue'
import { useAuthStore } from '../stores/auth'
import { MARKDOWN_CLASS } from '../utils/markdown'
import { canEditWiki } from '../utils/roles'
import { renderWikiMarkdown } from '../utils/wikiMarkdown'
import { createWikiSuggestionSource } from '../utils/wikiSuggestions'
import type { WikiCompletionSources } from '../utils/wikiSuggestions'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const confirm = useConfirm()

const canEdit = computed(() => canEditWiki(auth.user))
const slug = computed(() => {
    const value = route.params.slug
    return typeof value === 'string' ? value : ''
})
const isNew = computed(() => slug.value === '')
const backPath = computed(() =>
    isNew.value ? '/wiki' : `/wiki/${encodeURIComponent(slug.value)}`)

const title = ref('')
const content = ref('')
const loadedTitle = ref('')
const loadedContent = ref('')
const expectedHash = ref('')
const loadedSlug = ref<string | null>(null)
const loading = ref(false)
const saving = ref(false)
const loadError = ref<string | null>(null)
const saveError = ref<string | null>(null)
const conflict = ref(false)
const conflictSlug = ref<string | null>(null)
const notFound = ref(false)

const dirty = computed(() =>
    title.value !== loadedTitle.value || content.value !== loadedContent.value)
const canSave = computed(() =>
    canEdit.value
    && !loading.value
    && !saving.value
    && !notFound.value
    && !conflict.value
    && title.value.trim() !== ''
    && dirty.value)
const renderedContent = computed(() => renderWikiMarkdown(content.value))
const conflictMessage = computed(() =>
    isNew.value
        ? 'An article at this address was created or changed elsewhere. Reload to open its latest version.'
        : 'This article changed since you loaded it. Reload to get the latest version before saving again.')
const completionSources: WikiCompletionSources = [
    createWikiSuggestionSource(() => (isNew.value ? null : slug.value)),
]

let requestId = 0
let skipLeaveGuard = false

function applyArticle(article: WikiArticlePayload): void {
    title.value = article.title
    content.value = article.content
    loadedTitle.value = article.title
    loadedContent.value = article.content
    expectedHash.value = article.contentHash
    loadedSlug.value = article.slug
    conflict.value = false
    conflictSlug.value = null
}

function resetForNew(): void {
    requestId++
    loading.value = false
    saving.value = false
    loadError.value = null
    saveError.value = null
    conflict.value = false
    conflictSlug.value = null
    notFound.value = false
    title.value = ''
    content.value = ''
    loadedTitle.value = ''
    loadedContent.value = ''
    expectedHash.value = ''
    loadedSlug.value = null
}

async function loadArticle(identifier: string): Promise<void> {
    const id = ++requestId
    loading.value = true
    loadError.value = null
    notFound.value = false
    conflict.value = false
    conflictSlug.value = null
    saveError.value = null
    try {
        const article = await getWikiArticle(identifier)
        if (id !== requestId) return
        applyArticle(article)
    } catch (e) {
        if (id !== requestId) return
        loadedSlug.value = null
        if (e instanceof ApiError && e.status === 404) {
            notFound.value = true
        } else {
            loadError.value = e instanceof Error ? e.message : 'Failed to load the article'
        }
    } finally {
        if (id === requestId) loading.value = false
    }
}

watch(
    slug,
    (current) => {
        if (!canEdit.value) return
        if (current === '') {
            resetForNew()
            return
        }
        if (current === loadedSlug.value) return
        void loadArticle(current)
    },
    { immediate: true },
)

function reloadCurrent(): void {
    if (slug.value !== '') {
        void loadArticle(slug.value)
    }
}

async function reloadFromConflict(): Promise<void> {
    const targetSlug = conflictSlug.value ?? (isNew.value ? null : slug.value)
    if (targetSlug === null) return
    if (isNew.value) {
        skipLeaveGuard = true
        try {
            await router.replace({ name: 'wikiEdit', params: { slug: targetSlug } })
        } finally {
            skipLeaveGuard = false
        }
        return
    }
    await loadArticle(targetSlug)
}

async function save(): Promise<void> {
    if (!canSave.value) return
    const creating = isNew.value
    let targetSlug = slug.value
    saving.value = true
    saveError.value = null
    try {
        const trimmedTitle = title.value.trim()
        if (creating) {
            targetSlug = (await slugifyWikiTitle(trimmedTitle)).slug
        }
        const payload = await saveWikiArticle(targetSlug, {
            title: trimmedTitle,
            content: content.value,
            expectedHash: creating ? '' : expectedHash.value,
        })
        applyArticle(payload)
        if (creating) {
            await router.replace({ name: 'wikiEdit', params: { slug: payload.slug } })
        }
    } catch (e) {
        if (e instanceof ApiError && e.status === 409) {
            conflictSlug.value = targetSlug === '' ? null : targetSlug
            conflict.value = true
        } else {
            saveError.value = e instanceof Error ? e.message : 'Failed to save the article'
        }
    } finally {
        saving.value = false
    }
}

function cancel(): void {
    void router.push(backPath.value)
}

function confirmDiscard(): Promise<boolean> {
    return new Promise((resolve) => {
        confirm.require({
            header: 'Discard unsaved changes?',
            message: 'Your edits will be lost if you leave this page.',
            acceptProps: { label: 'Discard', severity: 'danger' },
            rejectProps: { label: 'Stay', severity: 'secondary' },
            accept: () => resolve(true),
            reject: () => resolve(false),
            onHide: () => resolve(false),
        })
    })
}

async function canLeave(): Promise<boolean> {
    if (!dirty.value || skipLeaveGuard) return true
    if (saving.value) return false
    return confirmDiscard()
}

onBeforeRouteLeave(() => canLeave())
onBeforeRouteUpdate(() => canLeave())

function onBeforeUnload(event: BeforeUnloadEvent): void {
    if (!dirty.value) return
    event.preventDefault()
    event.returnValue = ''
}

onMounted(() => window.addEventListener('beforeunload', onBeforeUnload))
onBeforeUnmount(() => window.removeEventListener('beforeunload', onBeforeUnload))
</script>

<template>
    <main class="flex flex-1 flex-col items-center overflow-y-auto p-6">
        <div class="w-full max-w-6xl space-y-6">
            <RouterLink to="/wiki" class="text-sm text-brand-text hover:underline">← Wiki</RouterLink>

            <div
                v-if="!canEdit"
                class="rounded-xl border border-line bg-panel p-6 text-center">
                <p class="text-lg font-semibold">Editing not allowed</p>
                <p class="mt-1 text-sm text-muted">Only global admins and news makers can edit wiki articles.</p>
            </div>

            <template v-else>
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="min-w-0">
                        <h1 class="text-2xl font-semibold">{{ isNew ? 'New article' : 'Edit article' }}</h1>
                        <p v-if="!isNew" class="mt-1 break-words text-sm text-faint">{{ slug }}</p>
                    </div>
                    <div v-if="!loading && !notFound" class="flex items-center gap-2">
                        <Button
                            severity="secondary" outlined size="small" label="Cancel"
                            :disabled="saving"
                            @click="cancel"/>
                        <Button
                            size="small"
                            :label="isNew ? 'Create article' : 'Save'"
                            :loading="saving"
                            :disabled="!canSave"
                            @click="save"/>
                    </div>
                </div>

                <p v-if="loading" class="text-sm text-faint">Loading…</p>

                <div
                    v-else-if="loadError"
                    class="flex items-center justify-between gap-3 rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-sm text-danger-text">
                    <span>{{ loadError }}</span>
                    <Button
                        severity="secondary" text size="small" label="Retry" class="shrink-0"
                        @click="reloadCurrent"/>
                </div>

                <div
                    v-else-if="notFound"
                    class="rounded-xl border border-line bg-panel p-6 text-center">
                    <p class="text-lg font-semibold">Article not found</p>
                    <p class="mt-1 break-words text-sm text-muted">No wiki article exists at “{{ slug }}”.</p>
                    <RouterLink
                        to="/wiki/new"
                        class="mt-4 inline-block font-medium text-brand-text hover:underline">
                        Create article
                    </RouterLink>
                </div>

                <template v-else>
                    <div
                        v-if="conflict"
                        class="flex items-center justify-between gap-3 rounded-lg border border-warn/40 bg-warn/10 px-3 py-2 text-sm text-warn-text">
                        <span>{{ conflictMessage }}</span>
                        <Button
                            severity="secondary" text size="small" label="Reload" class="shrink-0"
                            @click="reloadFromConflict"/>
                    </div>

                    <div
                        v-if="saveError"
                        class="rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-sm text-danger-text">
                        {{ saveError }}
                    </div>

                    <div class="space-y-2">
                        <label for="wiki-editor-title" class="block text-sm font-medium text-muted">Title</label>
                        <InputText
                            id="wiki-editor-title"
                            v-model="title"
                            maxlength="200"
                            placeholder="Article title"
                            autocomplete="off"
                            class="w-full"
                            :disabled="saving"/>
                    </div>

                    <div class="grid gap-4 lg:grid-cols-2">
                        <div class="min-w-0">
                            <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-faint">Markdown</p>
                            <MdEditor v-model="content" height="60vh" :completions="completionSources"/>
                        </div>
                        <div class="min-w-0">
                            <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-faint">Preview</p>
                            <div
                                :class="['h-[60vh] w-full overflow-y-auto rounded-lg border border-line bg-panel p-3 markdown-body', MARKDOWN_CLASS]"
                                v-html="renderedContent"/>
                        </div>
                    </div>
                </template>
            </template>
        </div>
    </main>
</template>
