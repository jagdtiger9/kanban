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

export type MyCardRole = 'executor' | 'assignee' | 'creator'

export interface MyCardItem extends DailyCardItem {
    roles: MyCardRole[]
}

/** Grouped slices use the due-date groups; drafts and archived fill `cards`. */
export type MyCardsView = 'active' | 'assigned' | 'executor' | 'assignee' | 'created' | 'drafts' | 'archived'

export interface MyCardsPayload {
    date: string
    view: MyCardsView
    overdue: MyCardItem[]
    today: MyCardItem[]
    week: MyCardItem[]
    later: MyCardItem[]
    noDue: MyCardItem[]
    cards: MyCardItem[]
}

export function getMyCards(view: MyCardsView = 'active'): Promise<MyCardsPayload> {
    return api<MyCardsPayload>(`/daily/my-cards?view=${view}`)
}

export function getDaily(): Promise<DailyPayload> {
    return api<DailyPayload>('/daily')
}
