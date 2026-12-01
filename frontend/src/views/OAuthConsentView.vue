<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, type LocationQuery } from 'vue-router'
import Button from 'primevue/button'
import {
    decideAuthorization,
    getAuthorizationRequest,
    type AuthorizationDecision,
    type AuthorizationParams,
    type AuthorizationRequestInfo,
} from '../api/oauth'
import { ApiError } from '../api/client'

const OAUTH_PARAMS = ['client_id', 'redirect_uri', 'response_type', 'code_challenge', 'code_challenge_method', 'resource', 'state'] as const

const route = useRoute()

function oauthParams(query: LocationQuery): AuthorizationParams {
    const result: AuthorizationParams = {}
    for (const name of OAUTH_PARAMS) {
        const value = query[name]
        if (typeof value === 'string') {
            result[name] = value
        }
    }
    return result
}

// the consent screen must not be clickable inside someone else's frame
const framed = window.top !== window.self

const info = ref<AuthorizationRequestInfo | null>(null)
// the request the screen shows; the decision is sent for exactly this one
const shown = ref<AuthorizationParams | null>(null)
const error = ref<string | null>(null)
const submitting = ref(false)
// bumped whenever the screen starts showing another request or goes away; an answer that
// arrives for an older one is dropped
let loadId = 0

async function load(): Promise<void> {
    const id = ++loadId
    info.value = null
    shown.value = null
    error.value = null
    submitting.value = false
    if (framed) {
        error.value = 'This page cannot be opened inside another site.'
        return
    }
    const params = oauthParams(route.query)
    try {
        const result = await getAuthorizationRequest(params)
        if (id !== loadId) {
            return
        }
        info.value = result
        shown.value = params
    } catch (e) {
        if (id === loadId) {
            error.value = e instanceof ApiError ? e.message : 'Something went wrong'
        }
    }
}

onMounted(load)
// the router reuses this component when only the query changes
watch(() => route.query, load)
onBeforeUnmount(() => {
    loadId++
})

async function decide(decision: AuthorizationDecision): Promise<void> {
    if (shown.value === null || info.value === null || submitting.value) {
        return
    }
    const id = loadId
    error.value = null
    submitting.value = true
    try {
        const { redirectTo } = await decideAuthorization(shown.value, decision, info.value.accountId)
        if (id === loadId) {
            window.location.assign(redirectTo)
        }
    } catch (e) {
        if (id === loadId) {
            error.value = e instanceof ApiError ? e.message : 'Something went wrong'
            submitting.value = false
        }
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
                    <span class="font-semibold text-strong">{{ info.accountEmail }}</span>.
                </p>
                <p class="text-sm text-muted">
                    It will see your projects and cards and can change them with your rights. The answer goes
                    to <code>{{ info.redirectHost }}</code>. You can disconnect it at any time in Settings.
                </p>
                <div class="flex gap-2">
                    <Button label="Deny" severity="secondary" class="flex-1" :disabled="submitting || !shown" @click="decide('deny')"/>
                    <Button label="Allow" class="flex-1" :disabled="submitting || !shown" @click="decide('allow')"/>
                </div>
            </div>

            <p v-else class="text-center text-muted">Checking the request…</p>
        </div>
    </div>
</template>
