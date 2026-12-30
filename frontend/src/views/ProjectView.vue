<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { type LocationQueryRaw, useRoute, useRouter } from 'vue-router'
import type Sortable from 'sortablejs'
import Button from 'primevue/button'
import Card from 'primevue/card'
import InputText from 'primevue/inputtext'
import Popover from 'primevue/popover'
import Select from 'primevue/select'
import { useConfirm } from 'primevue/useconfirm'
import { useToast } from 'primevue/usetoast'
import type { BoardCardPayload, CardPayload, ColumnKind, ColumnPayload, DailyTasksMode, LabelPayload } from '../api/board'
import * as boardApi from '../api/board'
import { getChatUnread } from '../api/chat'
import type { ProjectDetail } from '../api/projects'
import * as projectsApi from '../api/projects'
import { ApiError } from '../api/client'
import BoardColumn from '../components/BoardColumn.vue'
import CallBadge from '../call/CallBadge.vue'
import CardDialog from '../components/CardDialog.vue'
import OnlineDot from '../components/OnlineDot.vue'
import LabelsDialog from '../components/LabelsDialog.vue'
import ProjectInfoDialog from '../components/ProjectInfoDialog.vue'
import ProjectUsersDialog from '../components/ProjectUsersDialog.vue'
import RenameColumnDialog from '../components/RenameColumnDialog.vue'
import { type RealtimeChange, useBoardRealtime } from '../composables/useBoardRealtime'
import { usePresenceHeartbeat } from '../composables/usePresenceHeartbeat'
import { useSortable } from '../composables/useSortable'
import { useTabActivity } from '../composables/useTabActivity'
import { useAuthStore } from '../stores/auth'
import { usePresenceStore } from '../stores/presence'
import { useProjectsStore } from '../stores/projects'

const CARD_EVENT_VERBS: Record<string, string> = {
    'card.created': 'created',
    'card.updated': 'updated',
    'card.moved': 'moved',
    'card.archived': 'archived',
    'card.restored': 'restored',
    'card.deleted': 'deleted',
    'card.assigned': 'changed assignees on',
    'card.unassigned': 'changed assignees on',
    'card.executor_assigned': 'changed the executor of',
    'card.executor_unassigned': 'changed the executor of',
    'card.label_added': 'added a label to',
    'card.label_removed': 'removed a label from',
    'card.occurrence_completed': 'completed',
    'card.occurrence_uncompleted': 'reopened',
    'card.completed': 'completed',
    'card.uncompleted': 'reopened',
    'card.recurrence_changed': 'changed the recurrence of',
    'card.checklist_changed': 'updated the checklist of',
    'comment.created': 'commented on',
    'comment.updated': 'edited a comment on',
    'comment.deleted': 'deleted a comment on',
    'attachment.added': 'attached a file to',
    'attachment.removed': 'removed an attachment from',
}

const BOARD_EVENT_VERBS: Record<string, string> = {
    'column.created': 'created a column',
    'column.renamed': 'renamed a column',
    'column.deleted': 'deleted a column',
    'column.reordered': 'reordered columns',
    'label.created': 'created a label',
    'label.updated': 'updated a label',
    'label.deleted': 'deleted a label',
    'project.archived': 'archived the project',
    'project.restored': 'restored the project',
    'project.member_added': 'added a member',
    'project.member_role_changed': 'changed a member role',
}

const route = useRoute()
const router = useRouter()
const confirm = useConfirm()
const toast = useToast()
const auth = useAuthStore()
const projects = useProjectsStore()
const projectId = computed(() => route.params.id as string)

const detail = ref<ProjectDetail | null>(null)
const columns = ref<ColumnPayload[]>([])
const cards = ref<BoardCardPayload[]>([])
const labels = ref<LabelPayload[]>([])
const showArchived = ref(false)
const error = ref<string | null>(null)
const actionError = ref<string | null>(null)

const isAdmin = computed(() => detail.value?.project.role === 'admin')

// Info edits from the sidebar mutate the store; keep the open view in sync.
watch(
    () => projects.projects.find((p) => p.id === projectId.value)?.info,
    (info) => {
        if (info !== undefined && detail.value && detail.value.project.info !== info) {
            detail.value.project.info = info
        }
    },
)

const memberNames = computed(() => {
    const names = new Map<string, string>()
    for (const member of detail.value?.members ?? []) {
        names.set(member.userId, member.displayName)
    }
    return names
})

const memberAvatars = computed(() => {
    const versions = new Map<string, string | null>()
    for (const member of detail.value?.members ?? []) {
        versions.set(member.userId, member.avatarVersion)
    }
    return versions
})

