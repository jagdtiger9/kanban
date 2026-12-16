<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { Divider, OverlayBadge, Popover } from 'primevue'
import Button from 'primevue/button'
import Drawer from 'primevue/drawer'
import Select from 'primevue/select'
import { useConfirm } from 'primevue/useconfirm'
import { ApiError, ping } from '../api/client'
import type { ProjectPayload } from '../api/projects'
import type { UserEventItem } from '../api/userEvents'
import MembersDialog from '../components/MembersDialog.vue'
import CallLayer from '../call/CallLayer.vue'
import ProjectCreateDialog from '../components/ProjectCreateDialog.vue'
import ProjectInfoDialog from '../components/ProjectInfoDialog.vue'
import ProjectListItem from '../components/ProjectListItem.vue'
import RenameProjectDialog from '../components/RenameProjectDialog.vue'
import UserAvatar from '../components/UserAvatar.vue'
import { useAuthStore } from '../stores/auth'
import { useProjectsStore } from '../stores/projects'
import { useUserEventsStore } from '../stores/userEvents'
import { useUserRealtime } from '../composables/useUserRealtime'
import { useOnlinePresence } from '../composables/useOnlinePresence'
import { useTheme } from '../composables/useTheme'
import { relativeTime } from '../utils/dates'
import { isAdminTier, isGlobalAdmin } from '../utils/roles'
import { USER_EVENT_GUIDE } from '../utils/userEventGuide'
import { userEventVerb } from '../utils/userEventVerbs'

type ApiState = 'checking' | 'ok' | 'down'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const projects = useProjectsStore()
const events = useUserEventsStore()
const confirm = useConfirm()
const { isDark, toggleTheme } = useTheme()

const notificationsOpen = ref(false)

useUserRealtime(computed(() => auth.user?.id ?? null))
useOnlinePresence(computed(() => auth.user?.id ?? null))

watch(
    () => events.unreadCount,
    (count) => {
        document.title = count > 0 ? `(${count}) Kanban` : 'Kanban'
    },
    { immediate: true },
)

watch(notificationsOpen, async (open) => {
    if (!open) return
    if (!events.initialized) await events.load()
})

function openNotifications(): void {
    notificationsOpen.value = true
}

const eventGuideRef = ref<InstanceType<typeof Popover> | null>(null)

function openEventGuide(event: Event): void {
    eventGuideRef.value?.toggle(event)
}

function openEvent(item: UserEventItem): void {
    if (item.projectId === null) return
    void events.markItemSeen(item.id)
    notificationsOpen.value = false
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

const apiState = ref<ApiState>('checking')
const isAdmin = computed(() => isGlobalAdmin(auth.user))
const canManageUsers = computed(() => isAdminTier(auth.user))

const showCreate = ref(false)
const renameTarget = ref<ProjectPayload | null>(null)
const membersTarget = ref<ProjectPayload | null>(null)
const infoTarget = ref<ProjectPayload | null>(null)
const actionError = ref<string | null>(null)
const projectsCollapsed = ref(true)
const drawerOpen = ref(false)

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') drawerOpen.value = false
}

watch(
    () => route.fullPath,
    () => {
        drawerOpen.value = false
    },
)

watch(membersTarget, (target) => {
    if (target === null) {
        projects.fetchProjects()
    }
})

onMounted(async () => {
    document.addEventListener('keydown', onKeydown)
    await projects.fetchProjects()
    void events.load()
    try {
        await ping()
        apiState.value = 'ok'
    } catch {
        apiState.value = 'down'
    }
})

onBeforeUnmount(() => {
    document.title = 'Kanban'
    document.removeEventListener('keydown', onKeydown)
})

async function logout(): Promise<void> {
    events.reset()
    await auth.logout()
    await router.push({ name: 'login' })
}

function onCreated(id: string): void {
    router.push({ name: 'project', params: { id } })
}

interface ConfirmOptions {
    header: string
    message: string
    acceptLabel: string
    danger: boolean
    action: () => Promise<void> | void
}

