import { Marked, Renderer, type Token, type TokenizerAndRendererExtension, type Tokens } from 'marked'
import DOMPurify from 'dompurify'

const BLOCK_ID = '[A-Za-z0-9-]{3,32}'
const BLOCK_ID_PATTERN = new RegExp(`^${BLOCK_ID}$`)
const TRAILING_BLOCK_ID = new RegExp(`(?:^|\\s)\\^(${BLOCK_ID})\\s*$`)
const SLUG_PATTERN = /^[a-z0-9]+(?:-[a-z0-9]+)*$/
const SLUG_MAX_LENGTH = 100

interface WikiLinkData {
    key: string
    href: string
    label: string
}

interface WikiLinkToken extends Tokens.Generic {
    type: 'wikiLink'
    key: string
    href: string
    label: string
}

interface BlockIdCarrier {
    wikiBlockId?: string
}

let activeResolvedTargets: Record<string, boolean> | undefined

function isSlug(value: string): boolean {
    return value.length <= SLUG_MAX_LENGTH && SLUG_PATTERN.test(value)
}

function isBlockId(value: string): boolean {
    return BLOCK_ID_PATTERN.test(value)
}

function articleLink(slug: string, blockId: string | null, alias: string): WikiLinkData {
    const key = blockId === null ? slug : `${slug}#${blockId}`
    return {
        key,
        href: blockId === null ? `/wiki/${slug}` : `/wiki/${slug}#${blockId}`,
        label: alias === '' ? key : alias,
    }
}

function samePageLink(blockId: string, alias: string): WikiLinkData {
    const key = `#${blockId}`
    return { key, href: key, label: alias === '' ? key : alias }
}

function parseWikiLink(inner: string): WikiLinkData | null {
    const pipeIndex = inner.indexOf('|')
    const target = (pipeIndex === -1 ? inner : inner.slice(0, pipeIndex)).trim()
    const alias = (pipeIndex === -1 ? '' : inner.slice(pipeIndex + 1)).trim()
    if (target === '') {
        return null
    }
    if (target.startsWith('#^')) {
        const blockId = target.slice(2)
        return isBlockId(blockId) ? samePageLink(blockId, alias) : null
    }
    const hashIndex = target.indexOf('#')
    if (hashIndex === -1) {
        return isSlug(target) ? articleLink(target, null, alias) : null
    }
    const slug = target.slice(0, hashIndex)
    const fragment = target.slice(hashIndex + 1)
    if (!isSlug(slug) || !fragment.startsWith('^')) {
        return null
    }
    const blockId = fragment.slice(1)
    return isBlockId(blockId) ? articleLink(slug, blockId, alias) : null
}

function escapeHtml(value: string): string {
    return value
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#39;')
}

function renderWikiLink(token: WikiLinkToken): string {
    const missing = activeResolvedTargets !== undefined && activeResolvedTargets[token.key] === false
    const className = missing ? 'wiki-link wiki-link--missing' : 'wiki-link'
    return `<a href="${escapeHtml(token.href)}" data-wiki-link class="${className}">${escapeHtml(token.label)}</a>`
}

const wikiLinkExtension: TokenizerAndRendererExtension = {
    name: 'wikiLink',
    level: 'inline',
    start(src: string) {
        const index = src.indexOf('[[')
        return index === -1 ? undefined : index
    },
    tokenizer(src: string) {
        const match = /^\[\[([^\[\]\n]*)\]\]/.exec(src)
        if (match === null) {
            return undefined
        }
        const link = parseWikiLink(match[1])
        if (link === null) {
            return undefined
        }
        const token: WikiLinkToken = {
            type: 'wikiLink',
            raw: match[0],
            key: link.key,
            href: link.href,
            label: link.label,
        }
        return token
    },
    renderer(token: Tokens.Generic) {
        return renderWikiLink(token as WikiLinkToken)
    },
}

