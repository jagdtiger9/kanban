import type { MdEditor as MdEditorV3 } from 'md-editor-v3'
import { suggestWikiTargets } from '../api/wiki'
import type {
    WikiArticleSuggestion,
    WikiBlockSuggestion,
    WikiSuggestion,
} from '../api/wiki'

type MdEditorProps = InstanceType<typeof MdEditorV3>['$props']
export type WikiCompletionSources = NonNullable<MdEditorProps['completions']>
export type WikiCompletionSource = WikiCompletionSources[number]

type WikiCompletionContext = Parameters<WikiCompletionSource>[0]
type WikiCompletionState = WikiCompletionContext['state']
type WikiCompletionResult = NonNullable<Awaited<ReturnType<WikiCompletionSource>>>
type WikiCompletion = WikiCompletionResult['options'][number]

const TRIGGER_PATTERN = /\[\[([^\[\]\|\n]*)$/
const BLOCK_TRIGGER_PATTERN = /^([a-z0-9-]*)#\^([A-Za-z0-9-]*)$/
const SLUG_PATTERN = /^[a-z0-9]+(?:-[a-z0-9]+)*$/
const CLOSING_PATTERN = /^([^\[\]\n]*?\]\])/
const SLUG_MAX_LENGTH = 100
const QUERY_MAX_LENGTH = 100
const DEBOUNCE_MS = 200

type WikiTrigger =
    | { kind: 'articles'; q: string }
    | { kind: 'blocks'; slug: string; q: string; linkPrefix: string }

interface TriggerMatch {
    from: number
    inner: string
    closing: string
}

function delay(ms: number): Promise<void> {
    return new Promise((resolve) => {
        setTimeout(resolve, ms)
    })
}

function matchTrigger(state: WikiCompletionState, pos: number): TriggerMatch | null {
    const line = state.doc.lineAt(pos)
    const before = line.text.slice(0, pos - line.from)
    const match = TRIGGER_PATTERN.exec(before)
    if (match === null) return null
    const after = line.text.slice(pos - line.from)
    const closing = CLOSING_PATTERN.exec(after)
    return {
        from: pos - match[0].length,
        inner: match[1],
        closing: closing === null ? '' : closing[1],
    }
}

function parseTrigger(inner: string, currentSlug: string | null): WikiTrigger | null {
    if (inner.includes('#')) {
        const match = BLOCK_TRIGGER_PATTERN.exec(inner)
        if (match === null) return null
        const slugPart = match[1]
        const q = match[2]
        if (q.length > QUERY_MAX_LENGTH) return null
        if (slugPart.length > SLUG_MAX_LENGTH) return null
        if (slugPart !== '' && !SLUG_PATTERN.test(slugPart)) return null
        const slug = slugPart === '' ? currentSlug : slugPart
        if (slug === null) return null
        return {
            kind: 'blocks',
            slug,
            q,
            linkPrefix: slugPart === '' ? '#^' : `${slugPart}#^`,
        }
    }
    if (inner.length > QUERY_MAX_LENGTH) return null
    return { kind: 'articles', q: inner }
}

function isArticleSuggestion(suggestion: WikiSuggestion): suggestion is WikiArticleSuggestion {
    return 'title' in suggestion
}

function isBlockSuggestion(suggestion: WikiSuggestion): suggestion is WikiBlockSuggestion {
    return 'blockId' in suggestion
}

export function createWikiSuggestionSource(currentSlug: () => string | null): WikiCompletionSource {
    return async (context) => {
        const initial = matchTrigger(context.state, context.pos)
        if (initial === null) return null
        if (parseTrigger(initial.inner, currentSlug()) === null) return null

        await delay(DEBOUNCE_MS)
        if (context.aborted) return null

        const state = context.view?.state ?? context.state
        const pos = state.selection.main.head
        const latest = matchTrigger(state, pos)
        // Completion ranges are mapped from the query start state, so an edit before `[[` invalidates them.
        if (latest === null || latest.from !== initial.from) return null
        const trigger = parseTrigger(latest.inner, currentSlug())
        if (trigger === null) return null

        let suggestions: WikiSuggestion[]
        try {
            suggestions = trigger.kind === 'articles'
                ? await suggestWikiTargets({ q: trigger.q })
                : await suggestWikiTargets({ q: trigger.q, slug: trigger.slug })
        } catch {
            return null
        }
        if (context.aborted) return null

        const link = (target: string): string =>
            initial.closing === '' ? `[[${target}]]` : `[[${target}${initial.closing}`
        const options: WikiCompletion[] = []
        if (trigger.kind === 'articles') {
            for (const suggestion of suggestions.filter(isArticleSuggestion)) {
                options.push({
                    label: suggestion.title,
                    detail: suggestion.slug,
                    type: 'text',
                    apply: link(suggestion.slug),
                })
            }
        } else {
            for (const suggestion of suggestions.filter(isBlockSuggestion)) {
                options.push({
                    label: suggestion.blockId,
                    detail: suggestion.previewText,
                    type: 'text',
                    apply: link(`${trigger.linkPrefix}${suggestion.blockId}`),
                })
            }
        }
        if (options.length === 0) return null

        return {
            from: initial.from,
            to: context.pos + initial.closing.length,
            options,
            filter: false,
        }
    }
}
