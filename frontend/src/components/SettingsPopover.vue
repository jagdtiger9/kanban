<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import Popover from 'primevue/popover'
import { useConfirm } from 'primevue/useconfirm'
import { useTheme } from '../composables/useTheme'
import { useAuthStore } from '../stores/auth'
import { useUserEventsStore } from '../stores/userEvents'

// Quick settings under the avatar: theme and logout; everything else is behind More.
// A small popover without a backdrop, sized to its content.
const router = useRouter()
const auth = useAuthStore()
const events = useUserEventsStore()
const confirm = useConfirm()
const { isDark, toggleTheme } = useTheme()

const popover = ref<InstanceType<typeof Popover> | null>(null)

function toggle(event: Event): void {
    popover.value?.toggle(event)
}

function hide(): void {
    popover.value?.hide()
}

async function logout(): Promise<void> {
    events.reset()
    await auth.logout()
    await router.push({ name: 'login' })
}

function askLogout(): void {
    hide()
    confirm.require({
        header: 'Log out',
        message: 'Log out of your account?',
        acceptProps: { label: 'Log out' },
        rejectProps: { label: 'Cancel', severity: 'secondary' },
        accept: logout,
    })
}

defineExpose({ toggle })
</script>

<template>
    <Popover ref="popover" :pt="{ content: 'p-1' }">
        <nav class="flex min-w-40 flex-col gap-0.5">
            <button
                type="button"
                class="flex cursor-pointer items-center justify-between gap-6 rounded-lg px-2 py-1.5 text-left text-body transition-colors hover:bg-raised hover:text-strong"
                :title="isDark ? 'Switch to light theme' : 'Switch to dark theme'"
                @click="toggleTheme">
                <span>Theme</span>
                <i class="fa-solid" :class="isDark ? 'fa-sun text-yellow-500' : 'fa-moon text-mist-600'"></i>
            </button>
            <button
                type="button"
                class="flex cursor-pointer items-center justify-between gap-6 rounded-lg px-2 py-1.5 text-left text-body transition-colors hover:bg-raised hover:text-strong"
                @click="askLogout">
                <span>Logout</span>
                <i class="fa-solid fa-right-from-bracket"></i>
            </button>
            <RouterLink
                :to="{ name: 'settings' }"
                class="flex items-center justify-between gap-6 rounded-lg px-2 py-1.5 text-body transition-colors hover:bg-raised hover:text-strong"
                @click="hide">
                <span>More</span>
                <i class="fa-solid fa-chevron-right"></i>
            </RouterLink>
        </nav>
    </Popover>
</template>
