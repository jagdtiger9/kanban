import { computed } from 'vue'
import { useAuthStore } from '../stores/auth'
import { detectedTimeZone } from '../utils/timezones'
import { formatDate, formatDateTime, relativeTime } from '../utils/dates'

export function useDateTime() {
    const auth = useAuthStore()
    const timeZone = computed<string | null>(() => auth.user?.timezone ?? detectedTimeZone())

    return {
        timeZone,
        formatDateTime: (iso: string, options?: Intl.DateTimeFormatOptions): string =>
            formatDateTime(iso, timeZone.value, options),
        formatDate: (iso: string, options?: Intl.DateTimeFormatOptions): string =>
            formatDate(iso, timeZone.value, options),
        relativeTime: (iso: string): string => relativeTime(iso, timeZone.value),
    }
}
