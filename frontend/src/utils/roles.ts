import type { UserPayload } from '../api/auth'

export function isGlobalAdmin(user: UserPayload | null): boolean {
    return user?.roles.includes('ROLE_GLOBAL_ADMIN') ?? false
}

export function isNewsMaker(user: UserPayload | null): boolean {
    return user?.roles.includes('ROLE_NEWS_MAKER') ?? false
}

export function isAdmin(user: UserPayload | null): boolean {
    return user?.roles.includes('ROLE_ADMIN') ?? false
}

export function isModerator(user: UserPayload | null): boolean {
    return user?.roles.includes('ROLE_MODERATOR') ?? false
}

export function isAdminTier(user: UserPayload | null): boolean {
    return isGlobalAdmin(user) || isAdmin(user)
}

export function canPostNews(user: UserPayload | null): boolean {
    return isGlobalAdmin(user) || isNewsMaker(user)
}

export function canEditWiki(user: UserPayload | null): boolean {
    return isGlobalAdmin(user) || isNewsMaker(user)
}