const memberColors = computed(() => {
    const colors = new Map<string, string | null>()
    for (const member of detail.value?.members ?? []) {
        colors.set(member.userId, member.avatarColor)
    }
    return colors
})

const labelColors = computed(() => {
    const colors = new Map<string, string>()
    for (const label of labels.value) {
        colors.set(label.id, label.color)
    }
    return colors
})

const labelNames = computed(() => {
    const names = new Map<string, string>()
    for (const label of labels.value) {
        names.set(label.id, label.name)
    }
    return names
})

function columnCards(columnId: string): BoardCardPayload[] {
    return cards.value
        .filter((card) => card.columnId === columnId && !card.archived)
        .sort((a, b) => a.position - b.position)
}

const archivedCards = computed(() => cards.value
    .filter((card) => card.archived)
    .sort((a, b) => (b.archivedAt ?? '').localeCompare(a.archivedAt ?? '')))

const unseenByColumn = computed(() => {
    const counts = new Map<string, number>()
    for (const card of cards.value) {
        if (card.unseenCount === 0 || card.archived) continue
        counts.set(card.columnId, (counts.get(card.columnId) ?? 0) + card.unseenCount)
    }
    return counts
})

function columnUnseen(columnId: string): number {
    return unseenByColumn.value.get(columnId) ?? 0
}

const boardEl = ref<HTMLElement | null>(null)
useSortable({
    root: boardEl,
    selector: '.card-list',
    reinitOn: () => columns.value.map((column) => column.id),
    options: (listEl) => ({
        group: listEl.dataset.columnKind === 'sticker' ? 'board-stickers' : 'board-cards',
        ghostClass: 'opacity-40',
        draggable: '.board-card',
        filter: '.people-badge, .card-menu, .occurrence-pill, .occurrence-time-chip, .sticker-check, .sticker-edit, .sticker-delete',
        preventOnFilter: false,
        onStart: () => {
            dragging = true
        },
        onEnd: onCardDragEnd,
    }),
})

useSortable({
    root: boardEl,
    options: () => ({
        draggable: '.board-column',
        handle: '.column-drag-handle',
        onStart: () => {
            dragging = true
        },
        onEnd: onDragEnd,
    }),
})

const addingColumn = ref(false)
const newColumnName = ref('')
const newColumnKind = ref<ColumnKind>('task')

const COLUMN_KINDS: { label: string; value: ColumnKind }[] = [
    { label: 'Task', value: 'task' },
    { label: 'Sticker', value: 'sticker' },
]

const addingCardColumnId = ref<string | null>(null)

const openColumnMenuId = ref<string | null>(null)
const cardMenuPopover = ref<InstanceType<typeof Popover> | null>(null)
const openedMenuCard = ref<BoardCardPayload | null>(null)
const renameTarget = ref<ColumnPayload | null>(null)
const deleting = ref(false)

const activeCard = ref<CardPayload | null>(null)
const showLabelsDialog = ref(false)
const showUsersDialog = ref(false)
const infoOpen = ref(false)

const cardIdFromRoute = computed<string | null>(() => {
    const value = route.query.card
    return typeof value === 'string' && value !== '' ? value : null
})

const realtimeTick = ref(0)
let dragging = false

const { isTabActive } = useTabActivity({ idleTimeoutMs: null })
const presence = usePresenceStore()
useBoardRealtime(projectId, isTabActive, refreshFromRealtime, () => !dragging)
usePresenceHeartbeat(projectId, isTabActive)

async function refreshFromRealtime(change: RealtimeChange): Promise<void> {
    if (change.event.startsWith('chat.')) {
        await refreshChatUnread()
        return
    }
    if (change.event === 'reconnect') void refreshChatUnread()
    realtimeTick.value++
    const openCard = activeCard.value
    if (openCard !== null) await markSeen(openCard.id)
    await load()
    notifyChange(change)
}

const chatUnread = ref(0)

async function refreshChatUnread(): Promise<void> {
    if (detail.value === null || detail.value.project.archived) {
        chatUnread.value = 0
        return
    }
    // Best-effort: the badge keeps its last value when the call fails.
    chatUnread.value = (await getChatUnread(projectId.value).catch(() => null))?.unread ?? chatUnread.value
}

// The chat window is named after the board: a second click brings it forward instead of
// opening another one.
function openChat(): void {
    const name = `chat-${projectId.value}`
    const url = router.resolve({ name: 'projectChat', params: { id: projectId.value } }).href
    const existing = window.open('', name, 'popup,width=520,height=760')
    if (existing === null) {
        window.open(url, name)
        return
    }
    if (existing.location.href === 'about:blank') existing.location.href = url
    existing.focus()
}

