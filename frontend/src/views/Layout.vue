<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, provide, ref, watch } from 'vue'
import AppHeader from '../components/AppHeader.vue'
import CallLayer from '../call/CallLayer.vue'
import { useAuthStore } from '../stores/auth'
import { useProjectsStore } from '../stores/projects'
import { useUserEventsStore } from '../stores/userEvents'
import { useUserRealtime } from '../composables/useUserRealtime'
import { useOnlinePresence } from '../composables/useOnlinePresence'
import { openNotificationsKey } from '../composables/notificationsDrawer'

const auth = useAuthStore()
const projects = useProjectsStore()
const events = useUserEventsStore()

// Lives with the layout: closed whenever the app mounts, nothing to reset by hand.
const notificationsOpen = ref(false)
provide(openNotificationsKey, () => {
    notificationsOpen.value = true
})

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
        <AppHeader v-model:notifications-open="notificationsOpen"/>

        <RouterView/>

        <CallLayer/>
    </div>
</template>
