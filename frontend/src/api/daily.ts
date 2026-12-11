import { api } from './client'
import type { OccurrenceState } from './board'
import type { UserEventItem } from './userEvents'

export interface DailyCardItem {
    projectId: string
    projectName: string
    columnId: string
    columnName: string
    cardId: string
    cardTitle: string
    dueDate: string | null
    executorId: string | null
    assigneeIds: string[]
    occurrencePeriod: string | null
    occurrenceState: OccurrenceState | null
    occurrenceTime: string | null
}

export interface DailyPayload {
    date: string
    events: UserEventItem[]
    tasks: DailyCardItem[]
    recurrentTasks: DailyCardItem[]
    stickers: DailyCardItem[]
}

export function getDaily(): Promise<DailyPayload> {
    return api<DailyPayload>('/daily')
}
