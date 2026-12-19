<script setup lang="ts">
import { computed } from 'vue'
import { usePresenceStore } from '../stores/presence'

const props = defineProps<{
    userId: string
}>()

const presence = usePresenceStore()

// Grey while presence is unknown or unavailable, as well as when offline.
const online = computed(() => presence.available === true && presence.isOnline(props.userId))
</script>

<template>
    <span
        class="inline-block size-2 shrink-0 rounded-full"
        :class="online ? 'bg-emerald-500' : 'bg-gray-400'"
        :title="online ? 'Online' : 'Offline'"/>
</template>
