<script setup lang="ts">
import { computed, onBeforeUnmount, ref, type CSSProperties } from 'vue'
import Button from 'primevue/button'
import { useCallStore } from './store'
import VideoTile from './VideoTile.vue'

const call = useCallStore()
const showInvite = ref(false)

const candidates = computed(() =>
    call.members.filter((m) => m.userId !== call.selfId && !call.tiles.some((t) => t.userId === m.userId)),
)

function title(): string {
    if (call.status === 'joining') return 'Joining…'
    return call.projectName
}

const gridClass = computed(() => (call.tiles.length === 0 ? 'sm:grid-cols-1' : 'sm:grid-cols-2'))

// Desktop window controls: drag by the header, resize by the corner, maximize.
// On small screens the window stays full screen (CSS classes only).
const MIN_WIDTH = 320
const MIN_HEIGHT = 240
const desktopQuery = window.matchMedia('(min-width: 640px)')
const desktop = ref(desktopQuery.matches)
const onDesktopChange = (e: MediaQueryListEvent): void => {
    desktop.value = e.matches
}
desktopQuery.addEventListener('change', onDesktopChange)

const windowEl = ref<HTMLElement | null>(null)
// null: the default place from CSS (bottom right); set once moved or resized.
const rect = ref<{ x: number; y: number; w: number; h: number } | null>(null)
const maximized = ref(false)

const windowStyle = computed<CSSProperties>(() => {
    if (!desktop.value) return {}
    if (maximized.value) {
        return { left: '0', top: '0', right: 'auto', bottom: 'auto', width: '100vw', height: '100vh', maxWidth: 'none', borderRadius: '0' }
    }
    if (rect.value === null) return {}
    const { x, y, w, h } = rect.value
    return { left: `${x}px`, top: `${y}px`, right: 'auto', bottom: 'auto', width: `${w}px`, height: `${h}px`, maxWidth: 'none' }
})

function currentRect(): { x: number; y: number; w: number; h: number } {
    if (rect.value !== null) return rect.value
    const box = windowEl.value?.getBoundingClientRect()
    return box ? { x: box.left, y: box.top, w: box.width, h: box.height } : { x: 0, y: 0, w: 576, h: 400 }
}

let stopPointer: (() => void) | null = null

function track(onMove: (dx: number, dy: number) => void, startEvent: PointerEvent): void {
    stopPointer?.()
    const startX = startEvent.clientX
    const startY = startEvent.clientY
    const move = (e: PointerEvent): void => onMove(e.clientX - startX, e.clientY - startY)
    const up = (): void => stopPointer?.()
    window.addEventListener('pointermove', move)
    window.addEventListener('pointerup', up)
    stopPointer = () => {
        window.removeEventListener('pointermove', move)
        window.removeEventListener('pointerup', up)
        stopPointer = null
    }
}

function startDrag(e: PointerEvent): void {
    if (!desktop.value || maximized.value || e.button !== 0) return
    if ((e.target as HTMLElement).closest('button')) return
    e.preventDefault()
    const start = currentRect()
    track((dx, dy) => {
        // Keep at least the header on screen.
        const x = Math.min(Math.max(start.x + dx, 40 - start.w), window.innerWidth - 40)
        const y = Math.min(Math.max(start.y + dy, 0), window.innerHeight - 40)
        rect.value = { ...start, x, y }
    }, e)
}

function startResize(e: PointerEvent): void {
    if (!desktop.value || maximized.value || e.button !== 0) return
    e.preventDefault()
    const start = currentRect()
    track((dx, dy) => {
        const w = Math.min(Math.max(start.w + dx, MIN_WIDTH), window.innerWidth - start.x)
        const h = Math.min(Math.max(start.h + dy, MIN_HEIGHT), window.innerHeight - start.y)
        rect.value = { ...start, w, h }
    }, e)
}

function toggleMaximized(): void {
    if (!desktop.value) return
    maximized.value = !maximized.value
}

onBeforeUnmount(() => {
    stopPointer?.()
    desktopQuery.removeEventListener('change', onDesktopChange)
})
</script>

