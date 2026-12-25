<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Button, SplitButton } from 'primevue'
import Card from 'primevue/card'
import InputText from 'primevue/inputtext'
import Select from 'primevue/select'
import type { BoardCardPayload, CardPayload, ColumnPayload, DailyTasksMode } from '../api/board'
import { useDateTime } from '../composables/useDateTime'
import CardPeople from './CardPeople.vue'
import StickerCard from './StickerCard.vue'

type DailyModeChoice = 'off' | DailyTasksMode

const DAILY_MODE_OPTIONS: { label: string; value: DailyModeChoice }[] = [
    { label: 'Off', value: 'off' },
    { label: 'All', value: 'all' },
    { label: 'Assigned', value: 'assigned' },
]

const props = defineProps<{
    column: ColumnPayload
    cards: BoardCardPayload[]
    unseenCount: number
    menuOpen: boolean
    addingCard: boolean
    isAdmin: boolean
    currentUserId: string | null
    memberNames: Map<string, string>
    memberAvatars: Map<string, string | null>
    memberColors: Map<string, string | null>
    labelNames: Map<string, string>
    labelColors: Map<string, string>
}>()

const emit = defineEmits<{
    'toggle-menu': []
    rename: []
    'set-daily-mode': [mode: DailyTasksMode | null]
    purge: []
    delete: []
    'open-card': [card: BoardCardPayload]
    'toggle-card-menu': [event: Event, card: BoardCardPayload]
    'toggle-occurrence': [card: BoardCardPayload]
    'toggle-sticker': [card: BoardCardPayload]
    'delete-sticker': [card: BoardCardPayload]
    'sticker-updated': [card: BoardCardPayload, patch: Partial<CardPayload>]
    'start-add-card': []
    'add-card': [columnId: string, title: string, isDraft: boolean]
    'cancel-add-card': []
}>()

const draftTitle = ref('')
const { formatDateTime } = useDateTime()

const dailyMode = computed<DailyModeChoice>({
    get: () => props.column.dailyTasks ?? 'off',
    set: (choice) => emit('set-daily-mode', choice === 'off' ? null : choice),
})

watch(() => props.addingCard, (open) => {
    if (open) draftTitle.value = ''
})

const submitDraft = () => {
    const title = draftTitle.value.trim()
    if (title === '') return
    emit('add-card', props.column.id, title, true)
}

function submitCard(): void {
    const title = draftTitle.value.trim()
    if (title === '') return
    emit('add-card', props.column.id, title, false)
}

function canToggle(card: BoardCardPayload): boolean {
    return card.executorId === null || (props.currentUserId !== null && card.executorId === props.currentUserId)
}

function canManageCard(card: BoardCardPayload): boolean {
    return props.isAdmin || card.creatorId === props.currentUserId
}

function occurrenceTimeTitle(card: BoardCardPayload): string {
    const occurrence = card.occurrence
    if (occurrence === null) return ''
    return `${occurrence.time} (${occurrence.timezone})`
}

function occurrenceTitle(card: BoardCardPayload): string {
    const occurrence = card.occurrence
    if (occurrence === null) return ''
    if (occurrence.state === 'pending') {
        return canToggle(card)
            ? `Mark completed for ${occurrence.period}`
            : `Waiting to be completed for ${occurrence.period}`
    }
    return canToggle(card) ? 'Mark uncompleted' : `Completed for ${occurrence.period}`
}

function unseenLabel(count: number): string {
    return count === 1 ? '1 new event' : `${count} new events`
}
</script>