watch(isTabActive, (active) => {
    if (active) void refreshChatUnread()
})

function notifyChange(change: RealtimeChange): void {
    if (change.event === 'reconnect') return
    if (change.actorId !== null && change.actorId === auth.user?.id) return

    const actor = (change.actorId !== null ? memberNames.value.get(change.actorId) : undefined) ?? 'Someone'
    const cardVerb = CARD_EVENT_VERBS[change.event]
    if (cardVerb !== undefined) {
        const card = cards.value.find((current) => current.id === change.cardId)
        const target = card !== undefined ? `“${card.title}”` : 'a card'
        toast.add({ severity: 'info', summary: `${actor} ${cardVerb} ${target}`, life: 4000 })
        return
    }

    const boardVerb = BOARD_EVENT_VERBS[change.event]
    if (boardVerb !== undefined) {
        toast.add({ severity: 'info', summary: `${actor} ${boardVerb}`, life: 4000 })
    }
}

function markSeen(cardId: string): Promise<void> {
    const card = cards.value.find((c) => c.id === cardId)
    if (card !== undefined) card.unseenCount = 0
    // Best-effort: a failed call only delays the indicator clearing until the next load.
    return boardApi.markCardSeen(cardId).catch(() => undefined)
}

function canToggleCompletion(card: BoardCardPayload): boolean {
    return card.executorId === null || card.executorId === auth.user?.id
}

async function toggleOccurrence(card: BoardCardPayload): Promise<void> {
    const occurrence = card.occurrence
    if (occurrence === null) return
    const next = occurrence.state === 'pending' ? 'completed' : 'pending'
    card.occurrence = { ...occurrence, state: next }
    try {
        if (next === 'completed') {
            await boardApi.completeCard(card.id)
        } else {
            await boardApi.uncompleteCard(card.id)
        }
    } catch (e) {
        actionError.value = e instanceof ApiError ? e.message : 'Failed to update occurrence'
        card.occurrence = occurrence
        await load()
    }
}

async function toggleSticker(card: BoardCardPayload): Promise<void> {
    if (!canToggleCompletion(card)) return
    void markSeen(card.id)
    const previous = card.completedAt
    card.completedAt = previous === null ? new Date().toISOString() : null
    try {
        if (previous === null) {
            await boardApi.completeCard(card.id)
        } else {
            await boardApi.uncompleteCard(card.id)
        }
    } catch (e) {
        actionError.value = e instanceof ApiError ? e.message : 'Failed to update sticker'
        card.completedAt = previous
        await load()
    }
}

function askDeleteSticker(card: BoardCardPayload): void {
    confirm.require({
        header: 'Delete sticker',
        message: `Delete sticker “${card.title}”? This cannot be undone.`,
        acceptProps: { label: 'Delete', severity: 'danger' },
        rejectProps: { label: 'Cancel', severity: 'secondary' },
        accept: () => deleteSticker(card),
    })
}

async function deleteSticker(card: BoardCardPayload): Promise<void> {
    actionError.value = null
    try {
        await boardApi.deleteCard(card.id)
        cards.value = cards.value.filter((current) => current.id !== card.id)
        if (activeCard.value?.id === card.id) closeCard()
    } catch (e) {
        actionError.value = e instanceof ApiError ? e.message : 'Failed to delete sticker'
    }
}

async function load(): Promise<void> {
    error.value = null
    try {
        const [projectDetail, board] = await Promise.all([
            projectsApi.getProject(projectId.value),
            boardApi.getBoard(projectId.value, showArchived.value),
        ])
        detail.value = projectDetail
        columns.value = board.columns
        cards.value = board.cards
        labels.value = board.labels
        await syncActiveCard()
    } catch (e) {
        error.value = e instanceof ApiError ? e.message : 'Failed to load board'
    }
}

async function syncActiveCard(): Promise<void> {
    const id = cardIdFromRoute.value
    if (id === null) {
        activeCard.value = null
        return
    }
    // While a project switch loads, cards and detail still belong to the previous project.
    if (detail.value?.project.id !== projectId.value) return

    const card = cards.value.find((current) => current.id === id)
    if (card !== undefined) {
        if (activeCard.value?.id !== card.id) void markSeen(card.id)
        activeCard.value = card
        return
    }

    // The board omits archived cards and can lag behind a just-created one, so resolve
    // the deep link by id — only if the card belongs to one of this board's columns.
    try {
        const { card: fetchedCard } = await boardApi.getCard(id)
        if (cardIdFromRoute.value !== id) return
        if (!columns.value.some((column) => column.id === fetchedCard.columnId)) {
            activeCard.value = null
            await removeCardQuery()
            return
        }
        if (activeCard.value?.id !== fetchedCard.id) void markSeen(fetchedCard.id)
        activeCard.value = fetchedCard
    } catch {
        if (cardIdFromRoute.value !== id) return
        activeCard.value = null
        await removeCardQuery()
    }
}

