import { computed, ref } from 'vue'
import { defineStore } from 'pinia'
import { getMyCards } from '../../api/daily'
import type { MyCardsPayload } from '../../api/daily'
import { ApiError } from '../../api/client'

/** The home page's cards (executor or assignee) by due date; its cards block and board tiles read it. */
export const useMyCardsStore = defineStore('myCards', () => {
    const page = ref<MyCardsPayload | null>(null)
    const loading = ref(false)
    const error = ref<string | null>(null)

    /** How many of my cards each project holds, keyed by project id. */
    const countByProject = computed<Record<string, number>>(() => {
        const counts: Record<string, number> = {}
        if (page.value === null) return counts
        const { overdue, today, week, later, noDue } = page.value
        for (const card of [...overdue, ...today, ...week, ...later, ...noDue]) {
            counts[card.projectId] = (counts[card.projectId] ?? 0) + 1
        }
        return counts
    })

    async function load(): Promise<void> {
        loading.value = true
        error.value = null
        try {
            page.value = await getMyCards('assigned')
        } catch (e) {
            error.value = e instanceof ApiError ? e.message : 'Failed to load your cards'
        } finally {
            loading.value = false
        }
    }

    return { page, loading, error, countByProject, load }
})
