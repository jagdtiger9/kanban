import { ref } from 'vue'
import { defineStore } from 'pinia'
import * as usersApi from '../api/users'
import type { AdminUserPayload, AdminUserRole, NewUser } from '../api/users'
import { ApiError } from '../api/client'

/** Users list of Settings → Users; every change goes through here so the list stays in sync. */
export const useAdminUsersStore = defineStore('adminUsers', () => {
    const users = ref<AdminUserPayload[]>([])
    const loading = ref(false)
    const error = ref<string | null>(null)

    async function load(): Promise<void> {
        loading.value = true
        error.value = null
        try {
            users.value = await usersApi.listUsers()
        } catch (e) {
            error.value = e instanceof ApiError ? e.message : 'Failed to load users'
        } finally {
            loading.value = false
        }
    }

    function replace(updated: AdminUserPayload): void {
        const index = users.value.findIndex((u) => u.id === updated.id)
        if (index >= 0) users.value[index] = updated
    }

    async function create(user: NewUser): Promise<void> {
        users.value.push(await usersApi.createUser(user))
    }

    async function setRole(id: string, role: AdminUserRole): Promise<void> {
        replace(await usersApi.updateUserRole(id, role))
    }

    async function setNewsMaker(id: string, enabled: boolean): Promise<void> {
        replace(await (enabled ? usersApi.promoteNewsMaker(id) : usersApi.demoteNewsMaker(id)))
    }

    async function confirmAccount(id: string): Promise<void> {
        replace(await usersApi.confirmUser(id))
    }

    async function remove(id: string): Promise<void> {
        replace(await usersApi.deleteUser(id))
    }

    async function purge(id: string): Promise<void> {
        await usersApi.purgeUser(id)
        users.value = users.value.filter((u) => u.id !== id)
    }

    return { users, loading, error, load, create, setRole, setNewsMaker, confirmAccount, remove, purge }
})
