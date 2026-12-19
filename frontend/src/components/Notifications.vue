<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { Popover } from 'primevue'
import Button from 'primevue/button'
import Drawer from 'primevue/drawer'
import Select from 'primevue/select'
import type { UserEventItem } from '../api/userEvents'
import { useProjectsStore } from '../stores/projects'
import { useUserEventsStore } from '../stores/userEvents'
import { relativeTime } from '../utils/dates'
import { USER_EVENT_GUIDE } from '../utils/userEventGuide'
import { userEventVerb } from '../utils/userEventVerbs'

const router = useRouter()
/** Drawer status; only the drawer's ✕ closes it. */
const open = defineModel<boolean>('open', { required: true })

// The drawer stays open under a card opened from it; only its ✕ closes it.
const visible = computed(() => open.value)

function onVisibleChange(value: boolean): void {
    // Only the drawer's ✕ emits this (mask and Esc are disabled).
    if (!value) open.value = false
}
const projects = useProjectsStore()
const events = useUserEventsStore()

watch(visible, async (open) => {
    if (!open) return
    if (!events.initialized) await events.load()
})

const eventGuideRef = ref<InstanceType<typeof Popover> | null>(null)

function openEventGuide(event: Event): void {
    eventGuideRef.value?.toggle(event)
}

function openEvent(item: UserEventItem): void {
    if (item.projectId === null) return
    void events.markItemSeen(item.id)
    void router.push({
        name: 'project',
        params: { id: item.projectId },
        query: item.cardId !== null ? { card: item.cardId } : {},
    })
}

const projectFilterOptions = computed<{ label: string; value: string }[]>(() => [
    { label: 'All projects', value: '' },
    ...projects.projects.map((project) => ({ label: project.name, value: project.id })),
])

function onProjectFilterChange(value: string): void {
    events.setFilters(value === '' ? null : value, events.unseenOnly)
}
</script>

<template>
    <Drawer
        :visible="visible"
        position="right"
        :dismissable="false"
        :close-on-escape="false"
        class="w-150 max-w-[90vw]"
        @update:visible="onVisibleChange">
        <template #header>
            <div class="flex w-full flex-col gap-2">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-1">
                        <span class="font-semibold text-strong">Notifications</span>
                        <Button
                            severity="secondary"
                            text
                            rounded
                            size="small"
                            icon="fa-solid fa-circle-info"
                            aria-label="What notifications you receive"
                            title="What notifications you receive"
                            @click="openEventGuide"/>
                    </div>
                    <Button
                        v-if="events.unreadCount > 0"
                        severity="secondary"
                        text
                        size="small"
                        label="Mark all seen"
                        @click="events.markSeen()"/>
                </div>
                <div class="flex items-center gap-2">
                    <div class="flex shrink-0 overflow-hidden rounded-lg border border-line">
                        <button
                            type="button"
                            class="cursor-pointer px-2.5 py-1 text-xs transition-colors"
                            :class="events.unseenOnly ? 'text-muted hover:text-body' : 'bg-raised font-medium text-strong'"
                            @click="events.setFilters(events.projectFilter, false)">All
                        </button>
                        <button
                            type="button"
                            class="cursor-pointer px-2.5 py-1 text-xs transition-colors"
                            :class="events.unseenOnly ? 'bg-raised font-medium text-strong' : 'text-muted hover:text-body'"
                            @click="events.setFilters(events.projectFilter, true)">Unseen
                        </button>
                    </div>
                    <Select
                        :model-value="events.projectFilter ?? ''"
                        :options="projectFilterOptions"
                        option-label="label"
                        option-value="value"
                        size="small"
                        class="min-w-0 flex-1"
                        @update:model-value="(value: string) => onProjectFilterChange(value)"/>
                </div>
            </div>
        </template>

        <p v-if="events.error" class="mb-3 rounded-lg border border-danger/40 bg-danger/10 px-2 py-1.5 text-xs text-danger-text">
            {{ events.error }}
        </p>
        <p v-else-if="!events.initialized" class="text-faint">Loading…</p>
        <template v-else-if="events.items.length === 0">
            <p class="text-faint">
                <template v-if="events.unseenOnly || events.projectFilter !== null">No notifications match your filters.</template>
                <template v-else>You're all caught up. New activity will appear here.</template>
            </p>
            <Button
                v-if="events.unseenOnly || events.projectFilter !== null"
                severity="secondary" text size="small" class="mt-2" label="Clear filters"
                @click="events.setFilters(null, false)"/>
        </template>
        <ul v-else class="space-y-1">
            <li v-for="item in events.items" :key="item.id" class="flex items-start gap-2">
                <span
                    class="mt-2.5 size-2 shrink-0 rounded-full"
                    :class="item.seenAt === null ? 'bg-warn' : 'bg-transparent'"/>
                <button
                    type="button"
                    class="min-w-0 flex-1 cursor-pointer rounded-lg px-2 py-2 text-left transition-colors hover:bg-raised"
                    :class="item.seenAt === null ? 'bg-raised/60' : ''"
                    @click="openEvent(item)">
                    <span class="block text-sm leading-snug text-body">
                        <span class="font-medium text-strong">{{ item.actorName ?? 'Someone' }}</span>
                        {{ userEventVerb(item) }}
                    </span>
                    <span class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-faint">
                        <span
                            v-if="item.projectName !== null"
                            class="inline-flex items-center rounded-full border border-line px-2 py-0.5 text-muted">{{ item.projectName }}</span>
                        {{ relativeTime(item.occurredOn) }}
                    </span>
                </button>
                <button
                    v-if="item.seenAt === null"
                    type="button"
                    aria-label="Mark as seen"
                    title="Mark as seen"
                    class="shrink-0 cursor-pointer rounded p-1.5 text-muted transition-colors hover:text-body"
                    @click.stop="events.markItemSeen(item.id)">
                    <i class="fa-solid fa-check"></i>
                </button>
            </li>
        </ul>
        <div v-if="events.cursor !== null" class="mt-3">
            <Button
                severity="secondary"
                text
                size="small"
                class="w-full"
                :loading="events.loading"
                label="Load more"
                @click="events.loadMore()"/>
        </div>
    </Drawer>

    <Popover ref="eventGuideRef" class="w-100 max-w-[90vw]" :pt="{ content: 'p-3' }">
        <p class="text-sm font-semibold text-strong">What you get notified about</p>
        <p class="mt-0.5 text-xs text-muted">You never receive notifications for your own actions.</p>
        <dl class="mt-3 space-y-2">
            <div v-for="entry in USER_EVENT_GUIDE" :key="entry.type">
                <dt class="text-sm text-body">{{ entry.label }}</dt>
                <dd class="text-xs text-faint">{{ entry.recipients }}</dd>
            </div>
        </dl>
    </Popover>
</template>
