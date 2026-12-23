<script setup lang="ts">
import { computed } from 'vue'
import { Divider } from 'primevue'
import Drawer from 'primevue/drawer'
import { useAuthStore } from '../stores/auth'
import { isAdminTier } from '../utils/roles'
import SettingsGeneral from './SettingsGeneral.vue'

const open = defineModel<boolean>('open', { required: true })
const auth = useAuthStore()

const canManageUsers = computed(() => isAdminTier(auth.user))

const items: { label: string; name: string }[] = [
    { label: 'Avatar', name: 'settingsAvatar' },
    { label: 'Password', name: 'settingsPassword' },
    { label: 'MCP', name: 'settingsMcp' },
    { label: 'Notifications', name: 'settingsNotifications' },
    { label: 'Delete account', name: 'settingsDeleteAccount' },
]

const adminItems: { label: string; name: string }[] = [
    { label: 'Users', name: 'adminUsers' },
]
</script>

<template>
    <Drawer
        v-model:visible="open"
        position="right"
        class="w-100 max-w-[90vw]">
        <template #header>
            <span class="font-semibold text-strong">Settings</span>
        </template>

        <SettingsGeneral/>

        <Divider/>

        <nav class="flex flex-col gap-0.5">
            <RouterLink
                v-for="item in items"
                :key="item.name"
                :to="{ name: item.name }"
                class="rounded-lg px-2 py-1.5 text-body transition-colors hover:bg-raised hover:text-strong"
                exact-active-class="bg-raised font-medium text-strong"
                @click="open = false">
                {{ item.label }}
            </RouterLink>
        </nav>

        <template v-if="canManageUsers">
            <h2 class="mt-4 border-t border-line pt-4 text-xs font-semibold uppercase tracking-wider text-faint">Global admin</h2>
            <nav class="flex flex-col gap-0.5">
                <RouterLink
                    v-for="item in adminItems"
                    :key="item.name"
                    :to="{ name: item.name }"
                    class="rounded-lg px-2 py-1.5 text-body transition-colors hover:bg-raised hover:text-strong"
                    exact-active-class="bg-raised font-medium text-strong"
                    @click="open = false">
                    {{ item.label }}
                </RouterLink>
            </nav>
        </template>
    </Drawer>
</template>
