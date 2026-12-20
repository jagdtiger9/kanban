<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { Divider } from 'primevue'
import Button from 'primevue/button'
import Checkbox from 'primevue/checkbox'
import InputText from 'primevue/inputtext'
import { useConfirm } from 'primevue/useconfirm'
import { ApiError } from '../api/client'
import { useTheme } from '../composables/useTheme'
import { useAuthStore } from '../stores/auth'
import { useUserEventsStore } from '../stores/userEvents'

const router = useRouter()
const auth = useAuthStore()
const events = useUserEventsStore()
const confirm = useConfirm()
const { isDark, toggleTheme } = useTheme()

const name = ref(auth.user?.displayName ?? '')
const nameBusy = ref(false)
const nameError = ref<string | null>(null)
const nameSuccess = ref<string | null>(null)

async function saveName(): Promise<void> {
    nameError.value = null
    nameSuccess.value = null
    nameBusy.value = true
    try {
        await auth.updateDisplayName(name.value)
        name.value = auth.user?.displayName ?? name.value
        nameSuccess.value = 'Name updated'
    } catch (e) {
        nameError.value = e instanceof ApiError
            ? (e.errors[0]?.message ?? e.message)
            : 'Failed to update name'
    } finally {
        nameBusy.value = false
    }
}

const keepOpen = ref(auth.user?.preferences.notificationsKeepOpen ?? false)
const keepOpenBusy = ref(false)
const keepOpenError = ref<string | null>(null)

async function saveKeepOpen(value: boolean): Promise<void> {
    keepOpenError.value = null
    keepOpenBusy.value = true
    try {
        await auth.updatePreferences({ notificationsKeepOpen: value })
    } catch {
        keepOpen.value = !value
        keepOpenError.value = 'Failed to save the setting'
    } finally {
        keepOpenBusy.value = false
    }
}

async function logout(): Promise<void> {
    events.reset()
    await auth.logout()
    await router.push({ name: 'login' })
}

function askLogout(): void {
    confirm.require({
        header: 'Log out',
        message: 'Log out of your account?',
        acceptProps: { label: 'Log out' },
        rejectProps: { label: 'Cancel', severity: 'secondary' },
        accept: logout,
    })
}
</script>

<template>
    <div class="w-full max-w-sm">
        <h1 class="mb-6 text-2xl font-semibold">General</h1>

        <form @submit.prevent="saveName">
            <label for="display-name" class="mb-1 block text-body">Name</label>
            <div class="flex items-center gap-2">
                <InputText
                    id="display-name"
                    v-model="name"
                    maxlength="100"
                    autocomplete="name"
                    size="small"
                    class="min-w-0 flex-1"/>
                <Button
                    type="submit"
                    size="small"
                    label="Save"
                    :disabled="nameBusy || name.trim() === '' || name.trim() === auth.user?.displayName"/>
            </div>
            <p v-if="nameError" class="mt-1 text-xs text-danger-text">{{ nameError }}</p>
            <p v-if="nameSuccess" class="mt-1 text-xs text-body">{{ nameSuccess }}</p>
        </form>

        <Divider/>

        <div class="flex items-center justify-between gap-3">
            <span class="text-body">Theme</span>
            <button
                type="button"
                class="cursor-pointer text-body hover:text-strong"
                :aria-label="isDark ? 'Switch to light theme' : 'Switch to dark theme'"
                :title="isDark ? 'Switch to light theme' : 'Switch to dark theme'"
                @click="toggleTheme">
                <i class="fa-solid fa-lg" :class="isDark ? 'fa-sun text-yellow-500' : 'fa-moon text-mist-600'"></i>
            </button>
        </div>

        <Divider/>

        <div class="flex items-center gap-2">
            <Checkbox
                v-model="keepOpen"
                :binary="true"
                input-id="notifications-keep-open"
                :disabled="keepOpenBusy"
                @update:model-value="(value: boolean) => saveKeepOpen(value)"/>
            <label for="notifications-keep-open" class="cursor-pointer text-body">Keep notifications open after following one</label>
        </div>
        <p v-if="keepOpenError" class="mt-1 text-xs text-danger-text">{{ keepOpenError }}</p>

        <Divider/>

        <Button
            severity="secondary"
            text
            size="small"
            class="justify-start px-0"
            icon="fa-solid fa-right-from-bracket"
            label="Log out"
            @click="askLogout"/>
    </div>
</template>