async function removeCardQuery(): Promise<void> {
    const query = { ...route.query }
    delete query.card
    delete query.tab
    await router.replace({ query })
}

async function onDragEnd(evt: Sortable.SortableEvent): Promise<void> {
    try {
        const { oldDraggableIndex, newDraggableIndex } = evt
        if (oldDraggableIndex === undefined || newDraggableIndex === undefined
            || oldDraggableIndex === newDraggableIndex) return

        const moved = columns.value[oldDraggableIndex]
        columns.value.splice(oldDraggableIndex, 1)
        columns.value.splice(newDraggableIndex, 0, moved)
        columns.value.forEach((c, i) => (c.position = i))

        try {
            await boardApi.reorderColumn(moved.id, newDraggableIndex)
        } catch (e) {
            actionError.value = e instanceof ApiError ? e.message : 'Failed to reorder column'
            await load()
        }
    } finally {
        dragging = false
    }
}

async function onCardDragEnd(evt: Sortable.SortableEvent): Promise<void> {
    try {
        const { oldIndex, newIndex } = evt
        if (oldIndex === undefined || newIndex === undefined) return

        const fromEl = evt.from as HTMLElement
        const toEl = evt.to as HTMLElement
        const cardId = evt.item.dataset.cardId
        const sourceColumnId = fromEl.dataset.columnId
        const targetColumnId = toEl.dataset.columnId
        if (!cardId || !sourceColumnId || !targetColumnId) return
        if (sourceColumnId === targetColumnId && oldIndex === newIndex) return

        const card = cards.value.find((c) => c.id === cardId)
        if (!card) return

        // Sortable already moved the DOM node; mirror the move in state, then persist.
        const sourceCards = columnCards(sourceColumnId)
        const sourceIndex = sourceCards.findIndex((c) => c.id === cardId)
        if (sourceIndex === -1) return
        sourceCards.splice(sourceIndex, 1)
        sourceCards.forEach((c, i) => (c.position = i))

        if (sourceColumnId === targetColumnId) {
            sourceCards.splice(Math.min(newIndex, sourceCards.length), 0, card)
            sourceCards.forEach((c, i) => (c.position = i))
        } else {
            card.columnId = targetColumnId
            const targetCards = columnCards(targetColumnId)
            targetCards.splice(Math.min(newIndex, targetCards.length), 0, card)
            targetCards.forEach((c, i) => (c.position = i))
        }

        try {
            await boardApi.moveCard(cardId, targetColumnId, newIndex)
        } catch (e) {
            actionError.value = e instanceof ApiError ? e.message : 'Failed to move card'
            await load()
        }
    } finally {
        dragging = false
    }
}

async function moveCardToColumn(card: BoardCardPayload, targetColumnId: string): Promise<void> {
    const current = cards.value.find((c) => c.id === card.id)
    if (current === undefined || current.columnId === targetColumnId) return
    actionError.value = null

    const sourceCards = columnCards(current.columnId)
    const sourceIndex = sourceCards.findIndex((c) => c.id === current.id)
    if (sourceIndex === -1) return
    sourceCards.splice(sourceIndex, 1)
    sourceCards.forEach((c, i) => (c.position = i))

    current.columnId = targetColumnId
    const targetCards = columnCards(targetColumnId)
    targetCards.push(current)
    targetCards.forEach((c, i) => (c.position = i))

    try {
        await boardApi.moveCard(current.id, targetColumnId, targetCards.length - 1)
    } catch (e) {
        actionError.value = e instanceof ApiError ? e.message : 'Failed to move card'
        await load()
    }
}

const moveTargets = computed((): ColumnPayload[] => {
    const card = openedMenuCard.value
    if (card === null) return []
    const kind = columns.value.find((column) => column.id === card.columnId)?.kind
    return columns.value.filter((column) => column.kind === kind)
})

function toggleCardMenu(event: Event, card: BoardCardPayload): void {
    openColumnMenuId.value = null
    const popover = cardMenuPopover.value
    if (popover === null) return
    if (openedMenuCard.value?.id === card.id) {
        popover.hide()
        openedMenuCard.value = null
        return
    }
    openedMenuCard.value = card
    popover.show(event)
    void nextTick(() => popover.alignOverlay())
}

function onCardMenuColumnChange(columnId: string | null): void {
    const card = openedMenuCard.value
    cardMenuPopover.value?.hide()
    if (card === null || columnId === null) return
    void moveCardToColumn(card, columnId)
}