<template>
    <template v-if="call.status !== 'idle'">
        <!-- Minimized: a small bar, the call keeps running -->
        <div
            v-if="call.minimized"
            class="fixed bottom-4 right-4 z-40 flex items-center gap-2 rounded-xl border border-line-strong bg-raised px-3 py-2 shadow-xl"
        >
            <span class="text-sm text-strong">
                {{ call.projectName || 'Call' }} · {{ call.tiles.length + 1 }}
            </span>
            <Button size="small" severity="secondary" label="Open" @click="call.setMinimized(false)"/>
            <Button size="small" severity="danger" label="Leave" @click="call.leave()"/>
        </div>

        <div
            v-else
            ref="windowEl"
            class="fixed inset-0 z-40 flex flex-col bg-panel sm:inset-auto sm:bottom-4 sm:right-4 sm:w-[36rem] sm:max-w-[calc(100vw-2rem)] sm:rounded-xl sm:border sm:border-line-strong sm:shadow-2xl"
            :style="windowStyle"
        >
            <div
                class="flex select-none items-center gap-2 border-b border-line px-3 py-2"
                :class="desktop && !maximized ? 'cursor-move' : ''"
                @pointerdown="startDrag"
                @dblclick="toggleMaximized">
                <span class="min-w-0 flex-1 truncate text-sm font-semibold text-strong">
                    {{ title() }}
                </span>
                <Button size="small" severity="secondary" text label="Minimize" @click="call.setMinimized(true)"/>
                <Button
                    v-if="desktop"
                    size="small"
                    severity="secondary"
                    text
                    :icon="maximized ? 'fa-regular fa-window-restore' : 'fa-regular fa-window-maximize'"
                    :aria-label="maximized ? 'Restore' : 'Maximize'"
                    :title="maximized ? 'Restore' : 'Maximize'"
                    @click="toggleMaximized"/>
            </div>

            <div class="min-h-0 flex-1 overflow-auto p-3">
                <div class="grid grid-cols-1 gap-2" :class="gridClass">
                    <VideoTile
                        name="You"
                        :stream="call.localVideo"
                        :show-video="call.localVideo !== null"
                        :mirrored="call.local.media.cam && !call.local.media.screen"
                        :mic-off="!call.local.media.mic"
                        muted
                    />
                    <VideoTile
                        v-for="tile in call.tiles"
                        :key="tile.userId"
                        :name="tile.displayName"
                        :stream="tile.stream"
                        :show-video="tile.media.cam || tile.media.screen"
                        :mic-off="!tile.media.mic"
                        :status="tile.status"
                    />
                </div>

                <div v-if="showInvite" class="mt-3 rounded-lg border border-line p-2">
                    <p class="mb-1 px-1 text-xs font-medium text-muted">Invite to the call</p>
                    <p v-if="candidates.length === 0" class="px-1 py-1 text-sm text-faint">
                        Everyone from the project is already here.
                    </p>
                    <ul v-else class="divide-y divide-line">
                        <li v-for="member in candidates" :key="member.userId" class="flex items-center gap-2 px-1 py-1.5">
                            <span class="min-w-0 flex-1 truncate text-sm text-body">{{ member.displayName }}</span>
                            <Button
                                size="small"
                                severity="secondary"
                                label="Invite"
                                @click="call.inviteMember(member.userId)"
                            />
                        </li>
                    </ul>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-center gap-2 border-t border-line px-3 py-2">
                <Button
                    size="small"
                    :severity="call.local.media.mic ? 'secondary' : 'warn'"
                    :label="call.local.media.mic ? 'Mute' : 'Unmute'"
                    :disabled="call.status !== 'active'"
                    @click="call.toggleMic()"
                />
                <Button
                    size="small"
                    severity="secondary"
                    :label="call.local.media.cam ? 'Camera off' : 'Camera on'"
                    :disabled="call.status !== 'active'"
                    @click="call.toggleCamera()"
                />
                <Button
                    size="small"
                    severity="secondary"
                    :label="call.local.media.screen ? 'Stop sharing' : 'Share screen'"
                    :disabled="call.status !== 'active'"
                    @click="call.toggleScreen()"
                />
                <Button
                    size="small"
                    severity="secondary"
                    label="Invite"
                    :disabled="call.status !== 'active'"
                    @click="showInvite = !showInvite"
                />
                <Button size="small" severity="danger" label="Leave" @click="call.leave()"/>
            </div>

            <!-- Resize grip (desktop) -->
            <div
                v-if="desktop && !maximized"
                class="absolute bottom-0 right-0 size-4 cursor-se-resize"
                title="Resize"
                @pointerdown="startResize"/>
        </div>
    </template>
</template>
