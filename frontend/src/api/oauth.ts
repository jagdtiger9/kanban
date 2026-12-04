import { api } from './client'

/** The OAuth query parameters of an authorization request, as the client sent them. */
export type AuthorizationParams = Record<string, string>

export interface AuthorizationRequestInfo {
    clientName: string
    /** Where the answer goes: tells the user who really asks (the name is self-declared). */
    redirectHost: string
    /** The signed-in account, from the server session: who will really be connected. */
    accountId: string
    accountEmail: string
}

export interface OAuthConnection {
    id: string
    clientName: string
    connectedAt: string
    lastUsedAt: string | null
}

export function getAuthorizationRequest(params: AuthorizationParams): Promise<AuthorizationRequestInfo> {
    return api<AuthorizationRequestInfo>(`/oauth/authorize?${new URLSearchParams(params).toString()}`)
}

export type AuthorizationDecision = 'allow' | 'deny'

/** "Allow" or "Deny"; the answer is where to send the browser next. */
export function decideAuthorization(
    params: AuthorizationParams,
    decision: AuthorizationDecision,
    accountId: string,
): Promise<{ redirectTo: string }> {
    return api<{ redirectTo: string }>('/oauth/authorize', {
        method: 'POST',
        body: JSON.stringify({ ...params, decision, account_id: accountId }),
    })
}

export function listOAuthConnections(): Promise<OAuthConnection[]> {
    return api<OAuthConnection[]>('/oauth/connections')
}

export function revokeOAuthConnection(id: string): Promise<void> {
    return api<void>(`/oauth/connections/${encodeURIComponent(id)}`, { method: 'DELETE' })
}
