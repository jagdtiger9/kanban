<script setup lang="ts">
import { computed, ref } from 'vue'
import Button from 'primevue/button'
import type { AdminUserPayload } from '../api/users'
import { useAuthStore } from '../stores/auth'
import AdminUserEditDialog from './AdminUserEditDialog.vue'

const props = defineProps<{ user: AdminUserPayload }>()

const auth = useAuthStore()
const editing = ref(false)

const isSelf = computed(() => props.user.id === auth.user?.id)

const roleBadge = computed<{ label: string; class: string } | null>(() => {
    switch (props.user.role) {
        case 'ROLE_GLOBAL_ADMIN':
            return { label: 'global admin', class: 'bg-brand/15 text-brand-text' }
        case 'ROLE_ADMIN':
            return { label: 'admin', class: 'bg-brand/10 text-brand-text' }
        case 'ROLE_MODERATOR':
            return { label: 'moderator', class: 'bg-active text-muted' }
        default:
            return null
    }
})
</script>

<template>
    <li class="flex items-center gap-3 px-3 py-2.5 transition-colors hover:bg-raised/50 sm:px-4">
        <div class="min-w-0 flex-1">
            <p class="truncate text-strong">
                {{ user.displayName }}
                <span v-if="isSelf" class="text-xs text-faint">(you)</span>
            </p>
            <p class="truncate text-xs text-muted">{{ user.email }}</p>
            <div class="mt-1 flex flex-wrap gap-1.5 text-[10px] font-medium">
                <span v-if="roleBadge" class="rounded-full px-1.5 py-0.5" :class="roleBadge.class">{{ roleBadge.label }}</span>
                <span v-if="user.isNewsMaker" class="rounded-full bg-active px-1.5 py-0.5 text-muted">news maker</span>
                <span v-if="user.confirmed" class="rounded-full bg-active px-1.5 py-0.5 text-muted">confirmed</span>
                <span v-else class="rounded-full bg-warn/15 px-1.5 py-0.5 text-warn-text">unconfirmed</span>
                <span v-if="user.deletedAt !== null" class="rounded-full bg-danger/15 px-1.5 py-0.5 text-danger-text">deleted</span>
            </div>
        </div>
        <Button
            v-if="!isSelf"
            severity="secondary"
            text
            rounded
            size="small"
            icon="fa-solid fa-pen"
            aria-label="Edit user"
            title="Edit user"
            @click="editing = true"/>

        <AdminUserEditDialog v-if="editing" :user="user" @close="editing = false"/>
    </li>
</template>