function toggleColumnMenu(column: ColumnPayload): void {
    cardMenuPopover.value?.hide()
    openColumnMenuId.value = openColumnMenuId.value === column.id ? null : column.id
}

async function setDailyTasks(column: ColumnPayload, mode: DailyTasksMode | null): Promise<void> {
    openColumnMenuId.value = null
    if (column.dailyTasks === mode) return
    actionError.value = null
    const previous = column.dailyTasks
    column.dailyTasks = mode
    try {
        await boardApi.setColumnDailyTasks(column.id, mode)
    } catch (e) {
        column.dailyTasks = previous
        actionError.value = e instanceof ApiError ? e.message : 'Failed to update daily tasks'
    }
}

async function addColumn(): Promise<void> {
    const name = newColumnName.value.trim()
    if (name === '') return
    actionError.value = null
    try {
        const column = await boardApi.createColumn(projectId.value, name, newColumnKind.value)
        columns.value.push(column)
        newColumnName.value = ''
        newColumnKind.value = 'task'
        addingColumn.value = false
    } catch (e) {
        actionError.value = e instanceof ApiError ? e.message : 'Failed to add column'
    }
}

function cancelAdd(): void {
    addingColumn.value = false
    newColumnName.value = ''
    newColumnKind.value = 'task'
}

function onRenamed(name: string): void {
    if (renameTarget.value) renameTarget.value.name = name
}

function askDelete(column: ColumnPayload): void {
    confirm.require({
        header: 'Delete column',
        message: `Delete column “${column.name}”? Columns that contain cards cannot be deleted.`,
        acceptProps: { label: 'Delete', severity: 'danger' },
        rejectProps: { label: 'Cancel', severity: 'secondary' },
        accept: () => confirmDelete(column),
    })
}

async function confirmDelete(target: ColumnPayload): Promise<void> {
    if (deleting.value) return
    deleting.value = true
    actionError.value = null
    try {
        await boardApi.deleteColumn(target.id)
        columns.value = columns.value.filter((c) => c.id !== target.id)
        columns.value.forEach((c, i) => (c.position = i))
    } catch (e) {
        actionError.value = e instanceof ApiError ? e.message : 'Failed to delete column'
    } finally {
        deleting.value = false
    }
}

function askPurgeColumn(column: ColumnPayload): void {
    openColumnMenuId.value = null
    const count = cards.value.filter((card) => card.columnId === column.id).length
    confirm.require({
        header: 'Remove all cards',
        message: `Remove all ${count} ${count === 1 ? 'sticker' : 'stickers'} from “${column.name}”? The column itself is kept. This cannot be undone.`,
        acceptProps: { label: 'Remove all', severity: 'danger' },
        rejectProps: { label: 'Cancel', severity: 'secondary' },
        accept: () => purgeColumn(column),
    })
}

async function purgeColumn(column: ColumnPayload): Promise<void> {
    actionError.value = null
    try {
        await boardApi.purgeColumnCards(column.id)
        cards.value = cards.value.filter((card) => card.columnId !== column.id)
        if (activeCard.value !== null && activeCard.value.columnId === column.id) closeCard()
    } catch (e) {
        actionError.value = e instanceof ApiError ? e.message : 'Failed to remove cards'
    }
}

function startAddCard(columnId: string): void {
    addingCardColumnId.value = columnId
}

function cancelAddCard(): void {
    addingCardColumnId.value = null
}

async function addCard(columnId: string, title: string, isDraft: boolean = false): Promise<void> {
    const trimmed = title.trim()
    if (trimmed === '') return
    actionError.value = null
    try {
        const card = await boardApi.createCard(columnId, trimmed, '', isDraft)
        cards.value.push({ ...card, unseenCount: 0, occurrence: null })
        cancelAddCard()
    } catch (e) {
        actionError.value = e instanceof ApiError ? e.message : 'Failed to add card'
    }
}

function onStickerUpdated(card: BoardCardPayload, patch: Partial<CardPayload>): void {
    Object.assign(card, patch)
}

function onCardUpdated(patch: Partial<CardPayload>): void {
    const card = activeCard.value
    if (!card) return
    Object.assign(card, patch)
    if (patch.archived && !showArchived.value) {
        cards.value = cards.value.filter((c) => c.id !== card.id)
        closeCard()
    }
}

function onCardDeleted(cardId: string): void {
    cards.value = cards.value.filter((card) => card.id !== cardId)
    closeCard()
}

async function toggleArchived(): Promise<void> {
    showArchived.value = !showArchived.value
    await load()
}

