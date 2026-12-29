import { renderMarkdown } from './markdown'

/**
 * The html part of a letter. marked percent-encodes `{link}` inside a markdown link,
 * and the server fills placeholders by their literal text, so they are put back.
 */
export function renderEmailHtml(markdown: string): string {
    return renderMarkdown(markdown).replace(/%7B(link|hours)%7D/gi, '{$1}')
}
