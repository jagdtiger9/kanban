import { api, upload } from './client'

export interface ChatReplyPayload {
    id: string
    deleted: boolean
    authorName: string | null
    excerpt: string
}

export interface ChatFilePayload {
    name: string
    mimeType: string
    sizeBytes: number
    isImage: boolean
}

export interface ChatMessagePayload {
    id: string
    projectId: string
    authorId: string | null
    authorName: string | null
    authorAvatarVersion: string | null
    authorAvatarColor: string | null
    body: string
    replyTo: ChatReplyPayload | null
    file: ChatFilePayload | null
    createdAt: string
    editedAt: string | null
}

export interface ChatPagePayload {
    messages: ChatMessagePayload[]
    hasOlder: boolean
    hasNewer: boolean
    firstUnreadId: string | null
    isAdmin: boolean
}

export interface ChatBoardSettingsPayload {
    retentionDays: number
    maxRetentionDays: number
}

export interface ChatSettingsPayload {
    maxRetentionDays: number
    maxFileMegabytes: number
}

export interface ChatPageRequest {
    before?: string
    after?: string
    limit?: number
    fromFirstUnread?: boolean
}

export const CHAT_MAX_BODY_LENGTH = 4096

export function getChatMessages(projectId: string, request: ChatPageRequest = {}): Promise<ChatPagePayload> {
    const params = new URLSearchParams()
    if (request.before !== undefined) params.set('before', request.before)
    if (request.after !== undefined) params.set('after', request.after)
    if (request.limit !== undefined) params.set('limit', String(request.limit))
    if (request.fromFirstUnread === false) params.set('fromFirstUnread', '0')
    const query = params.toString()

    return api<ChatPagePayload>(`/projects/${projectId}/chat/messages${query === '' ? '' : `?${query}`}`)
}

export function postChatMessage(
    projectId: string,
    body: string,
    replyToId: string | null,
    file: File | null,
): Promise<ChatMessagePayload> {
    const path = `/projects/${projectId}/chat/messages`
    if (file === null) {
        return api<ChatMessagePayload>(path, { method: 'POST', body: JSON.stringify({ body, replyToId }) })
    }
    const form = new FormData()
    form.append('body', body)
    if (replyToId !== null) form.append('replyToId', replyToId)
    form.append('file', file)

    return upload<ChatMessagePayload>(path, form)
}

export function editChatMessage(messageId: string, body: string): Promise<ChatMessagePayload> {
    return api<ChatMessagePayload>(`/chat/messages/${messageId}`, { method: 'PUT', body: JSON.stringify({ body }) })
}

export function deleteChatMessage(messageId: string): Promise<void> {
    return api<void>(`/chat/messages/${messageId}`, { method: 'DELETE' })
}

export function markChatRead(projectId: string): Promise<void> {
    return api<void>(`/projects/${projectId}/chat/read`, { method: 'POST', body: '{}' })
}

export function getChatUnread(projectId: string): Promise<{ unread: number }> {
    return api<{ unread: number }>(`/projects/${projectId}/chat/unread`)
}

export function chatFileUrl(messageId: string): string {
    return `/api/chat/messages/${messageId}/file`
}

export function getChatBoardSettings(projectId: string): Promise<ChatBoardSettingsPayload> {
    return api<ChatBoardSettingsPayload>(`/projects/${projectId}/chat/settings`)
}

export function updateChatBoardSettings(projectId: string, retentionDays: number): Promise<ChatBoardSettingsPayload> {
    return api<ChatBoardSettingsPayload>(`/projects/${projectId}/chat/settings`, {
        method: 'PUT',
        body: JSON.stringify({ retentionDays }),
    })
}

export function getChatSettings(): Promise<ChatSettingsPayload> {
    return api<ChatSettingsPayload>('/admin/chat-settings')
}

export function updateChatSettings(settings: ChatSettingsPayload): Promise<ChatSettingsPayload> {
    return api<ChatSettingsPayload>('/admin/chat-settings', { method: 'PUT', body: JSON.stringify(settings) })
}
