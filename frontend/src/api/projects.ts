import { api } from './client'

export type MemberRole = 'admin' | 'member'

export type ProjectTemplateId = 'kanban' | 'todo-stickers' | 'recurrent'

export interface ProjectPayload {
    id: string
    name: string
    archived: boolean
    createdAt: string
    timezone: string | null
    role?: MemberRole
    memberCount?: number
    isFavourite?: boolean
    info?: string
}

export interface MemberPayload {
    userId: string
    role: MemberRole
    email: string
    displayName: string
    avatarVersion: string | null
    avatarColor: string | null
    joinedAt: string
    lastSeenAt: string | null
}

export interface ProjectDetail {
    project: ProjectPayload & { info: string }
    boardId: string
    members: MemberPayload[]
}

export interface MemberChangePayload {
    userId: string
    role: MemberRole
    joinedAt: string
}

export function listProjects(): Promise<ProjectPayload[]> {
    return api<ProjectPayload[]>('/projects')
}

export function createProject(name: string, template?: ProjectTemplateId): Promise<ProjectPayload> {
    return api<ProjectPayload>('/projects', {
        method: 'POST',
        body: JSON.stringify({ name, template }),
    })
}

export function getProject(id: string): Promise<ProjectDetail> {
    return api<ProjectDetail>(`/projects/${id}`)
}

export function renameProject(id: string, name: string): Promise<ProjectPayload> {
    return api<ProjectPayload>(`/projects/${id}`, {
        method: 'PUT',
        body: JSON.stringify({ name }),
    })
}

export function updateProjectInfo(id: string, info: string): Promise<ProjectPayload> {
    return api<ProjectPayload>(`/projects/${id}/info`, {
        method: 'PUT',
        body: JSON.stringify({ info }),
    })
}

export function setProjectTimezone(id: string, timezone: string | null): Promise<ProjectPayload> {
    return api<ProjectPayload>(`/projects/${id}/timezone`, {
        method: 'PUT',
        body: JSON.stringify({ timezone }),
    })
}

export function archiveProject(id: string): Promise<ProjectPayload> {
    return api<ProjectPayload>(`/projects/${id}/archive`, { method: 'POST' })
}

export function restoreProject(id: string): Promise<ProjectPayload> {
    return api<ProjectPayload>(`/projects/${id}/restore`, { method: 'POST' })
}

export function setProjectFavourite(id: string, isFavourite: boolean): Promise<void> {
    return api<void>(`/projects/${id}/favourite`, {
        method: 'PUT',
        body: JSON.stringify({ isFavourite }),
    })
}

export function deleteProject(id: string): Promise<void> {
    return api<void>(`/projects/${id}`, { method: 'DELETE' })
}

export function addMember(projectId: string, userId: string, role: MemberRole): Promise<MemberChangePayload> {
    return api<MemberChangePayload>(`/projects/${projectId}/members`, {
        method: 'POST',
        body: JSON.stringify({ userId, role }),
    })
}

export function changeMemberRole(
    projectId: string,
    userId: string,
    role: MemberRole,
): Promise<MemberChangePayload> {
    return api<MemberChangePayload>(`/projects/${projectId}/members/${userId}`, {
        method: 'PUT',
        body: JSON.stringify({ role }),
    })
}

export function removeMember(projectId: string, userId: string): Promise<void> {
    return api<void>(`/projects/${projectId}/members/${userId}`, { method: 'DELETE' })
}

export function touchProjectPresence(projectId: string): Promise<void> {
    return api<void>(`/projects/${projectId}/presence/heartbeat`, { method: 'POST' })
}

/** Record presence while the page is closing: fetch may be cancelled, a beacon is not. */
export function touchProjectPresenceOnUnload(projectId: string): void {
    navigator.sendBeacon(`/api/projects/${encodeURIComponent(projectId)}/presence/heartbeat`)
}
