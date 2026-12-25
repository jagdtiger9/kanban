import { api } from './client'

export interface WikiArticleSummary {
    slug: string
    title: string
    updatedAt: string
}

export interface WikiBacklink {
    slug: string
    title: string
}

export interface WikiArticlePayload {
    slug: string
    title: string
    content: string
    contentHash: string
    createdAt: string
    updatedAt: string
    backlinks: WikiBacklink[]
    resolvedTargets: Record<string, boolean>
}

export interface WikiArticleSuggestion {
    slug: string
    title: string
}

export interface WikiBlockSuggestion {
    blockId: string
    previewText: string
}

export type WikiSuggestion = WikiArticleSuggestion | WikiBlockSuggestion

export interface WikiSlugPayload {
    slug: string
}

export interface SaveWikiArticleInput {
    title: string
    content: string
    expectedHash: string
}

export interface SuggestWikiTargetsParams {
    q?: string
    slug?: string
}

export function listWikiArticles(q = ''): Promise<WikiArticleSummary[]> {
    const query = q === '' ? '' : `?q=${encodeURIComponent(q)}`
    return api<WikiArticleSummary[]>(`/wiki/articles${query}`)
}

export function getWikiArticle(slug: string): Promise<WikiArticlePayload> {
    return api<WikiArticlePayload>(`/wiki/articles/${encodeURIComponent(slug)}`)
}

export function saveWikiArticle(slug: string, input: SaveWikiArticleInput): Promise<WikiArticlePayload> {
    return api<WikiArticlePayload>(`/wiki/articles/${encodeURIComponent(slug)}`, {
        method: 'PUT',
        body: JSON.stringify(input),
    })
}

export function slugifyWikiTitle(title: string): Promise<WikiSlugPayload> {
    const query = new URLSearchParams({ title })
    return api<WikiSlugPayload>(`/wiki/slugify?${query.toString()}`)
}

export function suggestWikiTargets(params: SuggestWikiTargetsParams = {}): Promise<WikiSuggestion[]> {
    const query = new URLSearchParams()
    if (params.q !== undefined && params.q !== '') {
        query.set('q', params.q)
    }
    if (params.slug !== undefined && params.slug !== '') {
        query.set('slug', params.slug)
    }
    const suffix = query.toString()
    return api<WikiSuggestion[]>(`/wiki/suggest${suffix === '' ? '' : `?${suffix}`}`)
}