function archivedCardKind(card: BoardCardPayload): ColumnKind | undefined {
    return columns.value.find((column) => column.id === card.columnId)?.kind
}

function canManageArchivedCard(card: BoardCardPayload): boolean {
    return isAdmin.value || card.creatorId === auth.user?.id
}

function canRestoreArchivedCard(card: BoardCardPayload): boolean {
    return canManageArchivedCard(card)
}

function canDeleteArchivedCard(card: BoardCardPayload): boolean {
    return archivedCardKind(card) === 'sticker' || canManageArchivedCard(card)
}

async function restoreArchivedCard(card: BoardCardPayload): Promise<void> {
    actionError.value = null
    try {
        await boardApi.restoreCard(card.id)
        card.archived = false
        card.archivedAt = null
    } catch (e) {
        actionError.value = e instanceof ApiError ? e.message : 'Failed to restore card'
    }
}

function askDeleteArchivedCard(card: BoardCardPayload): void {
    confirm.require({
        header: 'Delete card',
        message: archivedCardKind(card) === 'sticker'
            ? `Delete sticker “${card.title}”? This cannot be undone.`
            : `Delete card “${card.title}” permanently? Its comments, attachments and activity will be removed. This cannot be undone.`,
        acceptProps: { label: 'Delete', severity: 'danger' },
        rejectProps: { label: 'Cancel', severity: 'secondary' },
        accept: () => deleteArchivedCard(card),
    })
}

async function deleteArchivedCard(card: BoardCardPayload): Promise<void> {
    actionError.value = null
    try {
        await boardApi.deleteCard(card.id)
        cards.value = cards.value.filter((current) => current.id !== card.id)
        if (activeCard.value?.id === card.id) closeCard()
    } catch (e) {
        actionError.value = e instanceof ApiError ? e.message : 'Failed to delete card'
    }
}

async function onLabelsChanged(): Promise<void> {
    await load()
}

function onDocumentClick(): void {
    openColumnMenuId.value = null
    openedMenuCard.value = null
}

onMounted(async () => {
    document.addEventListener('click', onDocumentClick)
    await load()
    await refreshChatUnread()
})

onBeforeUnmount(() => {
    document.removeEventListener('click', onDocumentClick)
})

watch(projectId, async () => {
    openColumnMenuId.value = null
    cardMenuPopover.value?.hide()
    openedMenuCard.value = null
    addingColumn.value = false
    newColumnName.value = ''
    newColumnKind.value = 'task'
    addingCardColumnId.value = null
    showArchived.value = false
    activeCard.value = null
    showLabelsDialog.value = false
    chatUnread.value = 0
    await load()
    await refreshChatUnread()
})

watch(
    () => route.query.card,
    () => {
        void syncActiveCard()
    },
)

watch(
    () => route.query.tab,
    (value) => {
        if (value == null) return
        const query = { ...route.query }
        delete query.tab
        void router.replace({ query })
    },
    { immediate: true },
)

function setActiveCard(card: BoardCardPayload): void {
    activeCard.value = card
    void markSeen(card.id)
    if (cardIdFromRoute.value === card.id) return
    const query: LocationQueryRaw = { ...route.query, card: card.id }
    delete query.tab
    void router.push({ query })
}

function closeCard(): void {
    activeCard.value = null
    void removeCardQuery()
}

function openUsersDialog(): void {
    showUsersDialog.value = true
}
</script>

