<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, watch } from 'vue'
import AppHeader from '../components/AppHeader.vue'
import CallLayer from '../call/CallLayer.vue'
import { useAuthStore } from '../stores/auth'
import { useProjectsStore } from '../stores/projects'
import { useUserEventsStore } from '../stores/userEvents'
import { useUserRealtime } from '../composables/useUserRealtime'
import { useOnlinePresence } from '../composables/useOnlinePresence'

const auth = useAuthStore()
const projects = useProjectsStore()
const events = useUserEventsStore()

useUserRealtime(computed(() => auth.user?.id ?? null))
useOnlinePresence(computed(() => auth.user?.id ?? null))

watch(
    () => events.unreadCount,
    (count) => {
        document.title = count > 0 ? `(${count}) Kanban` : 'Kanban'
    },
    { immediate: true },
)

onMounted(async () => {
    await projects.fetchProjects()
    void events.load()
})

onBeforeUnmount(() => {
    document.title = 'Kanban'
})
</script>

<template>
    <div class="flex h-screen flex-col">
        <AppHeader/>

        <RouterView/>

        <CallLayer/>
    </div>
</template>
