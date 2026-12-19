import { api } from './client'
import type { RealtimeTokenPayload } from './realtime'

export interface UserEventItem {
    id: string
    type: string
    actorId: string | null
    actorName: string | null
    projectId: string | null
    projectName: string | null
    cardId: string | null
    cardTitle: string | null
    role: string | null
    newName: string | null
    occurredOn: string
    seenAt: string | null
}

export interface UserEventPage {
    items: UserEventItem[]
    nextCursor: string | null
}

export interface UnreadCountPayload {
    count: number
}

export interface ListUserEventsParams {
    cursor?: string | null
    limit?: number
    projectId?: string | null
    unseenOnly?: boolean
}

export function listUserEvents(params: ListUserEventsParams = {}): Promise<UserEventPage> {
    const query = new URLSearchParams({ limit: String(params.limit ?? 20) })
    if (params.cursor !== null && params.cursor !== undefined) {
        query.set('cursor', params.cursor)
    }
    if (params.projectId !== null && params.projectId !== undefined) {
        query.set('projectId', params.projectId)
    }
    if (params.unseenOnly === true) {
        query.set('unseenOnly', '1')
    }
    return api<UserEventPage>(`/user-events?${query.toString()}`)
}

export function getUnreadUserEventCount(): Promise<UnreadCountPayload> {
    return api<UnreadCountPayload>('/user-events/unread-count')
}

export function markUserEventsSeen(): Promise<void> {
    return api<void>('/user-events/seen', { method: 'POST' })
}

export function markUserEventSeen(id: string): Promise<void> {
    return api<void>(`/user-events/${id}/seen`, { method: 'POST' })
}

export function getUserRealtimeToken(): Promise<RealtimeTokenPayload> {
    return api<RealtimeTokenPayload>('/realtime/user-token')
}
