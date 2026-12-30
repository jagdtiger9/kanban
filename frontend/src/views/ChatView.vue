<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import * as chatApi from '../api/chat'
import type { ChatMessagePayload } from '../api/chat'
import { ApiError } from '../api/client'
import * as projectsApi from '../api/projects'
import ChatComposer from '../components/chat/ChatComposer.vue'
import ChatFeed from '../components/chat/ChatFeed.vue'
import ChatMessageActions from '../components/chat/ChatMessageActions.vue'
import { type RealtimeChange, useBoardRealtime } from '../composables/useBoardRealtime'
import { useTabActivity } from '../composables/useTabActivity'
import { useAuthStore } from '../stores/auth'
import { DELETED_USER_NAME } from '../utils/people'

const props = defineProps<{ id: string }>()

const PAGE_SIZE = 50
const TAIL_SIZE = 100
const MAX_PAGES_TO_FIND_REPLY = 10

const auth = useAuthStore()
const projectId = computed(() => props.id)
const myId = computed(() => auth.user?.id ?? null)

const boardName = ref('')
const archived = ref(false)
const error = ref<string | null>(null)
const ready = ref(false)

const messages = ref<ChatMessagePayload[]>([])
const hasOlder = ref(false)
const hasNewer = ref(false)
const unreadFromId = ref<string | null>(null)
const isAdmin = ref(false)
const loading = ref(false)
const unmarkedRead = ref(false)

const text = ref('')
const file = ref<File | null>(null)
const sending = ref(false)
const sendError = ref<string | null>(null)
const replyTo = ref<ChatMessagePayload | null>(null)
const editing = ref<ChatMessagePayload | null>(null)
const selected = ref<ChatMessagePayload | null>(null)

const feed = ref<InstanceType<typeof ChatFeed> | null>(null)
const composer = ref<InstanceType<typeof ChatComposer> | null>(null)

const { isTabActive } = useTabActivity({ idleTimeoutMs: null })
useBoardRealtime(projectId, isTabActive, onRealtime)

function errorText(e: unknown, fallback: string): string {
    return e instanceof ApiError ? (e.errors[0]?.message ?? e.message) : fallback
}

function excerpt(message: ChatMessagePayload): string {
    const line = message.body.split('\n')[0]?.trim() ?? ''

    return line !== '' ? line : (message.file?.name ?? '')
}

const bar = computed(() => {
    if (editing.value !== null) return { icon: 'fa-pen', title: 'Editing', text: '' }
    if (replyTo.value !== null) {
        return {
            icon: 'fa-reply',
            title: `${replyTo.value.authorName ?? DELETED_USER_NAME}:`,
            text: excerpt(replyTo.value),
        }
    }

    return null
})

async function load(): Promise<void> {
    error.value = null
    loading.value = true
    try {
        const detail = await projectsApi.getProject(props.id)
        boardName.value = detail.project.name
        document.title = `Chat · ${detail.project.name}`
        if (detail.project.archived) {
            archived.value = true
            return
        }
        const page = await chatApi.getChatMessages(props.id, { limit: PAGE_SIZE })
        messages.value = page.messages
        hasOlder.value = page.hasOlder
        hasNewer.value = page.hasNewer
        unreadFromId.value = page.firstUnreadId
        isAdmin.value = page.isAdmin
        unmarkedRead.value = page.firstUnreadId !== null
        ready.value = true
    } catch (e) {
        if (e instanceof ApiError && e.status === 409) {
            archived.value = true
            return
        }
        error.value = errorText(e, 'Failed to open the chat')
    } finally {
        loading.value = false
    }
    await feed.value?.scrollToStart()
}

async function loadOlder(): Promise<void> {
    const first = messages.value[0]
    if (loading.value || first === undefined) return
    loading.value = true
    try {
        const page = await chatApi.getChatMessages(props.id, { before: first.id, limit: PAGE_SIZE })
        messages.value = [...page.messages, ...messages.value]
        hasOlder.value = page.hasOlder
    } catch (e) {
        error.value = errorText(e, 'Failed to load messages')
    } finally {
        loading.value = false
    }
}

async function loadNewer(): Promise<void> {
    const last = messages.value[messages.value.length - 1]
    if (loading.value || last === undefined) return
    loading.value = true
    try {
        const page = await chatApi.getChatMessages(props.id, { after: last.id, limit: PAGE_SIZE })
        messages.value = [...messages.value, ...page.messages]
        hasNewer.value = page.hasNewer
    } catch (e) {
        error.value = errorText(e, 'Failed to load messages')
    } finally {
        loading.value = false
    }
}

function isBefore(a: ChatMessagePayload, b: ChatMessagePayload): boolean {
    const diff = Date.parse(a.createdAt) - Date.parse(b.createdAt)

    return diff < 0 || (diff === 0 && a.id < b.id)
}

