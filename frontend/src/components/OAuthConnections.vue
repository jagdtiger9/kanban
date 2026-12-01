<script setup lang="ts">
import { onMounted, ref } from 'vue'
import Button from 'primevue/button'
import { listOAuthConnections, revokeOAuthConnection, type OAuthConnection } from '../api/oauth'
import { ApiError } from '../api/client'

const connections = ref<OAuthConnection[] | null>(null)
const error = ref<string | null>(null)
const revoking = ref<string | null>(null)

onMounted(load)

async function load(): Promise<void> {
    try {
        connections.value = await listOAuthConnections()
    } catch (e) {
        error.value = e instanceof ApiError ? e.message : 'Something went wrong'
    }
}

async function revoke(connection: OAuthConnection): Promise<void> {
    error.value = null
    revoking.value = connection.id
    try {
        await revokeOAuthConnection(connection.id)
        connections.value = (connections.value ?? []).filter((c) => c.id !== connection.id)
    } catch (e) {
        error.value = e instanceof ApiError ? e.message : 'Something went wrong'
    } finally {
        revoking.value = null
    }
}

function formatDate(iso: string): string {
    return new Date(iso).toLocaleString()
}
</script>

<template>
    <section class="w-full max-w-sm rounded-2xl border border-line bg-panel/60 p-8 shadow-xl">
        <div class="mb-6 text-center">
            <h2 class="text-2xl font-semibold">Connected applications</h2>
            <p class="mt-1 text-sm text-muted">ChatGPT, Claude and other apps you allowed to use your boards</p>
        </div>

        <p v-if="error" class="mb-4 rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-sm text-danger-text">
            {{ error }}
        </p>

        <p v-if="connections !== null && connections.length === 0" class="text-center text-sm text-muted">
            No connected applications.
        </p>

        <ul v-else-if="connections !== null" class="space-y-3">
            <li v-for="connection in connections" :key="connection.id"
                class="flex items-center gap-3 rounded-lg border border-line bg-panel px-3 py-2">
                <div class="min-w-0 flex-1">
                    <p class="truncate font-medium text-strong">{{ connection.clientName }}</p>
                    <p class="text-xs text-muted">
                        Connected {{ formatDate(connection.connectedAt) }}
                        <template v-if="connection.lastUsedAt"> · used {{ formatDate(connection.lastUsedAt) }}</template>
                    </p>
                </div>
                <Button
                    label="Disconnect"
                    size="small"
                    severity="danger"
                    :disabled="revoking === connection.id"
                    @click="revoke(connection)"
                />
            </li>
        </ul>
    </section>
</template>
