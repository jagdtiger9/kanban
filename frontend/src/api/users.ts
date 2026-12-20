import { api, upload } from './client'
import type { DndMode, UserPreferences } from './auth'

export interface UserSuggestion {
    id: string
    email: string
    displayName: string
    avatarVersion: string | null
    avatarColor: string | null
}

export function searchUsers(term: string): Promise<UserSuggestion[]> {
    return api<UserSuggestion[]>(`/users/search?term=${encodeURIComponent(term)}`)
}

export type AdminUserRole = 'ROLE_USER' | 'ROLE_MODERATOR' | 'ROLE_ADMIN' | 'ROLE_GLOBAL_ADMIN'

export interface AdminUserPayload {
    id: string
    email: string
    displayName: string
    role: AdminUserRole
    isNewsMaker: boolean
    confirmed: boolean
    createdAt: string
    deletedAt: string | null
    avatarVersion: string | null
    avatarColor: string | null
}

export function updateUserRole(id: string, role: AdminUserRole): Promise<AdminUserPayload> {
    return api<AdminUserPayload>(`/users/${id}/role`, {
        method: 'PUT',
        body: JSON.stringify({ role }),
    })
}

export interface NewUser {
    displayName: string
    email: string
    password: string
}

export function createUser(user: NewUser): Promise<AdminUserPayload> {
    return api<AdminUserPayload>('/users', {
        method: 'POST',
        body: JSON.stringify(user),
    })
}

export function listUsers(): Promise<AdminUserPayload[]> {
    return api<AdminUserPayload[]>('/users')
}

export function deleteUser(id: string): Promise<AdminUserPayload> {
    return api<AdminUserPayload>(`/users/${id}`, { method: 'DELETE' })
}

export function purgeUser(id: string): Promise<void> {
    return api<void>(`/users/${id}/purge`, { method: 'POST' })
}

export function confirmUser(id: string): Promise<AdminUserPayload> {
    return api<AdminUserPayload>(`/users/${id}/confirm`, { method: 'POST' })
}

export function promoteNewsMaker(id: string): Promise<AdminUserPayload> {
    return api<AdminUserPayload>(`/users/${id}/news-maker`, { method: 'POST' })
}

export function demoteNewsMaker(id: string): Promise<AdminUserPayload> {
    return api<AdminUserPayload>(`/users/${id}/news-maker`, { method: 'DELETE' })
}

export interface AvatarPayload {
    avatarVersion: string | null
}

export function uploadAvatar(file: File): Promise<AvatarPayload> {
    const form = new FormData()
    form.append('file', file)
    return upload<AvatarPayload>('/users/me/avatar', form)
}

export function removeAvatar(): Promise<void> {
    return api<void>('/users/me/avatar', { method: 'DELETE' })
}

export interface AvatarColorPayload {
    avatarColor: string | null
}

export function updateAvatarColor(color: string | null): Promise<AvatarColorPayload> {
    return api<AvatarColorPayload>('/users/me/color', {
        method: 'PUT',
        body: JSON.stringify({ color }),
    })
}

export interface DisplayNamePayload {
    displayName: string
}

export function updateDisplayName(displayName: string): Promise<DisplayNamePayload> {
    return api<DisplayNamePayload>('/users/me/display-name', {
        method: 'PUT',
        body: JSON.stringify({ displayName }),
    })
}

export function updatePreferences(preferences: UserPreferences): Promise<UserPreferences> {
    return api<UserPreferences>('/users/me/preferences', {
        method: 'PUT',
        body: JSON.stringify(preferences),
    })
}

export interface NotificationSettings {
    timezone: string | null
    dndMode: DndMode
    dndFrom: string | null
    dndTo: string | null
}

export function updateNotificationSettings(settings: NotificationSettings): Promise<NotificationSettings> {
    return api<NotificationSettings>('/users/me/notification-settings', {
        method: 'PUT',
        body: JSON.stringify(settings),
    })
}

export interface TelegramLinkPayload {
    link: string | null
    expiresAt: string | null
}

export function createTelegramLink(): Promise<TelegramLinkPayload> {
    return api<TelegramLinkPayload>('/users/me/telegram/link-token', { method: 'POST' })
}

export function avatarUrl(userId: string, avatarVersion: string | null): string | null {
    if (avatarVersion === null) {
        return null
    }

    return `/api/users/${userId}/avatar?v=${encodeURIComponent(avatarVersion)}`
}
