<script setup lang="ts">
import { computed } from 'vue'
import type { ProjectPayload } from '../../api/projects'

const props = defineProps<{ project: ProjectPayload; mine: number }>()

const members = computed(() => {
    const count = props.project.memberCount
    return count === undefined ? null : `${count} ${count === 1 ? 'member' : 'members'}`
})
</script>

<template>
    <RouterLink
        :to="{ name: 'project', params: { id: project.id } }"
        class="flex min-w-0 flex-col gap-1 rounded-xl border border-line bg-panel p-3 shadow-card transition-colors hover:border-line-emphasis">
        <span class="truncate font-medium text-strong">
            <span v-if="project.isFavourite" class="text-warn" aria-label="Favourite">★ </span>{{ project.name }}
        </span>
        <span class="text-xs text-muted">
            <template v-if="members">{{ members }} · </template>{{ mine }} mine
        </span>
    </RouterLink>
</template>
