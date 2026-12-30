<script setup lang="ts">
import { onMounted, ref } from 'vue'
import Button from 'primevue/button'
import InputNumber from 'primevue/inputnumber'
import { getChatSettings, updateChatSettings } from '../api/chat'
import type { ChatSettingsPayload } from '../api/chat'
import { ApiError } from '../api/client'

const settings = ref<ChatSettingsPayload | null>(null)
const error = ref<string | null>(null)
const notice = ref<string | null>(null)
const saving = ref(false)

function message(e: unknown): string {
    return e instanceof ApiError ? (e.errors[0]?.message ?? e.message) : 'Something went wrong'
}

onMounted(async () => {
    try {
        settings.value = await getChatSettings()
    } catch (e) {
        error.value = message(e)
    }
})

async function save(): Promise<void> {
    if (settings.value === null) return
    error.value = null
    notice.value = null
    saving.value = true
    try {
        settings.value = await updateChatSettings(settings.value)
        notice.value = 'Saved.'
    } catch (e) {
        error.value = message(e)
    } finally {
        saving.value = false
    }
}
</script>

<template>
    <div class="w-full max-w-2xl">
        <h1 class="mb-6 text-2xl font-semibold">Chat settings</h1>
        <p v-if="error" class="mb-4 rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-danger-text">{{ error }}</p>
        <p v-if="notice" class="mb-4 rounded-lg border border-line bg-panel px-3 py-2 text-body">{{ notice }}</p>
        <form v-if="settings" class="space-y-4" @submit.prevent="save">
            <div>
                <label for="chat-max-retention" class="mb-1 block font-medium text-body">Longest message retention, days</label>
                <InputNumber
                    v-model="settings.maxRetentionDays" input-id="chat-max-retention"
                    :min="1" :max="3650" :allow-empty="false" size="small"/>
                <p class="mt-1 text-xs text-faint">
                    A new board keeps messages this long; boards set to longer are cut down to it.</p>
            </div>
            <div>
                <label for="chat-max-file" class="mb-1 block font-medium text-body">Largest file, MB</label>
                <InputNumber
                    v-model="settings.maxFileMegabytes" input-id="chat-max-file"
                    :min="1" :max="100" :allow-empty="false" size="small"/>
            </div>
            <Button type="submit" label="Save" size="small" :loading="saving" :disabled="saving"/>
        </form>
    </div>
</template>
