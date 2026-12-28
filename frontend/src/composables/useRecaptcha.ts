import { authConfig } from '../api/auth'

interface Grecaptcha {
    ready(callback: () => void): void
    execute(siteKey: string, options: { action: string }): Promise<string>
}

declare global {
    interface Window {
        grecaptcha?: Grecaptcha
    }
}

// One script per page load, shared by every form that asks for a token.
let loading: Promise<string> | null = null

function loadScript(siteKey: string): Promise<string> {
    return new Promise((resolve, reject) => {
        const script = document.createElement('script')
        script.src = `https://www.google.com/recaptcha/api.js?render=${encodeURIComponent(siteKey)}`
        script.async = true
        script.onload = () => resolve(siteKey)
        script.onerror = () => reject(new Error('Could not load the anti-bot check. Reload the page.'))
        document.head.appendChild(script)
    })
}

function siteKey(): Promise<string> {
    if (!loading) {
        loading = authConfig()
            .then(({ recaptchaSiteKey }) => (recaptchaSiteKey === '' ? '' : loadScript(recaptchaSiteKey)))
            .catch((e: unknown) => {
                loading = null
                throw e
            })
    }
    return loading
}

/**
 * Google reCAPTCHA v3: invisible, the token is taken right before the form is sent.
 * Without a site key (local development) the token is empty and the server skips the check.
 */
export function useRecaptcha() {
    // start loading with the form, not with the first click
    void siteKey().catch(() => undefined)

    async function token(action: string): Promise<string> {
        const key = await siteKey()
        const grecaptcha = window.grecaptcha
        if (key === '' || !grecaptcha) {
            return ''
        }
        await new Promise<void>((resolve) => grecaptcha.ready(resolve))
        return grecaptcha.execute(key, { action })
    }

    return { token }
}
