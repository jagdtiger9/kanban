export interface UserEventGuideEntry {
    type: string
    label: string
    recipients: string
}

export const USER_EVENT_GUIDE: UserEventGuideEntry[] = [
    {
        type: 'card.created',
        label: 'Card created',
        recipients: 'All project members, except the creator',
    },
    {
        type: 'card.assigned',
        label: 'Card assigned',
        recipients: 'The member assigned to the card',
    },
    {
        type: 'card.unassigned',
        label: 'Card unassigned',
        recipients: 'The member removed from the card',
    },
    {
        type: 'card.executor_assigned',
        label: 'Executor assigned',
        recipients: 'The user set as the card executor',
    },
    {
        type: 'card.executor_unassigned',
        label: 'Executor unassigned',
        recipients: 'The user removed as the card executor',
    },
    {
        type: 'comment.created',
        label: 'Comment added',
        recipients: 'Card assignees, creator and executor, except the comment author',
    },
    {
        type: 'project.member_added',
        label: 'Added to project',
        recipients: 'The user added to the project',
    },
    {
        type: 'project.member_role_changed',
        label: 'Project role changed',
        recipients: 'The member whose role changed',
    },
    {
        type: 'project.archived',
        label: 'Project archived',
        recipients: 'All project members, except the person who archived it',
    },
    {
        type: 'project.restored',
        label: 'Project restored',
        recipients: 'All project members, except the person who restored it',
    },
    {
        type: 'user.display_name_changed',
        label: 'Name changed',
        recipients: 'Everyone who shares a project with the user',
    },
]
