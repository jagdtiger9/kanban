<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { ping } from '../api/client'

type ApiState = 'checking' | 'ok' | 'down'

const apiState = ref<ApiState>('checking')

onMounted(async () => {
    try {
        await ping()
        apiState.value = 'ok'
    } catch {
        apiState.value = 'down'
    }
})
</script>

<template>
    <div class="flex items-center gap-1.5 text-xs text-muted">
        <span
            class="size-2 rounded-full"
            :class="apiState === 'ok' ? 'bg-emerald-500' : apiState === 'down' ? 'bg-danger' : 'bg-warn'"
            :title="apiState === 'ok' ? 'api ok' : apiState === 'down' ? 'api down' : 'checking api…'"/>
    </div>
</template>
