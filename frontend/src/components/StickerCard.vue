<script setup lang="ts">
import type { ComponentPublicInstance } from 'vue'
import { nextTick, ref } from 'vue'
import Textarea from 'primevue/textarea'
import { useToast } from 'primevue/usetoast'
import * as boardApi from '../api/board'
import { ApiError } from '../api/client'
import type { BoardCardPayload, CardPayload } from '../api/board'

const props = defineProps<{
    card: BoardCardPayload
    canToggle: boolean
    canManage: boolean
}>()

const emit = defineEmits<{
    toggle: []
    open: []
    remove: []
    updated: [patch: Partial<CardPayload>]
}>()

const toast = useToast()

const editing = ref(false)
const titleDraft = ref('')
const saving = ref(false)
const titleInput = ref<ComponentPublicInstance | null>(null)

function onTitleClick(): void {
    if (props.canToggle) {
        emit('toggle')
    } else {
        emit('open')
    }
}

async function startEdit(): Promise<void> {
    if (!props.canManage) {
        toast.add({
            severity: 'warn',
            summary: 'Only the card creator or a project admin can edit the title',
            life: 3000,
        })
        return
    }
    titleDraft.value = props.card.title
    editing.value = true
    await nextTick()
    const element = titleInput.value?.$el
    if (element instanceof HTMLTextAreaElement) element.focus()
}

function cancelEdit(): void {
    if (saving.value) return
    editing.value = false
}

async function saveTitle(): Promise<void> {
    const value = titleDraft.value.trim()
    if (value === '' || saving.value) return
    saving.value = true
    try {
        const updated = await boardApi.updateCard(props.card.id, value, props.card.description)
        emit('updated', { title: updated.title })
        editing.value = false
    } catch (e) {
        toast.add({
            severity: 'error',
            summary: e instanceof ApiError ? e.message : 'Failed to save title',
            life: 4000,
        })
    } finally {
        saving.value = false
    }
}
</script>

<template>
    <div
        class="board-card group flex w-full shrink-0 items-center gap-2 rounded-lg border border-line bg-raised p-3 shadow-card transition-colors hover:border-line-emphasis"
        :class="{ 'opacity-50': card.archived, 'border-2! border-blue-500!' : card.completedAt === null }"
        :data-card-id="card.id">
        <button
            v-if="canToggle"
            type="button"
            class="sticker-check shrink-0 cursor-pointer rounded-sm focus-visible:outline-2 focus-visible:outline-brand"
            :class="card.completedAt === null ? 'text-brand-text' : 'text-muted hover:text-strong'"
            :title="card.completedAt === null ? 'Mark done' : 'Mark not done'"
            :aria-label="card.completedAt === null ? 'Mark done' : 'Mark not done'"
            @click.stop="emit('toggle')">
            <i :class="card.completedAt === null ? 'fa-regular fa-square-check' : 'fa-solid fa-square-check'" aria-hidden="true"/>
        </button>
        <span
            v-else
            class="sticker-check shrink-0"
            :class="card.completedAt === null ? 'text-muted' : 'text-brand-text'">
            <i :class="card.completedAt === null ? 'fa-regular fa-square-check' : 'fa-solid fa-square-check'" aria-hidden="true"/>
        </span>
        <Textarea
            v-if="editing"
            ref="titleInput"
            v-model="titleDraft"
            class="min-w-0 flex-1 resize-none"
            rows="1"
            auto-resize
            :disabled="saving"
            :placeholder="card.title"
            @keydown.enter.prevent="saveTitle"
            @keydown.esc="cancelEdit"
            @blur="cancelEdit"/>
        <button
            v-else
            type="button"
            class="min-w-0 flex-1 cursor-pointer truncate rounded-sm text-left break-words focus-visible:outline-2 focus-visible:outline-brand"
            :class="{ 'line-through text-muted': card.completedAt !== null }"
            :title="canToggle ? 'Toggle done' : 'Open card'"
            @click.stop="onTitleClick">
            {{ card.title }}
        </button>
        <template v-if="!editing">
            <button
                type="button"
                class="sticker-edit shrink-0 cursor-pointer rounded-sm text-muted opacity-100 hover:text-strong focus-visible:outline-2 focus-visible:outline-brand pointer-fine:opacity-0 pointer-fine:group-hover:opacity-100 pointer-fine:group-focus-within:opacity-100"
                title="Edit title"
                aria-label="Edit title"
                @click.stop="startEdit">
                <i class="fa-solid fa-pen-to-square" aria-hidden="true"/>
            </button>
            <button
                type="button"
                class="sticker-delete shrink-0 cursor-pointer rounded-sm text-muted opacity-100 hover:text-danger-text focus-visible:outline-2 focus-visible:outline-brand pointer-fine:opacity-0 pointer-fine:group-hover:opacity-100 pointer-fine:group-focus-within:opacity-100"
                title="Delete sticker"
                aria-label="Delete sticker"
                @click.stop="emit('remove')">
                <i class="fa-solid fa-trash-can" aria-hidden="true"/>
            </button>
        </template>
    </div>
</template>
