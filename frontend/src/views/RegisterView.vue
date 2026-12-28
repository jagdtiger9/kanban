<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue'
import Button from 'primevue/button'
import InputText from 'primevue/inputtext'
import Password from 'primevue/password'
import { useAuthStore } from '../stores/auth'
import { ApiError } from '../api/client'
import { resendConfirmation } from '../api/auth'
import { useRecaptcha } from '../composables/useRecaptcha'

type State = 'form' | 'registered' | 'alreadyRegistered'

const auth = useAuthStore()
const recaptcha = useRecaptcha()

const email = ref('')
const password = ref('')
const error = ref<string | null>(null)
const fieldErrors = ref<Record<string, string>>({})
const submitting = ref(false)
const state = ref<State>('form')

const RESEND_DELAY_SECONDS = 60
const resendIn = ref(0)
const resending = ref(false)
const resendNotice = ref<string | null>(null)
let resendTimer: ReturnType<typeof setInterval> | null = null

const resendLabel = computed(() =>
    resendIn.value > 0 ? `Send again in 0:${String(resendIn.value).padStart(2, '0')}` : 'Send again',
)

function startResendCountdown(): void {
    resendIn.value = RESEND_DELAY_SECONDS
    if (resendTimer) clearInterval(resendTimer)
    resendTimer = setInterval(() => {
        resendIn.value -= 1
        if (resendIn.value <= 0 && resendTimer) {
            clearInterval(resendTimer)
            resendTimer = null
        }
    }, 1000)
}

onBeforeUnmount(() => {
    if (resendTimer) clearInterval(resendTimer)
})

async function resend(): Promise<void> {
    resendNotice.value = null
    resending.value = true
    try {
        resendNotice.value = (await resendConfirmation(email.value, await recaptcha.token('resend_confirmation'))).message
        startResendCountdown()
    } catch (e) {
        resendNotice.value = e instanceof ApiError ? e.message : 'Something went wrong'
    } finally {
        resending.value = false
    }
}

async function submit(): Promise<void> {
    error.value = null
    fieldErrors.value = {}
    submitting.value = true
    try {
        await auth.register(email.value, password.value, await recaptcha.token('register'))
        state.value = 'registered'
        startResendCountdown()
    } catch (e) {
        if (e instanceof ApiError && e.status === 409) {
            state.value = 'alreadyRegistered'
        } else if (e instanceof ApiError) {
            for (const fieldError of e.errors) {
                fieldErrors.value[fieldError.property] = fieldError.message
            }
            if (e.errors.length === 0) {
                error.value = e.message
            }
        } else {
            error.value = e instanceof Error ? e.message : 'Something went wrong'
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
                <p class="mt-1 text-muted">
                    {{ state === 'registered' ? 'Check your inbox' : state === 'alreadyRegistered' ? 'Already registered' : 'Create your account' }}
                </p>
            </div>

            <div v-if="state === 'registered'" class="space-y-4 text-center">
                <p class="text-body">
                    We sent a confirmation email to<br><span class="font-medium break-all">{{ email }}</span>
                </p>
                <p class="text-muted">Open the link in the message to activate your account.</p>
                <div class="space-y-2">
                    <p class="text-muted">No letter?</p>
                    <Button
                        :label="resendLabel"
                        severity="secondary"
                        size="small"
                        :loading="resending"
                        :disabled="resending || resendIn > 0"
                        @click="resend"/>
                    <p v-if="resendNotice" class="text-xs text-muted">{{ resendNotice }}</p>
                </div>
                <p class="pt-2">
                    <RouterLink to="/login" class="text-brand-text hover:text-brand-text-hover">Back to sign in</RouterLink>
                </p>
            </div>

            <div v-else-if="state === 'alreadyRegistered'" class="space-y-4 text-center">
                <p class="text-body">
                    The email <span class="font-medium break-all">{{ email }}</span> is already registered.
                </p>
                <div class="flex flex-col gap-2 pt-2">
                    <RouterLink to="/login" class="text-brand-text hover:text-brand-text-hover">Sign in</RouterLink>
                    <RouterLink :to="{ name: 'forgotPassword', query: { email } }" class="text-brand-text hover:text-brand-text-hover">
                        Reset password</RouterLink>
                </div>
            </div>

            <form v-else class="space-y-4" @submit.prevent="submit">
                <p v-if="error" class="rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-danger-text">
                    {{ error }}
                </p>
                <div>
                    <label for="email" class="mb-1 block font-medium text-body">Email</label>
                    <InputText
                        id="email"
                        v-model="email"
                        name="email"
                        type="email"
                        autocomplete="username"
                        placeholder="you@example.com"
                        class="w-full"/>
                    <p v-if="fieldErrors.email" class="mt-1 text-xs text-danger-text">{{ fieldErrors.email }}</p>
                </div>
                <div>
                    <label for="password" class="mb-1 block font-medium text-body">Password</label>
                    <Password
                        v-model="password"
                        input-id="password"
                        :input-props="{ name: 'password', autocomplete: 'new-password' }"
                        placeholder="At least 6 characters"
                        toggle-mask
                        :feedback="false"
                        fluid
                    />
                    <p v-if="fieldErrors.password" class="mt-1 text-xs text-danger-text">{{ fieldErrors.password }}</p>
                </div>
                <Button type="submit" label="Create account" class="w-full" :disabled="submitting"/>
                <p class="text-center text-muted">
                    Already registered?
                    <RouterLink to="/login" class="text-brand-text hover:text-brand-text-hover">Sign in</RouterLink>
                </p>
            </form>
        </div>
    </div>
</template>
