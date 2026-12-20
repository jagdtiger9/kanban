<script setup lang="ts">
import UserAvatar from './UserAvatar.vue'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()
</script>

<template>
    <RouterLink :to="{ name: 'myCards' }" class="cursor-pointer" title="My cards" aria-label="My cards">
        <UserAvatar
            :user-id="auth.user?.id ?? ''"
            :name="auth.user?.displayName ?? null"
            :avatar-version="auth.user?.avatarVersion ?? null"
            :color="auth.user?.avatarColor ?? null" size="md"/>
    </RouterLink>
</template>
