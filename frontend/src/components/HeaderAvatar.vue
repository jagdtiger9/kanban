<script setup lang="ts">
import UserAvatar from './UserAvatar.vue'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()
const emit = defineEmits<{ open: [] }>()
</script>

<template>
    <button type="button" class="cursor-pointer" title="Settings" aria-label="Settings" @click="emit('open')">
        <UserAvatar
            :user-id="auth.user?.id ?? ''"
            :name="auth.user?.displayName ?? null"
            :avatar-version="auth.user?.avatarVersion ?? null"
            :color="auth.user?.avatarColor ?? null" size="md"/>
    </button>
</template>