function ask(options: ConfirmOptions): void {
    confirm.require({
        header: options.header,
        message: options.message,
        acceptProps: { label: options.acceptLabel, severity: options.danger ? 'danger' : undefined },
        rejectProps: { label: 'Cancel', severity: 'secondary' },
        accept: async () => {
            actionError.value = null
            try {
                await options.action()
            } catch (e) {
                actionError.value = e instanceof ApiError ? e.message : 'Something went wrong'
            }
        },
    })
}

function askArchive(project: ProjectPayload): void {
    ask({
        header: 'Archive project',
        message: `Archive “${project.name}”? It disappears from the active list and can be restored later.`,
        acceptLabel: 'Archive',
        danger: false,
        action: () => projects.archiveProject(project.id),
    })
}

function askRestore(project: ProjectPayload): void {
    ask({
        header: 'Restore project',
        message: `Restore “${project.name}”?`,
        acceptLabel: 'Restore',
        danger: false,
        action: () => projects.restoreProject(project.id),
    })
}

function askDelete(project: ProjectPayload): void {
    ask({
        header: 'Delete project',
        message: `Permanently delete “${project.name}”? This cannot be undone.`,
        acceptLabel: 'Delete',
        danger: true,
        action: async () => {
            await projects.deleteProject(project.id)
            if (route.name === 'project' && route.params.id === project.id) {
                router.push({ name: 'board' })
            }
        },
    })
}

async function onFavourite(project: ProjectPayload, isFavourite: boolean): Promise<void> {
    actionError.value = null
    try {
        await projects.toggleFavourite(project.id, isFavourite)
    } catch (e) {
        actionError.value = e instanceof ApiError ? e.message : 'Something went wrong'
    }
}

const settingsRef = ref()
const openSettings = (event: Event) => {
    settingsRef.value.toggle(event)
}
</script>

