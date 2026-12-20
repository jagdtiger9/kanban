<script setup lang="ts">
import { useRoute } from 'vue-router'
import Button from 'primevue/button'
import { useUiStore } from '../stores/ui'
import ApiStatus from './ApiStatus.vue'
import HeaderAvatar from './HeaderAvatar.vue'
import Notifications from './Notifications.vue'
import NotificationsBell from './NotificationsBell.vue'

const route = useRoute()
const ui = useUiStore()

// Owned by Layout, so pages can open the drawer too.
const notificationsOpen = defineModel<boolean>('notificationsOpen', { required: true })
</script>

<template>
    <header class="flex h-14 items-center justify-between border-b border-line bg-panel/60 px-4">
        <div class="flex items-center gap-3">
            <Button
                v-if="route.meta.noSidebar !== true"
                aria-label="Open menu"
                aria-controls="app-drawer"
                :aria-expanded="ui.sidebarOpen"
                severity="secondary"
                outlined
                size="small"
                class="lg:hidden"
                label="☰"
                @click="ui.toggleSidebar()"/>
            <RouterLink to="/" class="font-semibold">
                <!--                    <i class="fa-solid fa-dharmachakra"></i>-->
                <i class="fa-solid fa-spinner fa-xl dark:text-yellow-400 text-blue-600"></i>
            </RouterLink>
            <RouterLink to="/" class="font-semibold">
                Flow keeper
            </RouterLink>
        </div>
        <div class="flex items-center gap-3">
            <ApiStatus/>
            <NotificationsBell @open="notificationsOpen = true"/>
            <RouterLink
                :to="{ name: 'settings' }"
                class="text-muted transition-colors hover:text-strong"
                title="Settings"
                aria-label="Settings">
                <i class="fa-solid fa-gear fa-lg" aria-hidden="true"></i>
            </RouterLink>
            <HeaderAvatar/>
        </div>
    </header>

    <Notifications v-model:open="notificationsOpen"/>
</template>
