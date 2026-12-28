<script setup lang="ts">
import { ref } from 'vue'
import { useRoute } from 'vue-router'
import Button from 'primevue/button'
import Password from 'primevue/password'
import { resetPassword } from '../api/auth'
import { ApiError } from '../api/client'

const route = useRoute()

const password = ref('')
const error = ref<string | null>(null)
const fieldError = ref<string | null>(null)
const done = ref<string | null>(null)
const submitting = ref(false)

async function submit(): Promise<void> {
    error.value = null
    fieldError.value = null
    submitting.value = true
    try {
        done.value = (await resetPassword(String(route.params.token), password.value)).message
    } catch (e) {
        if (e instanceof ApiError && e.errors.length > 0) {
            fieldError.value = e.errors[0]?.message ?? null
        } else {
            error.value = e instanceof ApiError ? e.message : 'Something went wrong'
        }
    } finally {
        submitting.value = false
    }
}
</script>

<template>
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="w-full max-w-sm rounded-2xl border border-line bg-panel/60 p-8 shadow-xl">
            <div class="mb-8 text-center">
                <div class="mx-auto mb-3 flex size-12 items-center justify-center rounded-xl bg-brand text-xl font-bold text-white">
                    C
                </div>
                <h1 class="text-2xl font-semibold">Kanban</h1>
                <p class="mt-1 text-muted">Set a new password</p>
            </div>

            <div v-if="done" class="space-y-4 text-center">
                <p class="text-body">{{ done }}</p>
                <p class="pt-2">
                    <RouterLink to="/login" class="text-brand-text hover:text-brand-text-hover">Sign in</RouterLink>
                </p>
            </div>

            <form v-else class="space-y-4" @submit.prevent="submit">
                <div v-if="error" class="space-y-2 rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-danger-text">
                    <p>{{ error }}</p>
                    <RouterLink :to="{ name: 'forgotPassword' }" class="text-brand-text hover:text-brand-text-hover">
                        Request a new link</RouterLink>
                </div>
                <div>
                    <label for="password" class="mb-1 block font-medium text-body">New password</label>
                    <Password
                        v-model="password"
                        input-id="password"
                        :input-props="{ name: 'password', autocomplete: 'new-password' }"
                        placeholder="At least 6 characters"
                        toggle-mask
                        :feedback="false"
                        fluid
                    />
                    <p v-if="fieldError" class="mt-1 text-xs text-danger-text">{{ fieldError }}</p>
                </div>
                <Button type="submit" label="Save password" class="w-full" :disabled="submitting"/>
            </form>
        </div>
    </div>
</template>
