<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import Button from 'primevue/button'
import Select from 'primevue/select'
import ToggleSwitch from 'primevue/toggleswitch'
import { useConfirm } from 'primevue/useconfirm'
import { ApiError } from '../api/client'
import {
    confirmUser,
    deleteUser,
    demoteNewsMaker,
    listUsers,
    promoteNewsMaker,
    purgeUser,
    updateUserRole,
} from '../api/users'
import type { AdminUserPayload, AdminUserRole } from '../api/users'
import { useAuthStore } from '../stores/auth'
import { isGlobalAdmin } from '../utils/roles'

const auth = useAuthStore()
const confirm = useConfirm()

const users = ref<AdminUserPayload[]>([])
const loading = ref(true)
const error = ref<string | null>(null)
const busyUserId = ref<string | null>(null)

const actorGlobal = computed(() => isGlobalAdmin(auth.user))

async function load(): Promise<void> {
    loading.value = true
    error.value = null
    try {
        users.value = await listUsers()
    } catch (e) {
        error.value = e instanceof ApiError ? e.message : 'Failed to load users'
    } finally {
        loading.value = false
    }
}

async function run(user: AdminUserPayload, action: (id: string) => Promise<AdminUserPayload>): Promise<void> {
    busyUserId.value = user.id
    error.value = null
    try {
        const updated = await action(user.id)
        const index = users.value.findIndex((u) => u.id === updated.id)
        if (index >= 0) {
            users.value[index] = updated
        }
    } catch (e) {
        error.value = e instanceof ApiError ? e.message : 'Something went wrong'
    } finally {
        busyUserId.value = null
    }
}

function confirmAccount(user: AdminUserPayload): Promise<void> {
    return run(user, confirmUser)
}

function setNewsMaker(user: AdminUserPayload, enabled: boolean): Promise<void> {
    return run(user, enabled ? promoteNewsMaker : demoteNewsMaker)
}

function setRole(user: AdminUserPayload, role: AdminUserRole): Promise<void> {
    return run(user, (id) => updateUserRole(id, role))
}

const roleOptions = computed<{ label: string; value: AdminUserRole }[]>(() =>
    actorGlobal.value
        ? [
              { label: 'User', value: 'ROLE_USER' },
              { label: 'Moderator', value: 'ROLE_MODERATOR' },
              { label: 'Admin', value: 'ROLE_ADMIN' },
          ]
        : [
              { label: 'User', value: 'ROLE_USER' },
              { label: 'Moderator', value: 'ROLE_MODERATOR' },
          ],
)

function roleSelectDisabled(user: AdminUserPayload): boolean {
    return (
        user.role === 'ROLE_GLOBAL_ADMIN'
        || (!actorGlobal.value && user.role === 'ROLE_ADMIN')
        || busyUserId.value === user.id
    )
}

function canDelete(user: AdminUserPayload): boolean {
    return actorGlobal.value || (user.role !== 'ROLE_ADMIN' && user.role !== 'ROLE_GLOBAL_ADMIN')
}

function askDeleteUser(user: AdminUserPayload): void {
    confirm.require({
        header: 'Delete user',
        message: `Delete “${user.displayName}”? Their cards, comments, files and projects stay on the board. They will no longer be able to log in.`,
        acceptProps: { label: 'Delete', severity: 'danger' },
        rejectProps: { label: 'Cancel', severity: 'secondary' },
        accept: () => run(user, deleteUser),
    })
}

async function runPurge(user: AdminUserPayload): Promise<void> {
    busyUserId.value = user.id
    error.value = null
    try {
        await purgeUser(user.id)
        users.value = users.value.filter((u) => u.id !== user.id)
    } catch (e) {
        error.value = e instanceof ApiError ? e.message : 'Something went wrong'
    } finally {
        busyUserId.value = null
    }
}

function askPurgeUser(user: AdminUserPayload): void {
    confirm.require({
        header: 'Purge user',
        message: `Permanently delete “${user.displayName}” and erase all their data from the board? This cannot be undone.`,
        acceptProps: { label: 'Purge', severity: 'danger' },
        rejectProps: { label: 'Cancel', severity: 'secondary' },
        accept: () => runPurge(user),
    })
}

onMounted(load)
</script>