function trailingInlineTokens(tokens: Token[]): Token[] | null {
    for (let i = tokens.length - 1; i >= 0; i--) {
        const token = tokens[i]
        if (token.type === 'space') {
            continue
        }
        if (token.type === 'paragraph' || token.type === 'heading') {
            return (token as Tokens.Paragraph | Tokens.Heading).tokens
        }
        if (token.type === 'text') {
            return token.tokens ?? [token]
        }
        if (token.type === 'list') {
            const lastItem = (token as Tokens.List).items.at(-1)
            return lastItem === undefined ? null : trailingInlineTokens(lastItem.tokens)
        }
        if (token.type === 'blockquote') {
            return trailingInlineTokens((token as Tokens.Blockquote).tokens)
        }
        return null
    }
    return null
}

function assignBlockId(owner: Token, inlineTokens: Token[]): void {
    const last = inlineTokens.at(-1)
    if (last === undefined || last.type !== 'text' || last.tokens !== undefined) {
        return
    }
    const match = TRAILING_BLOCK_ID.exec(last.text)
    if (match === null) {
        return
    }
    ;(owner as Token & BlockIdCarrier).wikiBlockId = match[1]
    const stripped = last.text.slice(0, match.index)
    last.text = stripped
    last.raw = stripped
    if (stripped === '') {
        inlineTokens.pop()
    }
}

function assignBlockIds(tokens: Token[]): void {
    for (const token of tokens) {
        if (token.type === 'paragraph') {
            const paragraph = token as Tokens.Paragraph
            assignBlockId(paragraph, paragraph.tokens)
        } else if (token.type === 'blockquote') {
            const blockquote = token as Tokens.Blockquote
            const inline = trailingInlineTokens(blockquote.tokens)
            if (inline !== null) {
                assignBlockId(blockquote, inline)
            }
            assignBlockIds(blockquote.tokens)
        } else if (token.type === 'list') {
            for (const item of (token as Tokens.List).items) {
                const inline = trailingInlineTokens(item.tokens)
                if (inline !== null) {
                    assignBlockId(item, inline)
                }
                assignBlockIds(item.tokens)
            }
        } else if (token.type === 'list_item') {
            const item = token as Tokens.ListItem
            const inline = trailingInlineTokens(item.tokens)
            if (inline !== null) {
                assignBlockId(item, inline)
            }
            assignBlockIds(item.tokens)
        }
    }
}

function blockIdOf(token: Token): string | undefined {
    return (token as Token & BlockIdCarrier).wikiBlockId
}

function withId(html: string, tag: string, blockId: string | undefined): string {
    if (blockId === undefined) {
        return html
    }
    return html.replace(`<${tag}>`, `<${tag} id="${escapeHtml(blockId)}">`)
}

const wikiMarked = new Marked({ breaks: true })
wikiMarked.use({
    extensions: [wikiLinkExtension],
    hooks: {
        processAllTokens(tokens) {
            assignBlockIds(tokens)
            return tokens
        },
    },
    renderer: {
        paragraph(token: Tokens.Paragraph) {
            const html = Renderer.prototype.paragraph.call(this, token)
            return withId(html, 'p', blockIdOf(token))
        },
        listitem(token: Tokens.ListItem) {
            const html = Renderer.prototype.listitem.call(this, token)
            return withId(html, 'li', blockIdOf(token))
        },
        blockquote(token: Tokens.Blockquote) {
            const html = Renderer.prototype.blockquote.call(this, token)
            return withId(html, 'blockquote', blockIdOf(token))
        },
    },
})

export function renderWikiMarkdown(markdown: string, resolvedTargets?: Record<string, boolean>): string {
    activeResolvedTargets = resolvedTargets
    try {
        const html = wikiMarked.parse(markdown, { async: false })
        return DOMPurify.sanitize(html, { ADD_ATTR: ['data-wiki-link'] })
    } finally {
        activeResolvedTargets = undefined
    }
}
