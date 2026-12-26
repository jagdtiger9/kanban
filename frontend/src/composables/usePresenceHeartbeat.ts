import { onBeforeUnmount, onMounted, watch, type Ref } from 'vue'
import { touchProjectPresence, touchProjectPresenceOnUnload } from '../api/projects'

const HEARTBEAT_INTERVAL_MS = 5 * 60 * 1000

/**
 * Persists the member's last-seen time while the tab is active. Centrifugo
 * presence covers live online state; this heartbeat only feeds "last seen".
 */
export function usePresenceHeartbeat(projectId: Ref<string | undefined>, isActive: Ref<boolean>): void {
    let timer: ReturnType<typeof setInterval> | null = null
    // Route params already point at the next route by the time the component
    // unmounts, so departures use the project the heartbeat started on.
    let trackedId: string | null = null

    function beat(): void {
        if (trackedId === null) return
        void touchProjectPresence(trackedId).catch(() => undefined)
    }

    function onPageHide(): void {
        if (trackedId === null) return
        touchProjectPresenceOnUnload(trackedId)
    }

    function start(): void {
        if (projectId.value === undefined) return
        trackedId = projectId.value
        beat()
        if (timer === null) timer = setInterval(beat, HEARTBEAT_INTERVAL_MS)
    }

    function stop(): void {
        if (timer !== null) {
            clearInterval(timer)
            timer = null
        }
        // Record the departure so last seen follows activity, not an open tab.
        onPageHide()
        trackedId = null
    }

    watch([projectId, isActive], ([id, active]) => {
        if (trackedId !== null && (trackedId !== id || !active)) stop()
        if (active && trackedId === null) start()
    })

    onMounted(() => {
        if (isActive.value) start()
        window.addEventListener('pagehide', onPageHide)
    })

    onBeforeUnmount(() => {
        if (timer !== null) clearInterval(timer)
        window.removeEventListener('pagehide', onPageHide)
        // In-page navigation does not fire pagehide, so record the departure
        // explicitly; a beacon also survives the unload that may follow.
        onPageHide()
        trackedId = null
    })
}