<template>
    <main class="flex-1 overflow-y-auto p-6">
        <div class="mx-auto max-w-3xl">
            <div class="mb-6">
                <h1 class="text-xl font-semibold">Users</h1>
                <p class="mt-1 text-muted">Assign roles, confirm or delete accounts, and manage news makers.</p>
            </div>

            <p v-if="error"
               class="mb-4 rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-danger-text">
                {{ error }}
            </p>

            <p v-if="loading" class="text-faint">Loading…</p>
            <div v-else class="overflow-x-auto rounded-xl border border-line">
                <table class="w-full min-w-xl text-left">
                    <thead class="border-b border-line bg-panel/60 text-xs uppercase tracking-wider text-faint">
                    <tr>
                        <th class="px-3 py-2 font-medium sm:px-4">Display name</th>
                        <th class="px-3 py-2 font-medium sm:px-4">Email</th>
                        <th class="px-3 py-2 font-medium sm:px-4">Status</th>
                        <th class="px-3 py-2 text-right font-medium sm:px-4">Actions</th>
                    </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                    <tr v-for="user in users" :key="user.id" class="transition-colors hover:bg-raised/50">
                        <td class="px-3 py-2.5 sm:px-4">
                            {{ user.displayName }}
                            <span v-if="user.id === auth.user?.id" class="text-xs text-faint">(you)</span>
                        </td>
                        <td class="px-3 py-2.5 text-muted sm:px-4">{{ user.email }}</td>
                        <td class="px-3 py-2.5 sm:px-4">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span
                                    v-if="user.role === 'ROLE_GLOBAL_ADMIN'"
                                    class="rounded-full bg-brand/15 px-1.5 py-0.5 text-[10px] font-medium text-brand-text">
                                        global admin
                                    </span>
                                <span
                                    v-else-if="user.role === 'ROLE_ADMIN'"
                                    class="rounded-full bg-brand/10 px-1.5 py-0.5 text-[10px] font-medium text-brand-text">
                                        admin
                                    </span>
                                <span
                                    v-else-if="user.role === 'ROLE_MODERATOR'"
                                    class="rounded-full bg-active px-1.5 py-0.5 text-[10px] font-medium text-muted">
                                        moderator
                                    </span>
                                <span
                                    v-if="user.deletedAt !== null"
                                    class="rounded-full bg-danger/15 px-1.5 py-0.5 text-[10px] font-medium text-danger-text">
                                        deleted
                                    </span>
                                <span v-if="actorGlobal && user.deletedAt === null" class="flex items-center gap-1.5 text-[10px] font-medium text-muted">
                                    <ToggleSwitch
                                        aria-label="News maker"
                                        :model-value="user.isNewsMaker"
                                        :disabled="busyUserId === user.id"
                                        @update:model-value="setNewsMaker(user, $event)"/>
                                    news maker
                                </span>
                                <span
                                    v-if="user.confirmed"
                                    class="rounded-full bg-active px-1.5 py-0.5 text-[10px] font-medium text-muted">
                                        confirmed
                                    </span>
                                <span
                                    v-else
                                    class="rounded-full bg-warn/15 px-1.5 py-0.5 text-[10px] font-medium text-warn-text">
                                        unconfirmed
                                    </span>
                            </div>
                        </td>
                        <td class="px-3 py-2.5 sm:px-4">
                            <div v-if="user.id !== auth.user?.id" class="flex justify-end gap-2">
                                <Select
                                    v-if="user.deletedAt === null"
                                    :model-value="user.role"
                                    :options="roleOptions"
                                    option-label="label"
                                    option-value="value"
                                    size="small"
                                    class="min-w-30"
                                    :disabled="roleSelectDisabled(user)"
                                    @update:model-value="(role: AdminUserRole) => setRole(user, role)"/>
                                <Button
                                    v-if="actorGlobal && !user.confirmed && user.deletedAt === null"
                                    text
                                    size="small"
                                    :disabled="busyUserId === user.id"
                                    label="Confirm"
                                    @click="confirmAccount(user)"/>
                                <Button
                                    v-if="canDelete(user) && user.deletedAt === null"
                                    text
                                    size="small"
                                    severity="danger"
                                    :disabled="busyUserId === user.id"
                                    label="Delete"
                                    @click="askDeleteUser(user)"/>
                                <Button
                                    v-if="canDelete(user) && user.deletedAt !== null"
                                    text
                                    size="small"
                                    severity="danger"
                                    :disabled="busyUserId === user.id"
                                    label="Purge"
                                    @click="askPurgeUser(user)"/>
                            </div>
                        </td>
                    </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</template>
