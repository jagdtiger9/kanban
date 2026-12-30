<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import Button from 'primevue/button'
import InputNumber from 'primevue/inputnumber'
import * as chatApi from '../api/chat'
import { ApiError } from '../api/client'

const props = defineProps<{ id: string }>()

const retentionDays = ref(0)
const maxRetentionDays = ref(0)
const loading = ref(true)
const saving = ref(false)
const error = ref<string | null>(null)
const notice = ref<string | null>(null)

function apply(settings: chatApi.ChatBoardSettingsPayload): void {
    retentionDays.value = settings.retentionDays
    maxRetentionDays.value = settings.maxRetentionDays
}

function message(e: unknown, fallback: string): string {
    return e instanceof ApiError ? (e.errors[0]?.message ?? e.message) : fallback
}

async function load(): Promise<void> {
    loading.value = true
    error.value = null
    try {
        apply(await chatApi.getChatBoardSettings(props.id))
    } catch (e) {
        error.value = message(e, 'Failed to load chat settings')
    } finally {
        loading.value = false
    }
}

async function save(): Promise<void> {
    saving.value = true
    error.value = null
    notice.value = null
    try {
        apply(await chatApi.updateChatBoardSettings(props.id, retentionDays.value))
        notice.value = 'Saved.'
    } catch (e) {
        error.value = message(e, 'Failed to save chat settings')
    } finally {
        saving.value = false
    }
}

onMounted(load)
watch(() => props.id, load)
</script>

<template>
    <div class="w-full max-w-2xl">
        <h1 class="mb-6 text-2xl font-semibold">Chat</h1>
        <p v-if="error" class="mb-4 rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-danger-text">{{ error }}</p>
        <p v-if="notice" class="mb-4 rounded-lg border border-line bg-panel px-3 py-2 text-body">{{ notice }}</p>
        <p v-if="loading" class="text-faint">Loading…</p>
        <form v-else-if="maxRetentionDays > 0" class="space-y-4" @submit.prevent="save">
            <div>
                <label for="chat-retention" class="mb-1 block font-medium text-body">Keep messages, days</label>
                <InputNumber
                    v-model="retentionDays" input-id="chat-retention"
                    :min="1" :max="maxRetentionDays" :allow-empty="false" size="small"/>
                <p class="mt-1 text-xs text-faint">
                    Older messages are deleted with their files. Up to {{ maxRetentionDays }} days.</p>
            </div>
            <Button type="submit" label="Save" size="small" :loading="saving" :disabled="saving"/>
        </form>
    </div>
</template>
