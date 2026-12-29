<script setup lang="ts">
import { onMounted, ref } from 'vue'
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import InputNumber from 'primevue/inputnumber'
import InputText from 'primevue/inputtext'
import EmailTemplateDialog from '../components/EmailTemplateDialog.vue'
import { ApiError } from '../api/client'
import {
    getRegistrationSettings,
    resetEmailTemplate,
    sendTestEmail,
    updateEmailTemplate,
    updateRegistrationSettings,
} from '../api/registrationSettings'
import type { EmailTemplateKind, RegistrationNumbers, RegistrationSettingsPayload } from '../api/registrationSettings'
import { useAuthStore } from '../stores/auth'

const letters: { kind: EmailTemplateKind, title: string, needsLink: boolean }[] = [
    { kind: 'confirmation', title: 'Registration letter', needsLink: true },
    { kind: 'password_reset', title: 'Password reset letter', needsLink: true },
    { kind: 'welcome', title: 'Letter after registration', needsLink: false },
]

const auth = useAuthStore()

const settings = ref<RegistrationSettingsPayload | null>(null)
const numbers = ref<RegistrationNumbers>({ requestsPerHour: 5, linkTtlHours: 24, unconfirmedTtlHours: 25 })
const error = ref<string | null>(null)
const notice = ref<string | null>(null)
const saving = ref(false)

const editing = ref<(typeof letters)[number] | null>(null)
const editError = ref<string | null>(null)

const testing = ref<(typeof letters)[number] | null>(null)
const testEmail = ref('')
const testError = ref<string | null>(null)

function apply(payload: RegistrationSettingsPayload): void {
    settings.value = payload
    numbers.value = {
        requestsPerHour: payload.requestsPerHour,
        linkTtlHours: payload.linkTtlHours,
        unconfirmedTtlHours: payload.unconfirmedTtlHours,
    }
}

function message(e: unknown): string {
    return e instanceof ApiError ? (e.errors[0]?.message ?? e.message) : 'Something went wrong'
}

onMounted(async () => {
    try {
        apply(await getRegistrationSettings())
    } catch (e) {
        error.value = message(e)
    }
})

async function saveNumbers(): Promise<void> {
    error.value = null
    notice.value = null
    saving.value = true
    try {
        apply(await updateRegistrationSettings(numbers.value))
        notice.value = 'Saved.'
    } catch (e) {
        error.value = message(e)
    } finally {
        saving.value = false
    }
}

function openEditor(letter: (typeof letters)[number]): void {
    editError.value = null
    editing.value = letter
}

async function saveTemplate(template: { subject: string, markdown: string, html: string }): Promise<void> {
    if (!editing.value) return
    editError.value = null
    saving.value = true
    try {
        apply(await updateEmailTemplate(editing.value.kind, template))
        editing.value = null
    } catch (e) {
        editError.value = message(e)
    } finally {
        saving.value = false
    }
}

async function restoreTemplate(): Promise<void> {
    if (!editing.value) return
    saving.value = true
    try {
        apply(await resetEmailTemplate(editing.value.kind))
        editing.value = null
    } catch (e) {
        editError.value = message(e)
    } finally {
        saving.value = false
    }
}

function openTest(letter: (typeof letters)[number]): void {
    testError.value = null
    testEmail.value = auth.user?.email ?? ''
    testing.value = letter
}

async function sendTest(): Promise<void> {
    if (!testing.value) return
    testError.value = null
    saving.value = true
    try {
        notice.value = (await sendTestEmail(testing.value.kind, testEmail.value)).message
        testing.value = null
    } catch (e) {
        testError.value = message(e)
    } finally {
        saving.value = false
    }
}
</script>

<template>
    <div class="w-full max-w-2xl">
        <h1 class="mb-6 text-2xl font-semibold">Registration settings</h1>

        <p v-if="error" class="mb-4 rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-danger-text">{{ error }}</p>
        <p v-if="notice" class="mb-4 rounded-lg border border-line bg-panel px-3 py-2 text-body">{{ notice }}</p>

        <template v-if="settings">
            <form class="mb-8 space-y-4" @submit.prevent="saveNumbers">
                <div>
                    <label for="requests-per-hour" class="mb-1 block font-medium text-body">Requests per hour from one IP</label>
                    <InputNumber v-model="numbers.requestsPerHour" input-id="requests-per-hour" :min="1" :max="1000" :allow-empty="false" size="small"/>
                    <p class="mt-1 text-xs text-faint">Registration, password reset and new confirmation letters share this limit.</p>
                </div>
                <div>
                    <label for="link-ttl" class="mb-1 block font-medium text-body">Links in letters are valid, hours</label>
                    <InputNumber v-model="numbers.linkTtlHours" input-id="link-ttl" :min="1" :max="720" :allow-empty="false" size="small"/>
                </div>
                <div>
                    <label for="unconfirmed-ttl" class="mb-1 block font-medium text-body">Delete unconfirmed accounts after, hours</label>
                    <InputNumber v-model="numbers.unconfirmedTtlHours" input-id="unconfirmed-ttl" :min="1" :max="720" :allow-empty="false" size="small"/>
                    <p class="mt-1 text-xs text-faint">Not shorter than the link lifetime.</p>
                </div>
                <Button type="submit" label="Save" size="small" :loading="saving" :disabled="saving"/>
            </form>

            <h2 class="mb-3 text-lg font-semibold">Letters</h2>
            <ul class="divide-y divide-line rounded-lg border border-line">
                <li v-for="letter in letters" :key="letter.kind" class="flex items-center justify-between gap-3 px-3 py-2">
                    <div class="min-w-0">
                        <p class="text-body">{{ letter.title }}</p>
                        <p class="truncate text-xs text-faint">
                            {{ settings.emailTemplates[letter.kind].subject }}
                            <span v-if="settings.emailTemplates[letter.kind].isDefault"> · built-in</span>
                        </p>
                    </div>
                    <div class="flex shrink-0 gap-2">
                        <Button label="Edit" size="small" severity="secondary" @click="openEditor(letter)"/>
                        <Button label="Test" size="small" severity="secondary" @click="openTest(letter)"/>
                    </div>
                </li>
            </ul>
        </template>

        <EmailTemplateDialog
            v-if="editing && settings"
            :title="editing.title"
            :template="settings.emailTemplates[editing.kind]"
            :needs-link="editing.needsLink"
            :saving="saving"
            :error="editError"
            @save="saveTemplate"
            @reset="restoreTemplate"
            @close="editing = null"/>

        <Dialog
            v-if="testing"
            :visible="true"
            modal
            :header="`Test: ${testing.title}`"
            class="w-md max-w-[90vw]"
            @update:visible="testing = null">
            <form class="space-y-4" @submit.prevent="sendTest">
                <p class="text-xs text-muted">The saved letter is sent with a link to the sign-in page.</p>
                <p v-if="testError" class="rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-xs text-danger-text">
                    {{ testError }}
                </p>
                <div>
                    <label for="test-email" class="mb-1 block text-body">Send to</label>
                    <InputText id="test-email" v-model="testEmail" type="email" autofocus size="small" class="w-full"/>
                </div>
                <div class="flex justify-end gap-2">
                    <Button severity="secondary" size="small" label="Cancel" @click="testing = null"/>
                    <Button type="submit" size="small" label="Send" :loading="saving" :disabled="saving || testEmail.trim() === ''"/>
                </div>
            </form>
        </Dialog>
    </div>
</template>
