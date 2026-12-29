import { api } from './client'
import type { MessageResponse } from './auth'

export type EmailTemplateKind = 'confirmation' | 'password_reset' | 'welcome'

export interface EmailTemplatePayload {
    subject: string
    markdown: string
    html: string
    isDefault: boolean
    builtIn: { subject: string, markdown: string }
}

export interface RegistrationSettingsPayload {
    requestsPerHour: number
    linkTtlHours: number
    unconfirmedTtlHours: number
    emailTemplates: Record<EmailTemplateKind, EmailTemplatePayload>
}

export interface RegistrationNumbers {
    requestsPerHour: number
    linkTtlHours: number
    unconfirmedTtlHours: number
}

const BASE = '/admin/registration-settings'

export function getRegistrationSettings(): Promise<RegistrationSettingsPayload> {
    return api<RegistrationSettingsPayload>(BASE)
}

export function updateRegistrationSettings(numbers: RegistrationNumbers): Promise<RegistrationSettingsPayload> {
    return api<RegistrationSettingsPayload>(BASE, { method: 'PUT', body: JSON.stringify(numbers) })
}

export function updateEmailTemplate(
    kind: EmailTemplateKind,
    template: { subject: string, markdown: string, html: string },
): Promise<RegistrationSettingsPayload> {
    return api<RegistrationSettingsPayload>(`${BASE}/emails/${kind}`, { method: 'PUT', body: JSON.stringify(template) })
}

export function resetEmailTemplate(kind: EmailTemplateKind): Promise<RegistrationSettingsPayload> {
    return api<RegistrationSettingsPayload>(`${BASE}/emails/${kind}`, { method: 'DELETE' })
}

export function sendTestEmail(kind: EmailTemplateKind, email: string): Promise<MessageResponse> {
    return api<MessageResponse>(`${BASE}/emails/${kind}/test`, { method: 'POST', body: JSON.stringify({ email }) })
}
