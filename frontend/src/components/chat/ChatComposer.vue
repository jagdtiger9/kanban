<script setup lang="ts">
import { computed, nextTick, ref } from 'vue'
import Button from 'primevue/button'
import Textarea from 'primevue/textarea'
import { CHAT_MAX_BODY_LENGTH } from '../../api/chat'
import { imageToWebp, isImageMime, MEDIA_ACCEPT } from '../../utils/attachments'
import ChatAttachmentPreview from './ChatAttachmentPreview.vue'
import ChatCompressDialog from './ChatCompressDialog.vue'
import ChatReplyBar from './ChatReplyBar.vue'

const props = defineProps<{
    bar: { icon: string, title: string, text: string } | null
    editing: boolean
    sending: boolean
}>()

const text = defineModel<string>('text', { required: true })
const file = defineModel<File | null>('file', { required: true })

const emit = defineEmits<{ send: [], cancelBar: [] }>()

const COUNTER_FROM = 200

const root = ref<HTMLElement | null>(null)
const picker = ref<HTMLInputElement | null>(null)
const askCompress = ref<File | null>(null)
const preparing = ref(false)

const remaining = computed(() => CHAT_MAX_BODY_LENGTH - text.value.length)
const locked = computed(() => props.sending || preparing.value)
const canSend = computed(() =>
    !locked.value && remaining.value >= 0 && (text.value.trim() !== '' || file.value !== null || props.editing))

// Enter sends only with a precise pointer: on a phone Enter is a new line and the button sends.
const enterSends = window.matchMedia('(pointer: fine)').matches

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && props.bar !== null) {
        event.preventDefault()
        emit('cancelBar')
        return
    }
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing && enterSends) {
        event.preventDefault()
        if (canSend.value) emit('send')
    }
}

async function onPaste(event: ClipboardEvent): Promise<void> {
    if (locked.value || props.editing) return
    const image = [...(event.clipboardData?.files ?? [])].find((f) => isImageMime(f.type))
    if (image === undefined) return
    event.preventDefault()
    preparing.value = true
    try {
        file.value = await imageToWebp(image)
    } finally {
        preparing.value = false
    }
}

function onPicked(event: Event): void {
    const target = event.target as HTMLInputElement
    const picked = target.files?.[0] ?? null
    target.value = ''
    if (picked === null) return
    if (isImageMime(picked.type) && picked.type !== 'image/gif') {
        askCompress.value = picked
        return
    }
    file.value = picked
}

async function onCompressChoice(compress: boolean): Promise<void> {
    const picked = askCompress.value
    askCompress.value = null
    if (picked === null) return
    if (!compress) {
        file.value = picked
        return
    }
    preparing.value = true
    try {
        file.value = await imageToWebp(picked)
    } finally {
        preparing.value = false
    }
}

async function focus(): Promise<void> {
    await nextTick()
    root.value?.querySelector('textarea')?.focus()
}

defineExpose({ focus })
</script>

<template>
    <div ref="root" class="border-t border-line bg-panel px-3 py-2 sm:px-6">
        <ChatReplyBar v-if="bar" v-bind="bar" @cancel="emit('cancelBar')"/>
        <ChatAttachmentPreview v-if="file" :file="file" :sending="sending" @remove="file = null"/>
        <div class="flex items-end gap-2">
            <Textarea
                v-model="text"
                auto-resize rows="1"
                class="max-h-48 min-w-0 flex-1 overflow-y-auto"
                placeholder="Message"
                :disabled="locked"
                @keydown="onKeydown"
                @paste="onPaste"/>
            <Button
                text severity="secondary" icon="fa-solid fa-paperclip"
                aria-label="Attach a file" title="Attach a file"
                :disabled="locked || editing"
                @click="picker?.click()"/>
            <Button
                icon="fa-solid fa-paper-plane"
                :aria-label="editing ? 'Save' : 'Send'" :title="editing ? 'Save' : 'Send'"
                :loading="sending" :disabled="!canSend"
                @click="emit('send')"/>
            <input ref="picker" type="file" class="hidden" :accept="MEDIA_ACCEPT" @change="onPicked">
        </div>
        <p
            v-if="remaining < COUNTER_FROM"
            class="mt-1 text-right text-xs" :class="remaining < 0 ? 'text-danger-text' : 'text-faint'">
            {{ remaining }}</p>
        <ChatCompressDialog
            v-if="askCompress" :file="askCompress"
            @choose="onCompressChoice" @close="askCompress = null"/>
    </div>
</template>
