import { onBeforeUnmount, watch, type Ref } from 'vue'
import {
    Centrifuge,
    type ClientInfo,
    type JoinContext,
    type LeaveContext,
    type Subscription,
} from 'centrifuge'
import { getOnlinePresenceToken, type RealtimeTokenPayload } from '../api/realtime'
import { usePresenceStore } from '../stores/presence'
import { useTabActivity } from './useTabActivity'

/**
 * Tracks who is online anywhere in the service through the `app:online`
 * channel. Mounted once per app session; the tab rides presence only while it
 * is visible, mirroring the board channel rule.
 */
export function useOnlinePresence(userId: Ref<string | null>): void {
    const store = usePresenceStore()
    const { isTabActive } = useTabActivity({ idleTimeoutMs: null })

    let client: Centrifuge | null = null
    let subscription: Subscription | null = null
    let generation = 0

    // Presence is per connection; online users are the distinct users across
    // the present client IDs (several tabs belong to one user).
    let presentClients = new Map<string, string>()

    function publishPresence(): void {
        store.setOnline(new Set([...presentClients.values()].filter((id) => id !== '')))
    }

    function applyPresence(clients: Record<string, ClientInfo>): void {
        presentClients = new Map(Object.values(clients).map((info) => [info.client, info.user]))
        publishPresence()
    }

    async function refreshPresence(): Promise<void> {
        const active = subscription
        const current = generation
        if (active === null) {
            store.setAvailable(false)
            return
        }
        if (active.state !== 'subscribed') {
            // A pending (re)subscribe refreshes presence on its `subscribed` event.
            store.setAvailable(null)
            return
        }
        try {
            const result = await active.presence()
            if (current !== generation) return
            applyPresence(result.clients)
            store.setAvailable(true)
        } catch {
            if (current !== generation) return
            store.setAvailable(false)
        }
    }

    function teardown(): void {
        generation++
        presentClients = new Map()
        store.reset()
        client?.disconnect()
        client = null
        subscription = null
    }

    function fetchToken(): Promise<RealtimeTokenPayload> {
        return getOnlinePresenceToken()
    }

    async function setup(): Promise<void> {
        const current = ++generation
        let initial: RealtimeTokenPayload
        try {
            initial = await fetchToken()
        } catch {
            return
        }
        if (current !== generation) return

        const instance = new Centrifuge(initial.url, {
            getToken: async () => (await fetchToken()).token,
        })
        const active = instance.newSubscription(initial.channel, {
            token: initial.subscriptionToken,
            getToken: async () => (await fetchToken()).subscriptionToken,
            joinLeave: true,
        })
        active.on('subscribed', () => {
            void refreshPresence()
        })
        active.on('join', (ctx: JoinContext) => {
            presentClients.set(ctx.info.client, ctx.info.user)
            publishPresence()
        })
        active.on('leave', (ctx: LeaveContext) => {
            presentClients.delete(ctx.info.client)
            publishPresence()
        })
        client = instance
        subscription = active
        if (isTabActive.value) active.subscribe()
        instance.connect()
    }

    watch(isTabActive, (active) => {
        if (subscription === null) return
        if (active) {
            subscription.subscribe()
            return
        }
        // Leaving the channel removes this client from the service-wide
        // presence; the client connection itself stays up for a quick return.
        subscription.unsubscribe()
        presentClients = new Map()
        publishPresence()
        store.setAvailable(null)
    })

    watch(
        userId,
        (id) => {
            teardown()
            if (id !== null && id !== '') void setup()
        },
        { immediate: true },
    )

    onBeforeUnmount(teardown)
}
