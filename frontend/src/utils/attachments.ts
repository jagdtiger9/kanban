export const TEXT_PREVIEW_BYTES = 256 * 1024
export const MAX_AVATAR_BYTES = 5 * 1024 * 1024
export const MAX_COMMENT_FILES = 5
export const MAX_COMMENT_BYTES = 50 * 1024 * 1024

const MEDIA_MIME_TYPES = [
    'image/jpeg',
    'image/png',
    'image/webp',
    'image/gif',
    'image/avif',
    'application/pdf',
    'application/msword',
    'application/vnd.ms-excel',
    'application/vnd.ms-powerpoint',
    'text/plain',
    'text/csv',
    'text/markdown',
    'text/calendar',
    'text/vcard',
    'text/x-vcard',
    'application/json',
    'image/svg+xml',
    'image/vnd.adobe.photoshop',
    'image/vnd.microsoft.icon',
    'text/rtf',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'application/vnd.oasis.opendocument.text',
    'application/vnd.oasis.opendocument.spreadsheet',
    'application/vnd.oasis.opendocument.presentation',
    'audio/mpeg',
    'audio/x-wav',
    'audio/ogg',
    'audio/x-hx-aac-adts',
    'audio/flac',
    'video/mp4',
    'video/x-msvideo',
    'video/x-matroska',
    'video/quicktime',
    'video/x-ms-asf',
    'video/webm',
    'application/zip',
    'application/x-7z-compressed',
    'application/x-tar',
    'application/gzip',
]

// Extension tokens keep the picker usable when the OS reports no MIME type for a file.
const MEDIA_EXTENSIONS = [
    '.jpg',
    '.jpeg',
    '.png',
    '.webp',
    '.gif',
    '.avif',
    '.svg',
    '.psd',
    '.ico',
    '.pdf',
    '.doc',
    '.xls',
    '.ppt',
    '.txt',
    '.csv',
    '.md',
    '.ics',
    '.vcf',
    '.json',
    '.rtf',
    '.docx',
    '.xlsx',
    '.pptx',
    '.odt',
    '.ods',
    '.odp',
    '.mp3',
    '.wav',
    '.ogg',
    '.aac',
    '.flac',
    '.mp4',
    '.avi',
    '.mkv',
    '.mov',
    '.wmv',
    '.webm',
    '.zip',
    '.7z',
    '.tar',
    '.gz',
]

export const MEDIA_ACCEPT = [...MEDIA_MIME_TYPES, ...MEDIA_EXTENSIONS].join(',')
export const AVATAR_ACCEPT = 'image/jpeg,image/png,image/webp,image/gif,image/avif'

// Thumbnailable raster types only; SVG, PSD and ICO have no server thumbnail and show a file badge.
const IMAGE_MIME_TYPES = new Set(['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'])
const TEXT_MIME_TYPES = new Set([
    'text/plain',
    'text/csv',
    'text/markdown',
    'text/calendar',
    'text/vcard',
    'text/x-vcard',
    'application/json',
])

/** Same quality the server uses for its WebP thumbnails (MediaPolicy::WEBP_QUALITY). */
export const WEBP_QUALITY = 0.82

function timestampName(): string {
    const now = new Date()
    const pad = (n: number): string => String(n).padStart(2, '0')
    return `screenshot-${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}-${pad(now.getHours())}${pad(now.getMinutes())}${pad(now.getSeconds())}`
}

/**
 * Re-encodes a pasted image (usually a large PNG screenshot) to WebP. GIFs keep their
 * animation and are returned as is; so is the original when the browser cannot encode
 * WebP (older Safari silently falls back to PNG).
 */
export async function pastedImageToWebp(image: Blob): Promise<File> {
    const original = new File([image], `${timestampName()}.${image.type.split('/')[1] ?? 'png'}`, { type: image.type })
    if (image.type === 'image/gif' || image.type === 'image/webp') return original

    try {
        const bitmap = await createImageBitmap(image)
        const canvas = document.createElement('canvas')
        canvas.width = bitmap.width
        canvas.height = bitmap.height
        const ctx = canvas.getContext('2d')
        if (ctx === null) return original
        ctx.drawImage(bitmap, 0, 0)
        bitmap.close()

        const webp = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/webp', WEBP_QUALITY))
        if (webp === null || webp.type !== 'image/webp') return original

        return new File([webp], `${timestampName()}.webp`, { type: 'image/webp' })
    } catch {
        return original
    }
}

export const CHAT_IMAGE_MAX_SIDE = 1280

/**
 * Chat images: WebP at WEBP_QUALITY, longest side down to maxSide (never upscaled). GIFs
 * keep their animation, and the original stays when the browser cannot encode WebP.
 */
export async function imageToWebp(image: File, maxSide: number = CHAT_IMAGE_MAX_SIDE): Promise<File> {
    if (image.type === 'image/gif') return image

    try {
        const bitmap = await createImageBitmap(image)
        const scale = Math.min(1, maxSide / Math.max(bitmap.width, bitmap.height))
        const canvas = document.createElement('canvas')
        canvas.width = Math.round(bitmap.width * scale)
        canvas.height = Math.round(bitmap.height * scale)
        const ctx = canvas.getContext('2d')
        if (ctx === null) return image
        ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height)
        bitmap.close()

        const webp = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/webp', WEBP_QUALITY))
        if (webp === null || webp.type !== 'image/webp') return image

        const base = image.name.replace(/\.[^.]+$/, '') || timestampName()
        return new File([webp], `${base}.webp`, { type: 'image/webp' })
    } catch {
        return image
    }
}

export function isImageMime(mimeType: string): boolean {
    return IMAGE_MIME_TYPES.has(mimeType)
}

export function isTextMime(mimeType: string): boolean {
    return TEXT_MIME_TYPES.has(mimeType)
}

export function canPreviewText(mimeType: string, sizeBytes: number): boolean {
    return isTextMime(mimeType) && sizeBytes <= TEXT_PREVIEW_BYTES
}

export function formatBytes(bytes: number): string {
    if (bytes < 1024) {
        return `${bytes} B`
    }

    const units = ['KB', 'MB', 'GB']
    let value = bytes / 1024
    let unit = 0
    while (value >= 1024 && unit < units.length - 1) {
        value /= 1024
        unit += 1
    }

    return `${value < 10 ? value.toFixed(1) : Math.round(value)} ${units[unit]}`
}
