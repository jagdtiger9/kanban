<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import Button from 'primevue/button'
import { useConfirm } from 'primevue/useconfirm'
import * as projectsApi from '../api/projects'
import type { MemberPayload } from '../api/projects'
import { ApiError } from '../api/client'
import { useDateTime } from '../composables/useDateTime'
import { useAuthStore } from '../stores/auth'
import { useCallStore } from '../call/store'
import Modal from './Modal.vue'
import OnlineDot from './OnlineDot.vue'
import UserAvatar from './UserAvatar.vue'

const props = defineProps<{
    projectId: string
    onlineUserIds: ReadonlySet<string>
    presenceAvailable: boolean | null
}>()

const emit = defineEmits<{ close: [] }>()

const auth = useAuthStore()
const call = useCallStore()
const { relativeTime } = useDateTime()
const confirm = useConfirm()

function callMember(member: MemberPayload): void {
    emit('close')
    void call.callUser(props.projectId, member.userId)
}

function askNotify(member: MemberPayload): void {
    confirm.require({
        header: 'Notify',
        message: `Notify ${member.displayName} that you want to call?`,
        acceptProps: { label: 'Yes' },
        rejectProps: { label: 'No', severity: 'secondary' },
        accept: () => {
            // TODO: send the notification (Telegram) — not implemented yet.
        },
    })
}

const members = ref<MemberPayload[]>([])
const loading = ref(true)
const error = ref<string | null>(null)

const selfId = computed(() => auth.user?.id ?? '')
const presenceShown = computed(() => props.presenceAvailable === true)

const sortedMembers = computed(() =>
    [...members.value].sort((a, b) => {
        // Online members count as "now", so they lead the list.
        const online = Number(isOnline(b.userId)) - Number(isOnline(a.userId))
        if (online !== 0) return online
        const recency = lastSeenRank(b) - lastSeenRank(a)
        return recency !== 0 ? recency : a.displayName.localeCompare(b.displayName)
    }),
)

function isOnline(userId: string): boolean {
    return props.onlineUserIds.has(userId)
}

function lastSeenRank(member: MemberPayload): number {
    // Never-seen members rank lowest; every real timestamp is after the epoch.
    return member.lastSeenAt === null ? 0 : Date.parse(member.lastSeenAt)
}

function lastSeenLabel(member: MemberPayload): string {
    if (member.lastSeenAt === null) return 'Never on this board'
    const relative = relativeTime(member.lastSeenAt)
    return relative === '' ? 'Last board visit unknown' : `Last on this board ${relative}`
}

async function loadMembers(): Promise<void> {
    loading.value = true
    try {
        members.value = (await projectsApi.getProject(props.projectId)).members
    } catch (e) {
        error.value = e instanceof ApiError ? e.message : 'Failed to load users'
    } finally {
        loading.value = false
    }
}

onMounted(loadMembers)
</script>

<template>
    <Modal @close="emit('close')">
        <template #title>Users</template>
        <div class="space-y-3">
            <p v-if="error" class="rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-danger-text">
                {{ error }}
            </p>
            <p v-if="presenceAvailable === null" class="rounded-lg bg-raised px-3 py-2 text-xs text-faint">
                Checking online status…
            </p>
            <p v-else-if="presenceAvailable === false" class="rounded-lg bg-raised px-3 py-2 text-xs text-faint">
                Online status is unavailable. Last board visits are still shown.
            </p>

            <p v-if="loading" class="text-faint">Loading…</p>
            <ul v-else class="divide-y divide-line">
                <li
                    v-for="member in sortedMembers"
                    :key="member.userId"
                    class="flex items-center gap-3 py-2.5">
                    <UserAvatar
                        :user-id="member.userId"
                        :name="member.displayName"
                        :avatar-version="member.avatarVersion"
                        :color="member.avatarColor"
                        size="md"/>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-strong">
                            {{ member.displayName }}
                            <span v-if="member.userId === selfId" class="text-xs text-faint">(you)</span>
                        </p>
                        <p class="text-xs text-faint">{{ member.role === 'admin' ? 'Admin' : 'Member' }}</p>
                    </div>
                    <div class="shrink-0 text-right text-xs">
                        <span
                            v-if="presenceShown && isOnline(member.userId)"
                            class="inline-flex items-center gap-1.5 text-brand-text">
                            <OnlineDot :user-id="member.userId"/>
                            Online
                        </span>
                        <span v-else class="inline-flex items-center gap-1.5 text-faint">
                            <OnlineDot :user-id="member.userId"/>
                            {{ lastSeenLabel(member) }}
                        </span>
                    </div>
                    <div v-if="member.userId !== selfId" class="w-16 shrink-0 text-right">
                        <Button
                            v-if="presenceShown && isOnline(member.userId)"
                            size="small"
                            label="Call"
                            :disabled="!call.realtimeReady || call.status === 'joining'"
                            @click="callMember(member)"/>
                        <Button
                            v-else
                            size="small"
                            severity="secondary"
                            label="Notify"
                            @click="askNotify(member)"/>
                    </div>
                    <div v-else class="w-16 shrink-0"/>
                </li>
            </ul>
            <p v-if="!loading && sortedMembers.length === 0" class="text-faint">No members yet.</p>
        </div>
    </Modal>
</template>
