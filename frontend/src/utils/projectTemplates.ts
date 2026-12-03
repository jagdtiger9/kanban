import type { ProjectTemplateId } from '../api/projects'

export interface ProjectTemplateInfo {
    id: ProjectTemplateId
    title: string
    description: string
    icon: string
}

export const PROJECT_TEMPLATES: ProjectTemplateInfo[] = [
    {
        id: 'kanban',
        title: 'Kanban project',
        description: 'The classic flow: three task columns to move work from To Do to Done.',
        icon: 'fa-solid fa-columns',
    },
    {
        id: 'todo-stickers',
        title: 'To-do stickers',
        description: 'A single sticker column for lightweight, tickable to-dos without the ceremony of a full board.',
        icon: 'fa-solid fa-note-sticky',
    },
    {
        id: 'recurrent',
        title: 'Recurrent tasks',
        description: 'Three task columns, ready for weekly and monthly recurring tasks.',
        icon: 'fa-solid fa-rotate-right',
    },
]
