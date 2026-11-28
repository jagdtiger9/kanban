<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute } from 'vue-router'
import Button from 'primevue/button'
import { decideAuthorization, getAuthorizationRequest, type AuthorizationParams, type AuthorizationRequestInfo } from '../api/oauth'
import { ApiError } from '../api/client'
import { useAuthStore } from '../stores/auth'

const OAUTH_PARAMS = ['client_id', 'redirect_uri', 'response_type', 'code_challenge', 'code_challenge_method', 'resource', 'state'] as const

const route = useRoute()
const auth = useAuthStore()

const params = computed<AuthorizationParams>(() => {
    const result: AuthorizationParams = {}
    for (const name of OAUTH_PARAMS) {
        const value = route.query[name]
        if (typeof value === 'string') {
            result[name] = value
        }
    }
    return result
})

// the consent screen must not be clickable inside someone else's frame
const framed = window.top !== window.self

const info = ref<AuthorizationRequestInfo | null>(null)
const error = ref<string | null>(null)
const submitting = ref(false)

onMounted(async () => {
    if (framed) {
        error.value = 'This page cannot be opened inside another site.'
        return
    }
    try {
        info.value = await getAuthorizationRequest(params.value)
    } catch (e) {
        error.value = e instanceof ApiError ? e.message : 'Something went wrong'
    }
})

async function decide(approve: boolean): Promise<void> {
    error.value = null
    submitting.value = true
    try {
        const { redirectTo } = await decideAuthorization(params.value, approve)
        window.location.assign(redirectTo)
    } catch (e) {
        error.value = e instanceof ApiError ? e.message : 'Something went wrong'
        submitting.value = false
    }
}
</script>

<template>
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="w-full max-w-sm rounded-2xl border border-line bg-panel/60 p-8 shadow-xl">
            <div class="mb-6 text-center">
                <div class="mx-auto mb-3 flex size-12 items-center justify-center rounded-xl bg-brand text-xl font-bold text-white">
                    C
                </div>
                <h1 class="text-2xl font-semibold">Kanban</h1>
                <p class="mt-1 text-muted">Connect an application</p>
            </div>

            <p v-if="error" class="rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-danger-text">
                {{ error }}
            </p>

            <div v-else-if="info" class="space-y-4">
                <p class="text-body">
                    <span class="font-semibold text-strong">{{ info.clientName }}</span>
                    wants to work with your boards as
                    <span class="font-semibold text-strong">{{ auth.user?.email }}</span>.
                </p>
                <p class="text-sm text-muted">
                    It will see your projects and cards and can change them with your rights. The answer goes
                    to <code>{{ info.redirectHost }}</code>. You can disconnect it at any time in Settings.
                </p>
                <div class="flex gap-2">
                    <Button label="Deny" severity="secondary" class="flex-1" :disabled="submitting" @click="decide(false)"/>
                    <Button label="Allow" class="flex-1" :disabled="submitting" @click="decide(true)"/>
                </div>
            </div>

            <p v-else class="text-center text-muted">Checking the request…</p>
        </div>
    </div>
</template>
