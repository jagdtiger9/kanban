import { useLoader } from '../composables/useLoader'
import { api } from './client'

export type DndMode = 'off' | 'window' | 'always_on'

export interface UserPayload {
    id: string
    email: string
    displayName: string
    roles: string[]
    avatarVersion: string | null
    avatarColor: string | null
    timezone: string | null
    dndMode: DndMode
    dndFrom: string | null
    dndTo: string | null
    preferences: UserPreferences
}

export interface UserPreferences {
    /** Keep the notifications drawer open after following a notification. */
    notificationsKeepOpen: boolean
}

export interface AuthResponse {
    user: UserPayload
    isAuth: boolean
}

export interface MessageResponse {
    message: string
}

export function login(email: string, password: string, rememberMe: boolean): Promise<AuthResponse> {
    return api<AuthResponse>('/auth/login', {
        method: 'POST',
        body: JSON.stringify({ email, password, remember_me: rememberMe }),
    })
}

export interface AuthConfig {
    recaptchaSiteKey: string
}

export function authConfig(): Promise<AuthConfig> {
    return api<AuthConfig>('/auth/config')
}

export function register(email: string, password: string, captchaToken: string): Promise<MessageResponse> {
    return api<MessageResponse>('/auth/register', {
        method: 'POST',
        body: JSON.stringify({ email, password, captchaToken }),
    })
}

export function resendConfirmation(email: string, captchaToken: string): Promise<MessageResponse> {
    return api<MessageResponse>('/auth/resend-confirmation', {
        method: 'POST',
        body: JSON.stringify({ email, captchaToken }),
    })
}

export function forgotPassword(email: string, captchaToken: string): Promise<MessageResponse> {
    return api<MessageResponse>('/auth/forgot-password', {
        method: 'POST',
        body: JSON.stringify({ email, captchaToken }),
    })
}

export function resetPassword(token: string, password: string): Promise<MessageResponse> {
    return api<MessageResponse>('/auth/reset-password', {
        method: 'POST',
        body: JSON.stringify({ token, password }),
    })
}

export function confirmEmail(token: string): Promise<MessageResponse> {
    return api<MessageResponse>('/auth/confirm', {
        method: 'POST',
        body: JSON.stringify({ token }),
    })
}

export function changePassword(
    currentPassword: string,
    newPassword: string,
    newPasswordConfirmation: string,
): Promise<MessageResponse> {
    return api<MessageResponse>('/auth/password', {
        method: 'POST',
        body: JSON.stringify({ currentPassword, newPassword, newPasswordConfirmation }),
    })
}

export function me(): Promise<AuthResponse> {
    return api<AuthResponse>('/auth/me')
}

// The backend answers logout with a 302 to the site root; don't let fetch follow
// it (cross-origin in dev) — the session cookie is cleared server-side either way.
export async function logout(): Promise<void> {
    const { fetchStart, fetchStop } = useLoader()
    fetchStart()
    try {
        await fetch('/api/auth/logout', {
            method: 'POST',
            credentials: 'same-origin',
            redirect: 'manual',
        })
    } finally {
        fetchStop()
    }
}
