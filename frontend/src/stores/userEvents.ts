import { ref } from 'vue'
import { defineStore } from 'pinia'
import * as userEventsApi from '../api/userEvents'
import type { UserEventItem } from '../api/userEvents'

export const useUserEventsStore = defineStore('userEvents', () => {
    const items = ref<UserEventItem[]>([])
    const unreadCount = ref(0)
    const cursor = ref<string | null>(null)
    const loading = ref(false)
    const initialized = ref(false)
    const error = ref<string | null>(null)
    const projectFilter = ref<string | null>(null)
    const unseenOnly = ref(false)

    async function load(): Promise<void> {
        if (loading.value) return
        loading.value = true
        error.value = null
        try {
            const [page, unread] = await Promise.all([
                userEventsApi.listUserEvents({
                    projectId: projectFilter.value,
                    unseenOnly: unseenOnly.value,
                }),
                userEventsApi.getUnreadUserEventCount(),
            ])
            items.value = page.items
            cursor.value = page.nextCursor
            unreadCount.value = unread.count
        } catch (e) {
            error.value = e instanceof Error ? e.message : 'Failed to load notifications'
        } finally {
            loading.value = false
            initialized.value = true
        }
    }

    async function loadMore(): Promise<void> {
        if (cursor.value === null || loading.value) return
        loading.value = true
        error.value = null
        try {
            const page = await userEventsApi.listUserEvents({
                cursor: cursor.value,
                projectId: projectFilter.value,
                unseenOnly: unseenOnly.value,
            })
            const known = new Set(items.value.map((item) => item.id))
            items.value.push(...page.items.filter((item) => !known.has(item.id)))
            cursor.value = page.nextCursor
        } catch (e) {
            error.value = e instanceof Error ? e.message : 'Failed to load more notifications'
        } finally {
            loading.value = false
        }
    }

    function setFilters(project: string | null, unseen: boolean): void {
        if (projectFilter.value === project && unseenOnly.value === unseen) return
        projectFilter.value = project
        unseenOnly.value = unseen
        items.value = []
        cursor.value = null
        error.value = null
        initialized.value = false
        void load()
    }

    function prepend(item: UserEventItem): void {
        if (items.value.some((existing) => existing.id === item.id)) return
        unreadCount.value += 1
        if (projectFilter.value !== null && item.projectId !== projectFilter.value) return
        items.value.unshift(item)
    }

    async function markSeen(): Promise<void> {
        if (unreadCount.value === 0) return
        unreadCount.value = 0
        const stamp = new Date().toISOString()
        for (const item of items.value) {
            if (item.seenAt === null) item.seenAt = stamp
        }
        if (unseenOnly.value) {
            items.value = []
            cursor.value = null
        }
        try {
            await userEventsApi.markUserEventsSeen()
        } catch {
            // Best-effort: the next load restores the server-side count.
        }
    }

    /** Works for items outside the drawer's list too (the home page keeps its own). */
    async function markItemSeen(id: string): Promise<void> {
        const item = items.value.find((candidate) => candidate.id === id)
        if (item !== undefined && item.seenAt !== null) return
        if (item !== undefined) item.seenAt = new Date().toISOString()
        unreadCount.value = Math.max(0, unreadCount.value - 1)
        if (unseenOnly.value) {
            items.value = items.value.filter((candidate) => candidate.id !== id)
        }
        try {
            await userEventsApi.markUserEventSeen(id)
        } catch {
            await load()
        }
    }

    function reset(): void {
        items.value = []
        unreadCount.value = 0
        cursor.value = null
        loading.value = false
        initialized.value = false
        error.value = null
        projectFilter.value = null
        unseenOnly.value = false
    }

    return {
        items,
        unreadCount,
        cursor,
        loading,
        initialized,
        error,
        projectFilter,
        unseenOnly,
        load,
        loadMore,
        setFilters,
        prepend,
        markSeen,
        markItemSeen,
        reset,
    }
})
