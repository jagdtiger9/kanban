<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import Button from 'primevue/button'
import AdminUserCreateDialog from '../components/AdminUserCreateDialog.vue'
import AdminUserRow from '../components/AdminUserRow.vue'
import { useAdminUsersStore } from '../stores/adminUsers'
import { useAuthStore } from '../stores/auth'
import { isGlobalAdmin } from '../utils/roles'

const auth = useAuthStore()
const adminUsers = useAdminUsersStore()

const canCreate = computed(() => isGlobalAdmin(auth.user))
const creating = ref(false)

onMounted(adminUsers.load)
</script>

<template>
    <main class="flex-1 overflow-y-auto p-4 sm:p-6">
        <div class="max-w-3xl">
            <div class="mb-6 flex items-start justify-between gap-3">
                <div>
                    <h1 class="text-xl font-semibold">Users</h1>
                    <p class="mt-1 text-muted">Assign roles, confirm or delete accounts, and manage news makers.</p>
                </div>
                <Button
                    v-if="canCreate"
                    size="small"
                    icon="fa-solid fa-plus"
                    label="Add user"
                    class="shrink-0"
                    @click="creating = true"/>
            </div>

            <p v-if="adminUsers.error"
               class="mb-4 rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-danger-text">
                {{ adminUsers.error }}
            </p>

            <p v-if="adminUsers.loading && adminUsers.users.length === 0" class="text-faint">Loading…</p>
            <ul v-else class="divide-y divide-line overflow-hidden rounded-xl border border-line">
                <AdminUserRow v-for="user in adminUsers.users" :key="user.id" :user="user"/>
            </ul>
        </div>

        <AdminUserCreateDialog v-if="creating" @close="creating = false"/>
    </main>
</template>
