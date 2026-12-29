<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import Button from 'primevue/button'
import Checkbox from 'primevue/checkbox'
import InputText from 'primevue/inputtext'
import Password from 'primevue/password'
import { useAuthStore } from '../stores/auth'
import { ApiError } from '../api/client'

const router = useRouter()
const route = useRoute()
const auth = useAuthStore()

const email = ref('')
const password = ref('')
const rememberMe = ref(false)
const error = ref<string | null>(null)
const submitting = ref(false)
// the server's own wording for an account whose email is not confirmed yet
const unconfirmed = computed(() => error.value?.includes('confirm your email') ?? false)

// only a path on this site: `//host` or a full URL would make the login an open redirect
function safeRedirect(value: unknown): string | null {
    return typeof value === 'string' && value.startsWith('/') && !value.startsWith('//') ? value : null
}

async function submit(): Promise<void> {
    error.value = null
    submitting.value = true
    try {
        await auth.login(email.value, password.value, rememberMe.value)
        router.push(safeRedirect(route.query.redirect) ?? { name: 'board' })
    } catch (e) {
        error.value = e instanceof ApiError ? e.message : 'Something went wrong'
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
                <p class="mt-1 text-muted">A small Kanban board for your projects</p>
            </div>

            <form class="space-y-4" @submit.prevent="submit">
                <div v-if="error" class="space-y-2 rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-danger-text">
                    <p>{{ error }}</p>
                    <RouterLink
                        v-if="unconfirmed"
                        :to="{ name: 'resendConfirmation', query: { email } }"
                        class="text-brand-text hover:text-brand-text-hover">
                        Send the confirmation letter again</RouterLink>
                </div>
                <div>
                    <label for="email" class="mb-1 block font-medium text-body">Email</label>
                    <InputText id="email" v-model="email" name="email" type="email" autocomplete="username" placeholder="you@example.com" class="w-full"/>
                </div>
                <div>
                    <div class="mb-1 flex items-baseline justify-between">
                        <label for="password" class="font-medium text-body">Password</label>
                        <RouterLink
                            :to="{ name: 'forgotPassword', query: email ? { email } : {} }"
                            class="text-sm text-brand-text hover:text-brand-text-hover">
                            Forgot password?</RouterLink>
                    </div>
                    <Password
                        v-model="password"
                        input-id="password"
                        :input-props="{ autocomplete: 'current-password' }"
                        placeholder="••••••••"
                        toggle-mask
                        :feedback="false"
                        fluid
                    />
                </div>
                <label for="remember-me" class="flex cursor-pointer items-center gap-2 text-body">
                    <Checkbox v-model="rememberMe" :binary="true" input-id="remember-me"/>
                    Remember me
                </label>
                <Button type="submit" label="Sign in" class="w-full" :disabled="submitting"/>
                <p class="text-center text-muted">
                    No account yet?
                    <RouterLink to="/register" class="text-brand-text hover:text-brand-text-hover">Create one</RouterLink>
                </p>
            </form>
        </div>
    </div>
</template>
