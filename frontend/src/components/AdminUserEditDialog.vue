<script setup lang="ts">
import { computed, ref } from 'vue'
import { Divider } from 'primevue'
import Button from 'primevue/button'
import Checkbox from 'primevue/checkbox'
import Dialog from 'primevue/dialog'
import Select from 'primevue/select'
import { useConfirm } from 'primevue/useconfirm'
import { ApiError } from '../api/client'
import type { AdminUserPayload, AdminUserRole } from '../api/users'
import { useAdminUsersStore } from '../stores/adminUsers'
import { useAuthStore } from '../stores/auth'
import { isGlobalAdmin } from '../utils/roles'

const props = defineProps<{ user: AdminUserPayload }>()

const emit = defineEmits<{ close: [] }>()

const auth = useAuthStore()
const adminUsers = useAdminUsersStore()
const confirm = useConfirm()

const busy = ref(false)
const error = ref<string | null>(null)

const actorGlobal = computed(() => isGlobalAdmin(auth.user))
const isDeleted = computed(() => props.user.deletedAt !== null)

const roleOptions = computed<{ label: string; value: AdminUserRole }[]>(() => [
    { label: 'User', value: 'ROLE_USER' },
    { label: 'Moderator', value: 'ROLE_MODERATOR' },
    ...(actorGlobal.value ? [{ label: 'Admin', value: 'ROLE_ADMIN' as const }] : []),
])

const canChangeRole = computed(
    () => props.user.role !== 'ROLE_GLOBAL_ADMIN' && (actorGlobal.value || props.user.role !== 'ROLE_ADMIN'),
)
const canDelete = computed(
    () => actorGlobal.value || (props.user.role !== 'ROLE_ADMIN' && props.user.role !== 'ROLE_GLOBAL_ADMIN'),
)

async function run(action: () => Promise<void>): Promise<boolean> {
    busy.value = true
    error.value = null
    try {
        await action()
        return true
    } catch (e) {
        error.value = e instanceof ApiError ? e.message : 'Something went wrong'
        return false
    } finally {
        busy.value = false
    }
}

function setRole(role: AdminUserRole): void {
    void run(() => adminUsers.setRole(props.user.id, role))
}

function setNewsMaker(enabled: boolean): void {
    void run(() => adminUsers.setNewsMaker(props.user.id, enabled))
}

function confirmAccount(): void {
    void run(() => adminUsers.confirmAccount(props.user.id))
}

function askDelete(): void {
    confirm.require({
        header: 'Delete user',
        message: `Delete “${props.user.displayName}”? Their cards, comments, files and projects stay on the board. They will no longer be able to log in.`,
        acceptProps: { label: 'Delete', severity: 'danger' },
        rejectProps: { label: 'Cancel', severity: 'secondary' },
        accept: async () => {
            if (await run(() => adminUsers.remove(props.user.id))) emit('close')
        },
    })
}

function askPurge(): void {
    confirm.require({
        header: 'Purge user',
        message: `Permanently delete “${props.user.displayName}” and erase all their data from the board? This cannot be undone.`,
        acceptProps: { label: 'Purge', severity: 'danger' },
        rejectProps: { label: 'Cancel', severity: 'secondary' },
        accept: async () => {
            // On success the user leaves the list, and this dialog with its row.
            await run(() => adminUsers.purge(props.user.id))
        },
    })
}
</script>

<template>
    <Dialog
        :visible="true"
        modal
        :header="user.displayName"
        class="w-md max-w-[90vw]"
        @update:visible="emit('close')">
        <p class="mt-1 mb-4 truncate text-xs text-muted">{{ user.email }}</p>

        <p v-if="error" class="mb-3 rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-xs text-danger-text">
            {{ error }}
        </p>

        <template v-if="!isDeleted">
            <label for="admin-user-role" class="mb-1 block text-body">Role</label>
            <Select
                v-if="canChangeRole"
                :model-value="user.role"
                input-id="admin-user-role"
                :options="roleOptions"
                option-label="label"
                option-value="value"
                size="small"
                class="w-full"
                :disabled="busy"
                @update:model-value="setRole"/>
            <p v-else class="text-muted">{{ user.role === 'ROLE_GLOBAL_ADMIN' ? 'Global admin' : 'Admin' }}</p>

            <template v-if="actorGlobal">
                <div class="mt-4 flex items-center gap-2">
                    <Checkbox
                        :model-value="user.isNewsMaker"
                        :binary="true"
                        input-id="admin-user-news-maker"
                        :disabled="busy"
                        @update:model-value="setNewsMaker"/>
                    <label for="admin-user-news-maker" class="cursor-pointer text-body">News maker</label>
                </div>

                <div v-if="!user.confirmed" class="mt-4 flex items-center justify-between gap-3">
                    <span class="text-warn-text">Email not confirmed</span>
                    <Button size="small" label="Confirm" :disabled="busy" @click="confirmAccount"/>
                </div>
            </template>

            <template v-if="canDelete">
                <Divider/>
                <div class="flex items-center justify-between gap-3">
                    <span class="text-xs text-muted">Blocks login; their content stays.</span>
                    <Button severity="danger" text size="small" label="Delete user" :disabled="busy" @click="askDelete"/>
                </div>
            </template>
        </template>

        <template v-else>
            <p class="text-body">This user is deleted.</p>
            <template v-if="canDelete">
                <Divider/>
                <div class="flex items-center justify-between gap-3">
                    <span class="text-xs text-muted">Erases all their data. Cannot be undone.</span>
                    <Button severity="danger" text size="small" label="Purge" :disabled="busy" @click="askPurge"/>
                </div>
            </template>
        </template>
    </Dialog>
</template>