<template>
    <div class="flex h-screen flex-col">
        <header class="flex h-14 items-center justify-between border-b border-line bg-panel/60 px-4">
            <div class="flex items-center gap-3">
                <Button
                    aria-label="Open menu"
                    aria-controls="app-drawer"
                    :aria-expanded="drawerOpen"
                    severity="secondary"
                    outlined
                    size="small"
                    class="lg:hidden"
                    label="☰"
                    @click="drawerOpen = !drawerOpen"
                />
                <RouterLink to="/" class="font-semibold">
                    <!--                    <i class="fa-solid fa-dharmachakra"></i>-->
                    <i class="fa-solid fa-spinner fa-xl dark:text-yellow-400 text-blue-600"></i>
                </RouterLink>
                <RouterLink to="/" class="font-semibold">
                    Flow keeper
                </RouterLink>
            </div>
            <div class="lg:hidden">
                <button
                    type="button"
                    class="cursor-pointer text-white/70 hover:text-white"
                    :aria-label="events.unreadCount > 0 ? `Notifications (${events.unreadCount} unread)` : 'Notifications'"
                    title="Notifications"
                    @click="openNotifications">
                    <OverlayBadge
                        v-if="events.unreadCount"
                        :value="events.unreadCount > 9 ? '9+' : events.unreadCount"
                        size="small" severity="warn">
                        <i class="fa-regular fa-bell fa-lg"></i>
                    </OverlayBadge>
                    <i v-else class="fa-regular fa-bell fa-lg"></i>
                </button>
            </div>
            <div class="hidden lg:flex items-center gap-3">
                <div class="flex items-center gap-1.5 text-xs text-muted">
                    <span
                        class="size-2 rounded-full"
                        :class="apiState === 'ok' ? 'bg-emerald-500' : apiState === 'down' ? 'bg-danger' : 'bg-warn'"
                        :title="apiState === 'ok' ? 'api ok' : apiState === 'down' ? 'api down' : 'checking api…'"/>
                </div>
                <button
                    type="button"
                    class="cursor-pointer text-white/70 hover:text-white"
                    :aria-label="events.unreadCount > 0 ? `Notifications (${events.unreadCount} unread)` : 'Notifications'"
                    title="Notifications"
                    @click="openNotifications">
                    <OverlayBadge
                        v-if="events.unreadCount"
                        :value="events.unreadCount > 9 ? '9+' : events.unreadCount"
                        size="small" severity="warn">
                        <i class="fa-regular fa-bell fa-lg text-body"></i>
                    </OverlayBadge>
                    <i v-else class="fa-regular fa-bell fa-lg text-body"></i>
                </button>
                <button
                    type="button"
                    class="cursor-pointer text-body hover:text-strong"
                    :aria-label="isDark ? 'Switch to light theme' : 'Switch to dark theme'"
                    :title="isDark ? 'Switch to light theme' : 'Switch to dark theme'"
                    @click="toggleTheme">
                    <i class="fa-solid fa-lg" :class="isDark ? 'fa-sun text-yellow-500' : 'fa-moon text-mist-600'"></i>
                </button>
                <div @click="openSettings($event)" class="cursor-pointer">
                    <UserAvatar
                        :user-id="auth.user?.id ?? ''"
                        :name="auth.user?.displayName ?? null"
                        :avatar-version="auth.user?.avatarVersion ?? null"
                        :color="auth.user?.avatarColor ?? null" size="md"/>
                </div>
            </div>
        </header>

        <div class="flex flex-1 overflow-hidden">
            <div v-if="drawerOpen" @click="drawerOpen = false"
                 class="fixed inset-0 z-30 bg-black/60 lg:hidden"/>
            <aside
                id="app-drawer"
                class="fixed inset-y-0 left-0 z-40 flex w-72 max-w-[calc(100vw-3rem)] shrink-0 flex-col gap-4 overflow-y-auto border-r border-line bg-panel p-4 transition-transform duration-200 lg:static lg:z-auto lg:w-60 lg:bg-panel/40"
                :class="{ 'max-lg:-translate-x-full': !drawerOpen }">
                <div class="flex items-center justify-between lg:hidden">
                    <h2 class="text-xs font-semibold uppercase tracking-wider text-faint">Menu</h2>
                    <Button
                        @click="drawerOpen = false"
                        aria-label="Close menu" severity="secondary" text size="small" label="✕"/>
                </div>

                <div class="flex items-center gap-3 border-b border-line pb-3 lg:hidden">
                    <UserAvatar
                        :user-id="auth.user?.id ?? ''"
                        :name="auth.user?.displayName ?? null"
                        :avatar-version="auth.user?.avatarVersion ?? null"
                        :color="auth.user?.avatarColor ?? null"
                        size="md"/>
                    <div class="truncate font-medium">{{ auth.user?.displayName }}</div>
                    <div
                        class="size-2 rounded-full"
                        :class="apiState === 'ok' ? 'bg-emerald-500' : apiState === 'down' ? 'bg-danger' : 'bg-warn'"
                        :title="apiState === 'ok' ? 'api ok' : apiState === 'down' ? 'api down' : 'checking api…'"/>
                </div>

                <ul v-if="projects.favouriteProjects.length > 0" class="space-y-0.5">
                    <ProjectListItem
                        v-for="project in projects.favouriteProjects"
                        :key="project.id"
                        :project="project"
                        :can-delete="isAdmin"
                        @favourite="onFavourite(project, $event)"
                        @members="membersTarget = project"
                        @info="infoTarget = project"
                        @rename="renameTarget = project"
                        @archive="askArchive(project)"
                        @delete="askDelete(project)"/>
                </ul>

                <div class="flex items-center justify-between">
                    <button
                        type="button"
                        class="flex cursor-pointer items-center gap-1.5 font-semibold text-muted hover:text-body"
                        :aria-expanded="!projectsCollapsed" aria-controls="other-projects"
                        @click="projectsCollapsed = !projectsCollapsed">
                        <span class="w-4 text-base leading-none">{{ projectsCollapsed ? '▸' : '▾' }}</span>
                        Projects
                    </button>
                    <Button
                        aria-label="New project"
                        severity="secondary"
                        text
                        size="small"
                        label="+ New"
                        @click="showCreate = true"/>
                </div>

                <p v-if="actionError"
                   class="rounded-lg border border-danger/40 bg-danger/10 px-2 py-1.5 text-xs text-danger-text">
                    {{ actionError }}
                </p>

                <p v-if="projects.error"
                   class="rounded-lg border border-danger/40 bg-danger/10 px-2 py-1.5 text-xs text-danger-text">
                    {{ projects.error }}
                    <Button
                        severity="secondary"
                        text
                        size="small"
                        class="mt-1"
                        label="Retry"
                        @click="projects.fetchProjects()"/>
                </p>
                <p v-else-if="!projects.initialized" class="text-faint">Loading…</p>
                <template v-else>
                    <ul v-show="!projectsCollapsed" id="other-projects" class="space-y-0.5">
                        <ProjectListItem
                            v-for="project in projects.otherProjects"
                            :key="project.id"
                            :project="project"
                            :can-delete="isAdmin"
                            @favourite="onFavourite(project, $event)"
                            @members="membersTarget = project"
                            @info="infoTarget = project"
                            @rename="renameTarget = project"
                            @archive="askArchive(project)"
                            @delete="askDelete(project)"/>
                    </ul>
                    <div v-if="projects.activeProjects.length === 0"
                         class="rounded-lg border border-dashed border-line-strong px-3text-center">
                        <p class="text-faint">No projects yet.</p>
                        <Button
                            text
                            size="small"
                            class="mt-1"
                            label="Create your first project"
                            @click="showCreate = true"/>
                    </div>
                </template>

                <template v-if="projects.archivedProjects.length > 0">
                    <h2 class="text-xs font-semibold uppercase tracking-wider text-faint">Archived</h2>
                    <ul class="space-y-0.5">
                        <li v-for="project in projects.archivedProjects"
                            :key="project.id"
                            class="flex items-center rounded-lg px-2 py-1.5 hover:bg-raised">
                            <span class="min-w-0 flex-1 truncate text-faint">{{ project.name }}</span>
                            <Button
                                severity="secondary"
                                text
                                size="small"
                                label="Restore"
                                @click="askRestore(project)"/>
                        </li>
                    </ul>
                </template>

                <RouterLink
                    to="/daily"
                    class="text-body transition-colors hover:border-line-emphasis hover:text-strong">
                    Today
                </RouterLink>

                <RouterLink
                    v-if="canManageUsers"
                    to="/admin/users"
                    class="text-body transition-colors hover:border-line-emphasis hover:text-strong">
                    Users
                </RouterLink>

                <div class="mt-auto space-y-1 border-t border-line lg:hidden">
                    <RouterLink
                        to="/settings"
                        class="block rounded-lg px-2 py-2 text-body transition-colors hover:bg-raised hover:text-strong">
                        Settings
                    </RouterLink>
                    <Button
                        severity="secondary"
                        text
                        size="small"
                        class="w-full justify-start pt-3 pb-2"
                        :label="isDark ? 'Light theme' : 'Dark theme'"
                        @click="toggleTheme">
                        <i class="fa-solid fa-lg" :class="isDark ? 'fa-sun text-yellow-500' : 'fa-moon text-mist-600'"></i>
                    </Button>
                    <Button
                        severity="secondary"
                        text
                        size="small"
                        class="w-full justify-start"
                        label="Log out"
                        @click="logout"/>
                </div>
            </aside>

            <RouterView/>
        </div>

        <ProjectCreateDialog v-if="showCreate" @close="showCreate = false" @created="onCreated"/>
        <RenameProjectDialog
            v-if="renameTarget"
            :project-id="renameTarget.id"
            :initial-name="renameTarget.name"
            @close="renameTarget = null"/>
        <MembersDialog v-if="membersTarget" :project-id="membersTarget.id" @close="membersTarget = null"/>
        <ProjectInfoDialog v-if="infoTarget" :project-id="infoTarget.id" @close="infoTarget = null"/>
        <CallLayer/>

        <Drawer v-model:visible="notificationsOpen" position="right" class="w-150 max-w-[90vw]">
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

        <Popover ref="settingsRef">
            <div class="flex flex-col gap-3">
                <span class="text-body">{{ auth.user?.displayName }}</span>
                <Divider/>
                <RouterLink to="/settings">
                    <i class="fa-solid fa-gear fa-lg text-body hover:text-strong" title="Settings"></i>
                    Settings
                </RouterLink>
                <Button text @click="logout" class="p-1 justify-start">Log out</Button>
            </div>
        </Popover>
    </div>
</template>
