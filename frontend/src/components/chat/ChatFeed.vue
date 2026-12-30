<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import type { ChatMessagePayload } from '../../api/chat'
import { useDateTime } from '../../composables/useDateTime'
import ChatMessage from './ChatMessage.vue'

const props = defineProps<{
    messages: ChatMessagePayload[]
    myId: string | null
    hasOlder: boolean
    hasNewer: boolean
    unreadFromId: string | null
    loading: boolean
}>()

const emit = defineEmits<{
    loadOlder: []
    loadNewer: []
    atBottom: []
    select: [message: ChatMessagePayload]
    openReply: [id: string]
}>()

const BOTTOM_SLACK_PX = 48
const TOP_SLACK_PX = 120

const { formatDate } = useDateTime()
const scroller = ref<HTMLElement | null>(null)
const highlightedId = ref<string | null>(null)

const rows = computed(() => {
    let lastDay = ''

    return props.messages.map((message) => {
        const day = formatDate(message.createdAt, { year: 'numeric', month: 'long', day: 'numeric' })
        const dayLabel = day !== lastDay ? day : null
        lastDay = day

        return { message, dayLabel, unreadMark: message.id === props.unreadFromId }
    })
})

function isAtBottom(): boolean {
    const el = scroller.value
    return el === null || el.scrollHeight - el.scrollTop - el.clientHeight < BOTTOM_SLACK_PX
}

function onScroll(): void {
    const el = scroller.value
    if (el === null || props.loading) return
    if (el.scrollTop < TOP_SLACK_PX && props.hasOlder) emit('loadOlder')
    if (isAtBottom()) {
        if (props.hasNewer) emit('loadNewer')
        else emit('atBottom')
    }
}

// Older messages are prepended: keep the reader on the same message. New messages at the
// end keep a reader who was at the bottom there.
let anchor: { firstId: string | null, scrollHeight: number, scrollTop: number, atBottom: boolean } | null = null
watch(
    () => props.messages,
    () => {
        const el = scroller.value
        anchor = el === null ? null : {
            firstId: props.messages[0]?.id ?? null,
            scrollHeight: el.scrollHeight,
            scrollTop: el.scrollTop,
            atBottom: isAtBottom(),
        }
    },
    { flush: 'pre' },
)
watch(
    () => props.messages,
    (messages, previous) => {
        const el = scroller.value
        const before = anchor
        anchor = null
        if (el === null || before === null || previous.length === 0) return
        if (messages[0]?.id !== before.firstId && previous.some((m) => m.id === messages[0]?.id) === false) {
            el.scrollTop = before.scrollTop + (el.scrollHeight - before.scrollHeight)
        } else if (before.atBottom) {
            el.scrollTop = el.scrollHeight
        }
    },
    { flush: 'post' },
)

function messageElement(id: string): HTMLElement | null {
    return scroller.value?.querySelector<HTMLElement>(`[data-message-id="${id}"]`) ?? null
}

async function scrollToMessage(id: string, highlight = true): Promise<boolean> {
    await nextTick()
    const el = messageElement(id)
    if (el === null) return false
    el.scrollIntoView({ block: 'center' })
    if (highlight) {
        highlightedId.value = id
        setTimeout(() => {
            if (highlightedId.value === id) highlightedId.value = null
        }, 1500)
    }

    return true
}

async function scrollToStart(): Promise<void> {
    await nextTick()
    const el = scroller.value
    if (el === null) return
    const unread = props.unreadFromId === null ? null : messageElement(props.unreadFromId)
    if (unread !== null) {
        el.scrollTop = Math.max(0, unread.offsetTop - el.offsetTop - 48)
    } else {
        el.scrollTop = el.scrollHeight
    }
    onScroll()
}

async function scrollToBottom(): Promise<void> {
    await nextTick()
    if (scroller.value !== null) scroller.value.scrollTop = scroller.value.scrollHeight
}

defineExpose({ scrollToMessage, scrollToStart, scrollToBottom, isAtBottom })
</script>

<template>
    <div ref="scroller" class="min-h-0 flex-1 overflow-y-auto px-3 py-2 sm:px-6" @scroll.passive="onScroll">
        <p v-if="hasOlder" class="py-2 text-center text-xs text-faint">Loading older messages…</p>
        <p v-else-if="messages.length === 0 && !loading" class="py-10 text-center text-faint">
            No messages yet. Say hello!</p>
        <template v-for="row in rows" :key="row.message.id">
            <div v-if="row.dayLabel" class="sticky top-0 z-10 my-2 flex justify-center">
                <span class="rounded-full bg-panel/90 px-3 py-0.5 text-xs text-muted shadow-card">{{ row.dayLabel }}</span>
            </div>
            <div v-if="row.unreadMark" class="my-2 flex items-center gap-2 text-xs text-brand-text">
                <span class="h-px flex-1 bg-brand/40"/>Unread messages<span class="h-px flex-1 bg-brand/40"/>
            </div>
            <ChatMessage
                :data-message-id="row.message.id"
                class="mb-1.5"
                :message="row.message"
                :own="myId !== null && row.message.authorId === myId"
                :highlighted="highlightedId === row.message.id"
                @select="emit('select', $event)"
                @open-reply="emit('openReply', $event)"/>
        </template>
        <p v-if="hasNewer" class="py-2 text-center text-xs text-faint">Loading newer messages…</p>
    </div>
</template>
