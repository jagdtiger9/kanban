<script setup lang="ts">
import { OverlayBadge } from 'primevue'
import { useUserEventsStore } from '../stores/userEvents'

const emit = defineEmits<{
    open: []
}>()

const events = useUserEventsStore()
</script>

<template>
    <button
        type="button"
        class="cursor-pointer text-white/70 hover:text-white"
        :aria-label="events.unreadCount > 0 ? `Notifications (${events.unreadCount} unread)` : 'Notifications'"
        title="Notifications"
        @click="emit('open')">
        <OverlayBadge
            v-if="events.unreadCount"
            :value="events.unreadCount > 9 ? '9+' : events.unreadCount"
            size="small" severity="warn">
            <i class="fa-regular fa-bell fa-lg text-body"></i>
        </OverlayBadge>
        <i v-else class="fa-regular fa-bell fa-lg text-body"></i>
    </button>
</template>
