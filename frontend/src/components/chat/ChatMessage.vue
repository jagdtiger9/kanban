<script setup lang="ts">
import { computed, ref } from 'vue'
import { chatFileUrl } from '../../api/chat'
import type { ChatMessagePayload } from '../../api/chat'
import { useDateTime } from '../../composables/useDateTime'
import { formatBytes } from '../../utils/attachments'
import { MARKDOWN_CLASS, renderMarkdown } from '../../utils/markdown'
import { DELETED_USER_NAME } from '../../utils/people'
import UserAvatar from '../UserAvatar.vue'
import ChatReplyQuote from './ChatReplyQuote.vue'
import ChatVideoDialog from './ChatVideoDialog.vue'

const props = defineProps<{
    message: ChatMessagePayload
    own: boolean
    highlighted: boolean
}>()

const emit = defineEmits<{
    select: [message: ChatMessagePayload]
    openReply: [id: string]
}>()

const { formatDateTime } = useDateTime()

const time = computed(() => formatDateTime(props.message.createdAt, { hour: '2-digit', minute: '2-digit' }))
const fileUrl = computed(() => chatFileUrl(props.message.id))
// A format the browser cannot play (e.g. HEVC .mov in Chrome) stays a plain download
const isPlayableVideo = computed(() => {
    const mimeType = props.message.file?.mimeType ?? ''

    return mimeType.startsWith('video/') && document.createElement('video').canPlayType(mimeType) !== ''
})
const videoOpen = ref(false)
</script>

<template>
    <div class="flex items-end gap-2" :class="own ? 'flex-row-reverse' : 'flex-row'">
        <UserAvatar
            v-if="!own"
            :user-id="message.authorId"
            :name="message.authorName ?? DELETED_USER_NAME"
            :avatar-version="message.authorAvatarVersion"
            :color="message.authorAvatarColor"
            size="card"/>
        <div
            class="max-w-[min(36rem,85%)] min-w-0 cursor-pointer rounded-2xl px-3 py-2 transition-shadow"
            :class="[
                own ? 'rounded-br-sm bg-brand/15' : 'rounded-bl-sm bg-raised',
                highlighted ? 'ring-2 ring-brand' : '',
            ]"
            @click="emit('select', message)">
            <p v-if="!own" class="mb-0.5 truncate text-xs font-medium text-brand-text">
                {{ message.authorName ?? DELETED_USER_NAME }}</p>
            <ChatReplyQuote
                v-if="message.replyTo"
                :reply="message.replyTo"
                class="mb-1"
                @open="emit('openReply', $event)"/>
            <template v-if="message.file">
                <a
                    v-if="message.file.isImage"
                    :href="fileUrl" target="_blank" rel="noopener noreferrer"
                    class="mb-1 block" @click.stop>
                    <img
                        :src="fileUrl" :alt="message.file.name" loading="lazy"
                        class="max-h-[450px] max-w-full rounded-lg object-contain"/>
                </a>
                <button
                    v-else-if="isPlayableVideo"
                    type="button"
                    class="mb-1 flex w-full items-center gap-2 rounded-lg bg-panel/60 px-2 py-1.5 text-left hover:bg-panel"
                    @click.stop="videoOpen = true">
                    <i class="fa-solid fa-circle-play text-lg text-brand-text" aria-hidden="true"/>
                    <span class="min-w-0 truncate text-strong">{{ message.file.name }}</span>
                    <span class="shrink-0 text-[11px] text-faint">{{ formatBytes(message.file.sizeBytes) }}</span>
                </button>
                <a
                    v-else
                    :href="fileUrl" target="_blank" rel="noopener noreferrer"
                    class="mb-1 flex items-center gap-2 rounded-lg bg-panel/60 px-2 py-1.5 hover:bg-panel"
                    @click.stop>
                    <i class="fa-solid fa-file-arrow-down text-muted" aria-hidden="true"/>
                    <span class="min-w-0 truncate text-strong">{{ message.file.name }}</span>
                    <span class="shrink-0 text-[11px] text-faint">{{ formatBytes(message.file.sizeBytes) }}</span>
                </a>
                <ChatVideoDialog
                    v-if="videoOpen"
                    :url="fileUrl" :name="message.file.name"
                    @close="videoOpen = false"/>
            </template>
            <div
                v-if="message.body !== ''"
                :class="['markdown-body wrap-break-word', MARKDOWN_CLASS]"
                v-html="renderMarkdown(message.body)"/>
            <p class="mt-0.5 text-right text-[11px] text-faint">
                <span v-if="message.editedAt">edited · </span>{{ time }}</p>
        </div>
    </div>
</template>
