import { onBeforeUnmount, onMounted, ref, type Ref } from 'vue'

export interface TabActivityOptions {
    /**
     * Mark the tab inactive after this long without keyboard/mouse/touch input.
     * Omit or pass null to treat any visible tab as active.
     */
    idleTimeoutMs?: number | null
}

export interface TabActivity {
    isTabActive: Ref<boolean>
}

// A short grace keeps quick tab switches from flickering presence.
const HIDDEN_GRACE_MS = 15_000
const IDLE_CHECK_INTERVAL_MS = 15_000
const ACTIVITY_EVENTS = ['keydown', 'pointerdown', 'pointermove', 'wheel', 'touchstart', 'scroll'] as const

export function useTabActivity(options: TabActivityOptions = {}): TabActivity {
    const idleTimeoutMs = options.idleTimeoutMs ?? null
    const isActive = ref(document.visibilityState === 'visible')

    let hiddenTimer: ReturnType<typeof setTimeout> | null = null
    let idleTimer: ReturnType<typeof setInterval> | null = null
    let lastActivityAt = Date.now()

    function setActive(value: boolean): void {
        if (isActive.value !== value) isActive.value = value
    }

    function markActivity(): void {
        lastActivityAt = Date.now()
        if (document.visibilityState === 'visible') setActive(true)
    }

    function onVisibilityChange(): void {
        if (document.visibilityState === 'visible') {
            if (hiddenTimer !== null) {
                clearTimeout(hiddenTimer)
                hiddenTimer = null
            }
            markActivity()
            return
        }
        if (hiddenTimer !== null) return
        hiddenTimer = setTimeout(() => {
            hiddenTimer = null
            setActive(false)
        }, HIDDEN_GRACE_MS)
    }

    function checkIdle(): void {
        if (idleTimeoutMs === null || document.visibilityState !== 'visible') return
        if (Date.now() - lastActivityAt >= idleTimeoutMs) setActive(false)
    }

    onMounted(() => {
        document.addEventListener('visibilitychange', onVisibilityChange)
        if (idleTimeoutMs === null) return
        for (const event of ACTIVITY_EVENTS) {
            window.addEventListener(event, markActivity, { passive: true, capture: true })
        }
        window.addEventListener('focus', markActivity)
        idleTimer = setInterval(checkIdle, IDLE_CHECK_INTERVAL_MS)
    })

    onBeforeUnmount(() => {
        document.removeEventListener('visibilitychange', onVisibilityChange)
        if (hiddenTimer !== null) clearTimeout(hiddenTimer)
        if (idleTimer !== null) clearInterval(idleTimer)
        if (idleTimeoutMs === null) return
        for (const event of ACTIVITY_EVENTS) {
            window.removeEventListener(event, markActivity, { capture: true })
        }
        window.removeEventListener('focus', markActivity)
    })

    return { isTabActive: isActive }
}