/** Replaces the newest messages with the server's view: new, edited and deleted ones. */
async function refreshTail(): Promise<void> {
    if (hasNewer.value) return
    const known = new Set(messages.value.map((m) => m.id))
    const page = await chatApi.getChatMessages(props.id, { limit: TAIL_SIZE, fromFirstUnread: false })
    const oldest = page.messages[0]
    const kept = page.hasOlder && oldest !== undefined ? messages.value.filter((m) => isBefore(m, oldest)) : []
    messages.value = [...kept, ...page.messages]
    if (kept.length === 0) hasOlder.value = page.hasOlder
    if (page.messages.some((m) => !known.has(m.id) && m.authorId !== myId.value)) {
        unmarkedRead.value = true
        if (feed.value?.isAtBottom() === true) void markRead()
    }
}

function onRealtime(change: RealtimeChange): void {
    if (!ready.value || (!change.event.startsWith('chat.') && change.event !== 'reconnect')) return
    void refreshTail().catch(() => undefined)
}

async function markRead(): Promise<void> {
    if (!unmarkedRead.value || !isTabActive.value) return
    unmarkedRead.value = false
    // Best-effort: a failed call only leaves the badge until the next visit.
    await chatApi.markChatRead(props.id).catch(() => undefined)
}

watch(isTabActive, (active) => {
    if (active && feed.value?.isAtBottom() === true) void markRead()
})

function cancelBar(): void {
    if (editing.value !== null) {
        text.value = ''
    }
    editing.value = null
    replyTo.value = null
}

async function send(): Promise<void> {
    if (sending.value) return
    sending.value = true
    sendError.value = null
    try {
        if (editing.value !== null) {
            const updated = await chatApi.editChatMessage(editing.value.id, text.value)
            messages.value = messages.value.map((m) => (m.id === updated.id ? updated : m))
            editing.value = null
        } else {
            const posted = await chatApi.postChatMessage(props.id, text.value, replyTo.value?.id ?? null, file.value)
            replyTo.value = null
            file.value = null
            if (hasNewer.value) {
                hasNewer.value = false
                await refreshTail()
            } else if (!messages.value.some((m) => m.id === posted.id)) {
                messages.value = [...messages.value, posted]
            }
            unreadFromId.value = null
            await feed.value?.scrollToBottom()
        }
        text.value = ''
    } catch (e) {
        sendError.value = errorText(e, 'Failed to send the message')
    } finally {
        sending.value = false
    }
    void composer.value?.focus()
}

function startReply(message: ChatMessagePayload): void {
    selected.value = null
    editing.value = null
    replyTo.value = message
    void composer.value?.focus()
}

function startEdit(message: ChatMessagePayload): void {
    selected.value = null
    replyTo.value = null
    file.value = null
    editing.value = message
    text.value = message.body
    void composer.value?.focus()
}

async function remove(message: ChatMessagePayload): Promise<void> {
    selected.value = null
    try {
        await chatApi.deleteChatMessage(message.id)
        messages.value = messages.value
            .filter((m) => m.id !== message.id)
            .map((m) => (m.replyTo?.id === message.id ? { ...m, replyTo: { ...m.replyTo, deleted: true } } : m))
        if (editing.value?.id === message.id) cancelBar()
        if (replyTo.value?.id === message.id) replyTo.value = null
    } catch (e) {
        sendError.value = errorText(e, 'Failed to delete the message')
    }
}

async function openReply(id: string): Promise<void> {
    for (let page = 0; page < MAX_PAGES_TO_FIND_REPLY; page++) {
        if (await feed.value?.scrollToMessage(id)) return
        if (!hasOlder.value) return
        await loadOlder()
    }
}

const canDeleteSelected = computed(() =>
    selected.value !== null && (selected.value.authorId === myId.value || isAdmin.value))

onMounted(load)
</script>

<template>
    <div class="flex h-dvh flex-col bg-page text-body">
        <header class="flex items-center gap-3 border-b border-line bg-panel px-3 py-2 sm:px-6">
            <i class="fa-solid fa-comments text-muted" aria-hidden="true"/>
            <h1 class="min-w-0 truncate font-semibold">{{ boardName || 'Chat' }}</h1>
        </header>

        <div v-if="archived" class="flex flex-1 items-center justify-center p-6 text-center text-muted">
            The board is archived, its chat is closed.
        </div>
        <div v-else-if="error && !ready" class="flex flex-1 items-center justify-center p-6 text-center text-danger-text">
            {{ error }}
        </div>
        <template v-else>
            <ChatFeed
                ref="feed"
                :messages="messages"
                :my-id="myId"
                :has-older="hasOlder"
                :has-newer="hasNewer"
                :unread-from-id="unreadFromId"
                :loading="loading"
                @load-older="loadOlder"
                @load-newer="loadNewer"
                @at-bottom="markRead"
                @select="selected = $event"
                @open-reply="openReply"/>
            <p v-if="sendError" class="border-t border-danger/40 bg-danger/10 px-3 py-1 text-xs text-danger-text sm:px-6">
                {{ sendError }}</p>
            <ChatComposer
                ref="composer"
                v-model:text="text"
                v-model:file="file"
                :bar="bar"
                :editing="editing !== null"
                :sending="sending"
                @send="send"
                @cancel-bar="cancelBar"/>
        </template>

        <ChatMessageActions
            v-if="selected"
            :message="selected"
            :own="selected.authorId === myId"
            :can-delete="canDeleteSelected"
            @reply="startReply"
            @edit="startEdit"
            @remove="remove"
            @close="selected = null"/>
    </div>
</template>