<template>
    <div class="board-column relative flex max-h-full w-full shrink-0 snap-start flex-col rounded-xl bg-panel sm:w-72">
        <div class="flex items-center border-b border-line">
            <div class="column-drag-handle flex min-w-0 flex-1 items-center gap-2 cursor-grab px-3 py-2 active:cursor-grabbing">
                <i v-if="column.kind === 'sticker'" class="fa-solid fa-note-sticky shrink-0 text-xs text-muted" title="Sticker column" aria-hidden="true"/>
                <span class="min-w-0 truncate font-semibold">{{ column.name }}</span>
                <span
                    v-if="unseenCount > 0"
                    class="shrink-0 rounded-full bg-brand/15 px-1.5 py-0.5 text-xs font-medium text-brand-text"
                    :aria-label="unseenLabel(unseenCount)">{{ unseenCount }}</span>
            </div>
            <Button
                label="⋯" aria-label="Column actions"
                severity="secondary" size="small" text
                @click.stop="$emit('toggle-menu')"/>
            <div
                v-if="menuOpen"
                class="absolute right-2 top-10 z-10 w-40 rounded-lg border border-line-strong bg-raised py-1 shadow-xl">
                <Button
                    severity="secondary" text size="small" class="w-full justify-start" label="Rename"
                    @click="$emit('rename')"/>
                <template v-if="column.kind === 'task'">
                    <div class="my-1 border-t border-line"/>
                    <div class="px-3 py-1.5" @click.stop>
                        <p class="flex items-center gap-1 pb-1 text-sm font-semibold uppercase tracking-wide text-faint">
                            Daily tasks
                            <i
                                class="fa-solid fa-circle-question"
                                title="You can add cards from this column to the Daily tasks block"
                                aria-hidden="true"/>
                        </p>
                        <Select
                            v-model="dailyMode"
                            :options="DAILY_MODE_OPTIONS"
                            option-label="label" option-value="value"
                            size="small" fluid/>
                    </div>
                </template>
                <Button
                    v-if="column.kind === 'sticker' && cards.length > 0"
                    severity="danger" text size="small" class="w-full justify-start" label="Remove all cards"
                    @click="$emit('purge')"/>
                <Button
                    v-if="isAdmin"
                    severity="danger" text size="small" class="w-full justify-start" label="Delete"
                    @click="$emit('delete')"/>
            </div>
        </div>
        <div class="flex min-h-0 flex-col gap-1 p-2">
            <div
                :data-column-id="column.id"
                :data-column-kind="column.kind"
                class="card-list -mx-1 flex min-h-10 flex-col gap-1.5 overflow-y-auto px-1 pb-1">
                <template v-if="column.kind === 'sticker'">
                    <StickerCard
                        v-for="card in cards"
                        :key="card.id"
                        :card="card"
                        :can-toggle="canToggle(card)"
                        :can-manage="canManageCard(card)"
                        @toggle="$emit('toggle-sticker', card)"
                        @open="$emit('open-card', card)"
                        @remove="$emit('delete-sticker', card)"
                        @updated="(patch: Partial<CardPayload>) => $emit('sticker-updated', card, patch)"/>
                </template>
                <template v-else>
                    <Card
                        v-for="card in cards"
                        :key="card.id"
                        class="board-card w-full shrink-0 cursor-pointer rounded-lg border border-line bg-raised shadow-card transition-colors hover:border-line-emphasis"
                        :class="{ 'opacity-50': card.archived }"
                        :data-card-id="card.id"
                        @click="$emit('open-card', card)">
                        <template #content>
                            <div v-if="card.labelIds.length > 0" class="mb-1.5 flex flex-wrap gap-1">
                            <span
                                v-for="labelId in card.labelIds" :key="labelId"
                                class="h-2 w-6 rounded-sm"
                                :title="labelNames.get(labelId)"
                                :style="{ backgroundColor: labelColors.get(labelId) ?? '#52525b' }"/>
                            </div>
                            <div class="flex items-start gap-2">
                                <button
                                    type="button"
                                    class="min-w-0 flex-1 cursor-pointer rounded-sm text-left break-words line-clamp-2 focus-visible:outline-2 focus-visible:outline-brand"
                                    :class="{ 'line-through text-muted': card.occurrence?.state === 'completed' }"
                                    :title="card.title">
                                    {{ card.title }}
                                </button>
                                <span
                                    v-if="card.unseenCount > 0"
                                    class="mt-0.5 shrink-0 rounded-full bg-brand/15 px-1.5 py-0.5 text-xs font-semibold text-brand-text"
                                    :title="unseenLabel(card.unseenCount)"
                                    :aria-label="unseenLabel(card.unseenCount)">{{ card.unseenCount }}</span>
                                <template v-if="card.occurrence !== null">
                                    <span
                                        class="occurrence-time-chip mt-0.5 shrink-0 rounded-full bg-brand/15 px-1.5 py-0.5 text-xs font-semibold text-brand-text"
                                        :title="occurrenceTimeTitle(card)"
                                        :aria-label="occurrenceTimeTitle(card)">
                                        {{ card.occurrence.time }}
                                    </span>
                                    <button
                                        v-if="canToggle(card)"
                                        type="button"
                                        class="occurrence-pill mt-0.5 shrink-0 cursor-pointer rounded-full px-1.5 py-0.5 text-sm font-semibold"
                                        :class="card.occurrence.state === 'pending' ? 'bg-brand/15 text-brand-text' : 'bg-active text-muted'"
                                        :title="occurrenceTitle(card)"
                                        :aria-label="occurrenceTitle(card)"
                                        @click.stop="$emit('toggle-occurrence', card)">
                                        <i :class="card.occurrence.state === 'pending' ? 'fa-regular fa-circle-check' : 'fa-solid fa-circle-check'" aria-hidden="true"/>
                                    </button>
                                    <span
                                        v-else
                                        class="occurrence-pill mt-0.5 shrink-0 rounded-full px-1.5 py-0.5 text-sm font-semibold"
                                        :class="card.occurrence.state === 'pending' ? 'bg-brand/15 text-brand-text' : 'bg-active text-muted'"
                                        :title="occurrenceTitle(card)"
                                        :aria-label="occurrenceTitle(card)">
                                        <i :class="card.occurrence.state === 'pending' ? 'fa-regular fa-circle-check' : 'fa-solid fa-circle-check'" aria-hidden="true"/>
                                    </span>
                                </template>
                                <Button
                                    class="card-menu -my-1 -mr-1 shrink-0"
                                    label="⋯" aria-label="Card actions"
                                    severity="secondary" size="small" text
                                    @click.stop="$emit('toggle-card-menu', $event, card)"/>
                            </div>
                            <div class="mt-2 flex flex-wrap items-center gap-2 text-xs text-muted">
                                <span v-if="card.dueDate">Due {{ card.dueDate }}</span>
                                <span v-if="card.draft" class="rounded bg-active px-1.5 py-0.5 text-body">
                                    Draft
                                </span>
                                <span v-if="card.archived" class="rounded bg-active px-1.5 py-0.5 text-body">
                                    Archived
                                </span>
                                <span class="ml-auto shrink-0 text-xs text-faint">
                                    {{ formatDateTime(card.createdAt) }}
                                </span>
                                <CardPeople
                                    :card-title="card.title"
                                    :creator-id="card.creatorId"
                                    :executor-id="card.executorId"
                                    :assignee-ids="card.assigneeIds"
                                    :member-names="memberNames"
                                    :member-avatars="memberAvatars"
                                    :member-colors="memberColors"/>
                            </div>
                        </template>
                    </Card>
                </template>
                <p v-if="cards.length === 0" class="px-2 py-1 text-xs text-faint">
                    {{ column.kind === 'sticker' ? 'No stickers yet' : 'No cards yet' }}
                </p>
            </div>

            <div v-if="addingCard" class="mt-1">
                <InputText
                    v-model="draftTitle"
                    class="w-full" autofocus
                    :placeholder="column.kind === 'sticker' ? 'Sticker text' : 'Card title'"
                    @keydown.enter="submitCard" @keydown.esc="$emit('cancel-add-card')"/>
                <div class="mt-1.5 flex gap-2">
                    <Button
                        label="Add" size="small"
                        :disabled="draftTitle.trim() === ''" @click="submitCard"/>
                    <Button
                        v-if="column.kind !== 'sticker'"
                        label="Draft" size="small"
                        :disabled="draftTitle.trim() === ''" @click="submitDraft()"/>
                    <Button severity="secondary" size="small" label="Cancel" @click="$emit('cancel-add-card')"/>
                </div>
            </div>
            <Button
                v-else @click="$emit('start-add-card')"
                severity="secondary" text size="small"
                :label="column.kind === 'sticker' ? '+ Add sticker' : '+ Add card'"
                class="mt-1 w-full justify-start text-body hover:bg-raised"/>
        </div>
    </div>
</template>
