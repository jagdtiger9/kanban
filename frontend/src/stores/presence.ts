import { computed, ref } from 'vue'
import { defineStore } from 'pinia'

export const usePresenceStore = defineStore('presence', () => {
    /** Users with at least one active client anywhere in the service. */
    const onlineUserIds = ref<ReadonlySet<string>>(new Set())
    /** null while the presence lookup is in flight, false when the server refuses it. */
    const available = ref<boolean | null>(null)

    const onlineCount = computed(() => onlineUserIds.value.size)

    function isOnline(userId: string): boolean {
        return onlineUserIds.value.has(userId)
    }

    function setOnline(userIds: ReadonlySet<string>): void {
        onlineUserIds.value = userIds
    }

    function setAvailable(value: boolean | null): void {
        available.value = value
    }

    function reset(): void {
        onlineUserIds.value = new Set()
        available.value = null
    }

    return { onlineUserIds, available, onlineCount, isOnline, setOnline, setAvailable, reset }
})
