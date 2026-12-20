import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import * as authApi from '../api/auth'
import * as usersApi from '../api/users'
import type { MessageResponse, UserPayload, UserPreferences } from '../api/auth'

export const useAuthStore = defineStore('auth', () => {
    const user = ref<UserPayload | null>(null)
    const initialized = ref(false)

    const isAuth = computed(() => user.value !== null)

    async function fetchMe(): Promise<void> {
        try {
            user.value = (await authApi.me()).user
        } catch {
            user.value = null
        } finally {
            initialized.value = true
        }
    }

    async function login(email: string, password: string, rememberMe: boolean): Promise<void> {
        const response = await authApi.login(email, password, rememberMe)
        user.value = response.user
        initialized.value = true
    }

    async function register(
        email: string,
        password: string,
        passwordConfirmation: string,
        displayName: string,
    ): Promise<MessageResponse> {
        return authApi.register(email, password, passwordConfirmation, displayName)
    }

    async function changePassword(
        currentPassword: string,
        newPassword: string,
        newPasswordConfirmation: string,
    ): Promise<MessageResponse> {
        return authApi.changePassword(currentPassword, newPassword, newPasswordConfirmation)
    }

    async function updateAvatar(file: File): Promise<void> {
        const { avatarVersion } = await usersApi.uploadAvatar(file)
        if (user.value !== null) {
            user.value = { ...user.value, avatarVersion }
        }
    }

    async function removeAvatar(): Promise<void> {
        await usersApi.removeAvatar()
        if (user.value !== null) {
            user.value = { ...user.value, avatarVersion: null }
        }
    }

    async function updateColor(color: string | null): Promise<void> {
        const { avatarColor } = await usersApi.updateAvatarColor(color)
        if (user.value !== null) {
            user.value = { ...user.value, avatarColor }
        }
    }

    async function updateDisplayName(name: string): Promise<void> {
        const { displayName } = await usersApi.updateDisplayName(name)
        if (user.value !== null) {
            user.value = { ...user.value, displayName }
        }
    }

    async function updateNotificationSettings(settings: usersApi.NotificationSettings): Promise<void> {
        const saved = await usersApi.updateNotificationSettings(settings)
        if (user.value !== null) {
            user.value = { ...user.value, ...saved }
        }
    }

    async function updatePreferences(preferences: UserPreferences): Promise<void> {
        const saved = await usersApi.updatePreferences(preferences)
        if (user.value !== null) {
            user.value = { ...user.value, preferences: saved }
        }
    }

    async function logout(): Promise<void> {
        await authApi.logout()
        user.value = null
    }

    return {
        user,
        initialized,
        isAuth,
        fetchMe,
        login,
        register,
        changePassword,
        updateAvatar,
        removeAvatar,
        updateColor,
        updateDisplayName,
        updateNotificationSettings,
        updatePreferences,
        logout,
    }
})
