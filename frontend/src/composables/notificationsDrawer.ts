import { inject } from 'vue'
import type { InjectionKey } from 'vue'

/** Layout provides it: opens the notifications drawer from anywhere under the layout. */
export const openNotificationsKey: InjectionKey<() => void> = Symbol('openNotifications')

export function useOpenNotifications(): () => void {
    return inject(openNotificationsKey, () => {})
}
