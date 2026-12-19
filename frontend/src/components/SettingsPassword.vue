<script setup lang="ts">
import { ref } from 'vue'
import Button from 'primevue/button'
import Password from 'primevue/password'
import { useAuthStore } from '../stores/auth'
import { ApiError } from '../api/client'

const auth = useAuthStore()

const currentPassword = ref('')
const newPassword = ref('')
const newPasswordConfirmation = ref('')
const error = ref<string | null>(null)
const fieldErrors = ref<Record<string, string>>({})
const submitting = ref(false)
const success = ref<string | null>(null)

async function submit(): Promise<void> {
    error.value = null
    fieldErrors.value = {}
    success.value = null
    submitting.value = true
    try {
        const response = await auth.changePassword(
            currentPassword.value,
            newPassword.value,
            newPasswordConfirmation.value,
        )
        success.value = response.message
        currentPassword.value = ''
        newPassword.value = ''
        newPasswordConfirmation.value = ''
    } catch (e) {
        if (e instanceof ApiError) {
            for (const fieldError of e.errors) {
                fieldErrors.value[fieldError.property] = fieldError.message
            }
            if (e.errors.length === 0) {
                error.value = e.message
            }
        } else {
            error.value = 'Something went wrong'
        }
    } finally {
        submitting.value = false
    }
}
</script>

<template>
    <div class="w-full max-w-sm">
        <h1 class="mb-6 text-2xl font-semibold">Password</h1>
        <form class="space-y-4" @submit.prevent="submit">
            <p v-if="error" class="rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-danger-text">
                {{ error }}
            </p>
            <p v-if="success"
               class="rounded-lg border border-line bg-panel px-3 py-2 text-body">
                {{ success }}
            </p>
            <div>
                <label for="current-password" class="mb-1 block font-medium text-body">Current password</label>
                <Password
                    v-model="currentPassword"
                    input-id="current-password"
                    :input-props="{ autocomplete: 'current-password' }"
                    toggle-mask
                    :feedback="false"
                    fluid/>
                <p v-if="fieldErrors.currentPassword" class="mt-1 text-xs text-danger-text">
                    {{ fieldErrors.currentPassword }}
                </p>
            </div>
            <div>
                <label for="new-password" class="mb-1 block font-medium text-body">New password</label>
                <Password
                    v-model="newPassword"
                    input-id="new-password"
                    :input-props="{ autocomplete: 'new-password' }"
                    placeholder="At least 8 characters"
                    toggle-mask
                    :feedback="false"
                    fluid/>
                <p v-if="fieldErrors.newPassword" class="mt-1 text-xs text-danger-text">
                    {{ fieldErrors.newPassword }}
                </p>
            </div>
            <div>
                <label for="new-password-confirmation" class="mb-1 block font-medium text-body">
                    Confirm new password
                </label>
                <Password
                    v-model="newPasswordConfirmation"
                    input-id="new-password-confirmation"
                    :input-props="{ autocomplete: 'new-password' }"
                    placeholder="Repeat the new password"
                    toggle-mask
                    :feedback="false"
                    fluid/>
                <p v-if="fieldErrors.newPasswordConfirmation" class="mt-1 text-xs text-danger-text">
                    {{ fieldErrors.newPasswordConfirmation }}
                </p>
            </div>
            <Button type="submit" label="Change password" class="w-full" :disabled="submitting"/>
        </form>
    </div>
</template>
