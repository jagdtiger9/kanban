<script setup lang="ts">
import { ref } from 'vue'
import { useRoute } from 'vue-router'
import Button from 'primevue/button'
import InputText from 'primevue/inputtext'
import { forgotPassword, resendConfirmation } from '../api/auth'
import { ApiError } from '../api/client'
import type { MessageResponse } from '../api/auth'
import { useRecaptcha } from '../composables/useRecaptcha'

// One page for both letters a signed-out user can ask for: they differ only in words.
const props = defineProps<{ kind: 'resendConfirmation' | 'forgotPassword' }>()

const texts = {
    resendConfirmation: {
        subtitle: 'Send the confirmation letter again',
        hint: 'Enter the email you registered with. The previous link stops working.',
        button: 'Send letter',
        action: 'resend_confirmation',
        send: resendConfirmation,
    },
    forgotPassword: {
        subtitle: 'Reset your password',
        hint: 'Enter the email of your account and we will send a link to set a new password.',
        button: 'Send link',
        action: 'forgot_password',
        send: forgotPassword,
    },
} satisfies Record<string, { subtitle: string, hint: string, button: string, action: string, send: (email: string, token: string) => Promise<MessageResponse> }>

const route = useRoute()
const recaptcha = useRecaptcha()
const text = texts[props.kind]

const email = ref(typeof route.query.email === 'string' ? route.query.email : '')
const error = ref<string | null>(null)
const sent = ref<string | null>(null)
const submitting = ref(false)

async function submit(): Promise<void> {
    error.value = null
    submitting.value = true
    try {
        sent.value = (await text.send(email.value, await recaptcha.token(text.action))).message
    } catch (e) {
        if (e instanceof ApiError) {
            error.value = e.errors[0]?.message ?? e.message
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
                <p class="mt-1 text-muted">{{ text.subtitle }}</p>
            </div>

            <div v-if="sent" class="space-y-4 text-center">
                <p class="text-body">{{ sent }}</p>
                <p class="pt-2">
                    <RouterLink to="/login" class="text-brand-text hover:text-brand-text-hover">Back to sign in</RouterLink>
                </p>
            </div>

            <form v-else class="space-y-4" @submit.prevent="submit">
                <p v-if="error" class="rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-danger-text">
                    {{ error }}
                </p>
                <p class="text-muted">{{ text.hint }}</p>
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
                </div>
                <Button type="submit" :label="text.button" class="w-full" :disabled="submitting"/>
                <p class="text-center text-muted">
                    <RouterLink to="/login" class="text-brand-text hover:text-brand-text-hover">Back to sign in</RouterLink>
                </p>
            </form>
        </div>
    </div>
</template>
