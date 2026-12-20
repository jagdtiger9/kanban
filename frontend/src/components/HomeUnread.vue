<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import Button from 'primevue/button'
import { listUserEvents } from '../api/userEvents'
import type { UserEventItem } from '../api/userEvents'
import { useOpenNotifications } from '../composables/notificationsDrawer'
import { useUserEventsStore } from '../stores/userEvents'
import { relativeTime } from '../utils/dates'
import { userEventVerb } from '../utils/userEventVerbs'

const LIMIT = 6

const router = useRouter()
const events = useUserEventsStore()
const openNotifications = useOpenNotifications()

const items = ref<UserEventItem[]>([])
const loaded = ref(false)
const error = ref<string | null>(null)

async function load(): Promise<void> {
    error.value = null
    try {
        items.value = (await listUserEvents({ unseenOnly: true, limit: LIMIT })).items
    } catch {
        error.value = 'Failed to load notifications'
    } finally {
        loaded.value = true
    }
}

function open(item: UserEventItem): void {
    items.value = items.value.filter((candidate) => candidate.id !== item.id)
    void events.markItemSeen(item.id)
    if (item.projectId === null) return
    void router.push({
        name: 'project',
        params: { id: item.projectId },
        query: item.cardId !== null ? { card: item.cardId } : {},
    })
}

async function markAll(): Promise<void> {
    items.value = []
    await events.markSeen()
}

// The bell's count moves with realtime events and with the drawer: follow it.
watch(() => events.unreadCount, load)
onMounted(load)
</script>

<template>
    <section class="flex min-w-0 flex-col overflow-hidden rounded-xl border border-line bg-panel shadow-card">
        <header class="flex items-baseline justify-between gap-3 border-b border-line px-4 py-3">
            <h2 class="font-semibold text-strong">Unread</h2>
            <span class="text-xs text-muted">{{ events.unreadCount }}</span>
        </header>

        <p v-if="error" class="px-4 py-3 text-sm text-danger-text">{{ error }}</p>
        <p v-else-if="!loaded" class="px-4 py-3 text-faint">Loading…</p>
        <p v-else-if="items.length === 0" class="px-4 py-3 text-faint">All caught up.</p>
        <ul v-else class="py-1">
            <li v-for="item in items" :key="item.id">
                <button
                    type="button"
                    class="flex w-full cursor-pointer items-start gap-2 px-4 py-2 text-left transition-colors hover:bg-raised"
                    @click="open(item)">
                    <span class="mt-1.5 size-2 shrink-0 rounded-full bg-warn" aria-hidden="true"></span>
                    <span class="min-w-0">
                        <span class="block text-sm leading-snug text-body">
                            <span class="font-medium text-strong">{{ item.actorName ?? 'Someone' }}</span>
                            {{ userEventVerb(item) }}
                        </span>
                        <span class="block text-xs text-faint">
                            <template v-if="item.projectName">{{ item.projectName }} · </template>{{ relativeTime(item.occurredOn) }}
                        </span>
                    </span>
                </button>
            </li>
        </ul>

        <footer class="mt-auto flex flex-wrap justify-between gap-2 border-t border-line px-2 py-1">
            <Button
                v-if="items.length > 0"
                severity="secondary" text size="small" label="Mark all seen"
                @click="markAll"/>
            <Button
                severity="secondary" text size="small" label="All notifications" class="ml-auto"
                @click="openNotifications"/>
        </footer>
    </section>
</template>