<template>
    <main class="flex min-w-0 flex-1 flex-col">
        <div class="border-b border-line px-4 py-3 sm:px-6 sm:py-4">
            <div
                v-if="error"
                class="rounded-lg border border-danger/40 bg-danger/10 px-4 py-3 text-danger-text">
                {{ error }}
            </div>
            <template v-else-if="detail">
                <div class="mb-2 flex flex-wrap items-center gap-4 md:gap-10">
                    <h1 class="text-xl font-semibold sm:text-2xl">{{ detail.project.name }}</h1>
                    <span
                        v-if="detail.project.archived"
                        class="rounded-full border border-warn/40 bg-warn/10 px-2 py-0.5 text-xs text-warn-text">
                        Archived</span>
                    <div>
                        <Button
                            v-if="detail.project.info"
                            severity="secondary" text size="small" class="fa-lg"
                            title="Project info" aria-label="Project info"
                            @click="infoOpen = true">
                            <i class="fa-solid fa-circle-info"></i>
                        </Button>
                        <Button
                            severity="info" text size="small" class="fa-lg"
                            title="Users" aria-label="Users"
                            @click="openUsersDialog">
                            <i class="fa-solid fa-user-group"></i>
                        </Button>
                        <Button
                            severity="secondary" text size="small" class="fa-lg"
                            title="Labels" aria-label="Labels"
                            @click="showLabelsDialog = true">
                            <i class="fa-solid fa-tags"></i>
                        </Button>
                        <!-- Show/Hide archive -->
                        <Button
                            :severity="showArchived ? 'info' : 'secondary'"
                            text size="small" class="fa-lg"
                            :title="showArchived ? 'Hide archived cards' : 'Show archived cards'"
                            :aria-label="showArchived ? 'Hide archived cards' : 'Show archived cards'"
                            :aria-pressed="showArchived"
                            @click="toggleArchived">
                            <i class="fa-solid fa-box-archive"></i>
                        </Button>
                        <Button
                            v-if="!detail.project.archived"
                            severity="secondary" text size="small" class="relative fa-lg"
                            :title="chatUnread > 0 ? `Chat: ${chatUnread} unread` : 'Chat'"
                            :aria-label="chatUnread > 0 ? `Chat: ${chatUnread} unread` : 'Chat'"
                            @click="openChat">
                            <i class="fa-solid fa-comments"></i>
                            <span
                                v-if="chatUnread > 0"
                                class="absolute -top-0.5 -right-0.5 min-w-4 rounded-full bg-brand px-1 text-[10px] leading-4 font-semibold text-white">
                                {{ chatUnread > 99 ? '99+' : chatUnread }}</span>
                        </Button>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <span
                        v-for="member in detail.members"
                        :key="member.userId"
                        class="inline-flex items-center gap-1.5 rounded-full bg-raised px-2.5 py-1 text-xs text-body">
                        <OnlineDot :user-id="member.userId"/>
                        {{ member.displayName }}
                        <span v-if="member.role === 'admin'" class="text-muted">· admin</span>
                        <CallBadge :project-id="projectId" :user-id="member.userId"/>
                    </span>
                </div>
            </template>
            <p v-else class="text-faint">Loading…</p>
        </div>

        <div class="flex min-h-0 flex-1 flex-col p-3 sm:p-6">
            <p v-if="actionError"
               class="mb-3 rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-danger-text">
                {{ actionError }}
            </p>
            <div
                v-if="detail"
                ref="boardEl"
                class="flex min-h-0 flex-1 items-start gap-3 overflow-x-auto pb-2 max-sm:snap-x max-sm:snap-mandatory">
                <p v-if="columns.length === 0" class="max-w-xs py-2 text-faint">
                    This board has no columns yet. Use “+ Add column” to start organizing cards.
                </p>
                <div
                    v-if="showArchived"
                    class="relative flex max-h-full w-full shrink-0 snap-start flex-col rounded-xl bg-panel sm:w-72">
                    <div class="flex items-center border-b border-line px-3 py-2">
                        <div class="flex min-w-0 flex-1 items-center gap-2">
                            <i class="fa-solid fa-box-archive shrink-0 text-xs text-muted" title="Archive" aria-hidden="true"/>
                            <span class="min-w-0 truncate font-semibold">Archive</span>
                            <span
                                class="shrink-0 rounded-full bg-active px-1.5 py-0.5 text-xs font-medium text-muted"
                                :aria-label="`${archivedCards.length} archived cards`">{{ archivedCards.length }}</span>
                        </div>
                        <Button
                            severity="secondary" size="small" text
                            title="Hide archived cards" aria-label="Hide archived cards"
                            @click="toggleArchived">
                            <i class="fa-solid fa-xmark" aria-hidden="true"/>
                        </Button>
                    </div>
                    <div class="flex min-h-0 flex-col gap-1 p-2">
                        <div class="flex min-h-10 flex-col gap-1.5 overflow-y-auto pb-1">
                            <Card
                                v-for="card in archivedCards" :key="card.id"
                                class="w-full shrink-0 cursor-pointer rounded-lg border border-line bg-raised shadow-card transition-colors hover:border-line-emphasis"
                                :data-card-id="card.id"
                                @click="setActiveCard(card)">
                                <template #content>
                                    <button
                                        type="button"
                                        class="w-full min-w-0 cursor-pointer rounded-sm text-left wrap-break-word focus-visible:outline-2 focus-visible:outline-brand">
                                        {{ card.title }}
                                    </button>
                                    <div class="mt-2 flex items-center justify-end gap-1">
                                        <Button
                                            v-if="canRestoreArchivedCard(card)"
                                            label="Restore" severity="secondary" size="small" text
                                            @click.stop="restoreArchivedCard(card)"/>
                                        <Button
                                            v-if="canDeleteArchivedCard(card)"
                                            label="Delete" severity="danger" size="small" text
                                            @click.stop="askDeleteArchivedCard(card)"/>
                                    </div>
                                </template>
                            </Card>
                            <p v-if="archivedCards.length === 0" class="px-2 py-1 text-xs text-faint">
                                No archived cards
                            </p>
                        </div>
                    </div>
                </div>
                <BoardColumn
                    v-for="column in columns" :key="column.id"
                    :column="column"
                    :cards="columnCards(column.id)"
                    :unseen-count="columnUnseen(column.id)"
                    :menu-open="openColumnMenuId === column.id"
                    :adding-card="addingCardColumnId === column.id"
                    :is-admin="isAdmin"
                    :current-user-id="auth.user?.id ?? null"
                    :member-names="memberNames"
                    :member-avatars="memberAvatars"
                    :member-colors="memberColors"
                    :label-names="labelNames"
                    :label-colors="labelColors"
                    @toggle-menu="toggleColumnMenu(column)"
                    @rename="renameTarget = column"
                    @set-daily-mode="setDailyTasks(column, $event)"
                    @purge="askPurgeColumn(column)"
                    @delete="askDelete(column)"
                    @open-card="setActiveCard"
                    @toggle-card-menu="toggleCardMenu"
                    @toggle-occurrence="toggleOccurrence"
                    @toggle-sticker="toggleSticker"
                    @delete-sticker="askDeleteSticker"
                    @sticker-updated="onStickerUpdated"
                    @start-add-card="startAddCard(column.id)"
                    @add-card="addCard"
                    @cancel-add-card="cancelAddCard"/>

                <div v-if="addingColumn" class="w-full shrink-0 snap-start rounded-xl border border-line-strong bg-panel p-2 sm:w-72">
                    <InputText
                        v-model="newColumnName"
                        autofocus placeholder="Column name" class="w-full"
                        @keydown.enter="addColumn" @keydown.esc="cancelAdd"/>
                    <div class="mt-2 flex gap-1">
                        <button
                            v-for="option in COLUMN_KINDS" :key="option.value"
                            type="button"
                            class="cursor-pointer rounded-full border px-2.5 py-1 text-xs transition-colors"
                            :class="newColumnKind === option.value ? 'border-brand bg-brand/15 font-medium text-brand-text' : 'border-line-strong text-muted hover:border-line-emphasis hover:text-body'"
                            @click="newColumnKind = option.value">{{ option.label }}
                        </button>
                    </div>
                    <div class="mt-2 flex gap-2">
                        <Button label="Add" :disabled="newColumnName.trim() === ''" @click="addColumn"/>
                        <Button severity="secondary" label="Cancel" @click="cancelAdd"/>
                    </div>
                </div>
                <button
                    v-else
                    @click="addingColumn = true" type="button"
                    class="w-full shrink-0 cursor-pointer snap-start rounded-xl bg-panel/50 px-3 py-2 text-left text-body transition-colors hover:bg-panel hover:text-strong sm:mr-6 sm:w-72">
                    + Add column
                </button>
            </div>
        </div>

        <Popover ref="cardMenuPopover" class="w-56" :pt="{ content: 'p-2' }">
            <div v-if="openedMenuCard">
                <p class="mb-1.5 text-xs font-medium text-muted">Move to column</p>
                <Select
                    @click.stop
                    :model-value="openedMenuCard.columnId"
                    :options="moveTargets" option-label="name" option-value="id"
                    size="small" fluid
                    @change="onCardMenuColumnChange($event.value)"/>
            </div>
        </Popover>

        <RenameColumnDialog
            v-if="renameTarget"
            :column-id="renameTarget.id"
            :initial-name="renameTarget.name"
            @close="renameTarget = null"
            @renamed="onRenamed"
        />
        <CardDialog
            v-if="activeCard"
            :key="activeCard.id"
            :card="activeCard"
            :labels="labels"
            :members="detail?.members ?? []"
            :columns="columns"
            :project-name="detail?.project.name ?? ''"
            :is-admin="isAdmin"
            :realtime-tick="realtimeTick"
            @close="closeCard"
            @updated="onCardUpdated"
            @deleted="onCardDeleted"
        />
        <LabelsDialog
            v-if="showLabelsDialog"
            :project-id="projectId"
            :labels="labels"
            :can-delete="isAdmin"
            @close="showLabelsDialog = false"
            @changed="onLabelsChanged"
        />
        <ProjectUsersDialog
            v-if="showUsersDialog"
            :project-id="projectId"
            :online-user-ids="presence.onlineUserIds"
            :presence-available="presence.available"
            @close="showUsersDialog = false"
        />
        <ProjectInfoDialog v-if="infoOpen" :project-id="projectId" @close="infoOpen = false"/>
    </main>
</template>
