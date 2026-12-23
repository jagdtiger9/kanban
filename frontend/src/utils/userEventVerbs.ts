import type { UserEventItem } from '../api/userEvents'

const USER_EVENT_VERBS: Record<string, (item: UserEventItem) => string> = {
    'card.created': (item) => `created “${item.cardTitle ?? 'a card'}”`,
    'card.assigned': (item) => `assigned you to “${item.cardTitle ?? 'a card'}”`,
    'card.unassigned': (item) => `unassigned you from “${item.cardTitle ?? 'a card'}”`,
    'card.executor_assigned': (item) => `made you the executor of “${item.cardTitle ?? 'a card'}”`,
    'card.executor_unassigned': (item) => `removed you as executor of “${item.cardTitle ?? 'a card'}”`,
    'comment.created': (item) => `commented on “${item.cardTitle ?? 'a card'}”`,
    'project.member_added': (item) =>
        item.role !== null
            ? `added you to ${item.projectName ?? 'a project'} as ${item.role}`
            : `added you to ${item.projectName ?? 'a project'}`,
    'project.member_role_changed': (item) =>
        item.role !== null
            ? `changed your role in ${item.projectName ?? 'a project'} to ${item.role}`
            : `changed your role in ${item.projectName ?? 'a project'}`,
    'project.archived': (item) => `archived ${item.projectName ?? 'a project'}`,
    'project.restored': (item) => `restored ${item.projectName ?? 'a project'}`,
    'user.display_name_changed': (item) =>
        item.newName !== null ? `changed their name to ${item.newName}` : 'changed their name',
}

export function userEventVerb(item: UserEventItem): string {
    const format = USER_EVENT_VERBS[item.type]
    return format !== undefined ? format(item) : 'sent you an update'
}
