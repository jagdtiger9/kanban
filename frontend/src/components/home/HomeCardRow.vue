<script setup lang="ts">
import { computed } from 'vue'
import type { MyCardItem, MyCardRole } from '../../api/daily'

export type DueTone = 'danger' | 'warn' | 'muted' | 'faint'

const props = withDefaults(
    defineProps<{ card: MyCardItem; today: string; tone?: DueTone; showRoles?: boolean; boxed?: boolean }>(),
    { tone: 'muted', showRoles: false, boxed: false },
)

const TONE_CLASS: Record<DueTone, string> = {
    danger: 'text-danger-text',
    warn: 'text-warn-text',
    muted: 'text-muted',
    faint: 'text-faint',
}

const ROLE_LABEL: Record<MyCardRole, string> = {
    executor: 'executor',
    assignee: 'assignee',
    creator: 'creator',
}

const dueLabel = computed(() => {
    const due = props.card.dueDate
    if (due === null) return ''
    if (due === props.today) return 'today'
    return new Date(`${due}T00:00:00`).toLocaleDateString(undefined, { day: 'numeric', month: 'short' })
})
</script>

<template>
    <li>
        <RouterLink
            :to="{ name: 'project', params: { id: card.projectId }, query: { card: card.cardId } }"
            class="flex items-center gap-3 px-4 py-2 transition-colors"
            :class="boxed ? 'rounded-xl border border-line bg-panel py-3 shadow-card hover:border-line-emphasis' : 'hover:bg-raised'">
            <span class="min-w-0 flex-1">
                <span class="block truncate text-strong">{{ card.cardTitle }}</span>
                <span class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-muted">
                    <span class="truncate">{{ card.projectName }} · {{ card.columnName }}</span>
                    <template v-if="showRoles">
                        <span
                            v-for="role in card.roles"
                            :key="role"
                            class="rounded-full bg-raised px-1.5 py-0.5 text-[10px] font-medium text-muted">{{ ROLE_LABEL[role] }}</span>
                    </template>
                </span>
            </span>
            <span class="shrink-0 text-xs" :class="TONE_CLASS[tone]">{{ dueLabel }}</span>
        </RouterLink>
    </li>
</template>
