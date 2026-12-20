<script setup lang="ts">
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import Button from 'primevue/button'
import Menu from 'primevue/menu'
import type { MenuItem } from 'primevue/menuitem'
import type { ProjectPayload } from '../api/projects'

const props = defineProps<{
    project: ProjectPayload
}>()

const emit = defineEmits<{
    favourite: [isFavourite: boolean]
    info: []
}>()

const router = useRouter()
const menu = ref<InstanceType<typeof Menu> | null>(null)

const isAdmin = computed(() => props.project.role === 'admin')

const memberCountLabel = computed(
    () => `${props.project.memberCount} ${props.project.memberCount === 1 ? 'member' : 'members'}`,
)

const menuItems = computed<MenuItem[]>(() => [
    { label: 'Info', icon: 'fa-solid fa-circle-info', command: () => emit('info') },
    ...(isAdmin.value
        ? [{
            label: 'Settings',
            icon: 'fa-solid fa-gear',
            command: () => void router.push({ name: 'projectSettings', params: { id: props.project.id } }),
        }]
        : []),
])

function toggleMenu(event: Event): void {
    menu.value?.toggle(event)
}
</script>

<template>
    <li>
        <div
            class="group flex items-center rounded-lg transition-colors hover:bg-raised">
            <button
                v-if="project.isFavourite !== undefined"
                type="button"
                class="shrink-0 cursor-pointer rounded leading-none transition-colors"
                :class="project.isFavourite ? 'text-warn' : 'text-faint hover:text-body'"
                :aria-label="project.isFavourite ? 'Remove from favourites' : 'Add to favourites'"
                :aria-pressed="project.isFavourite"
                :title="project.isFavourite ? 'Remove from favourites' : 'Add to favourites'"
                @click="emit('favourite', !project.isFavourite)">
                {{ project.isFavourite ? '★' : '☆' }}
            </button>
            <RouterLink
                :to="{ name: 'project', params: { id: project.id } }"
                class="min-w-0 flex-1 truncate py-1.5 text-body transition-colors hover:text-strong"
                :class="project.isFavourite === undefined ? 'px-2' : 'pl-1 pr-2'">
                {{ project.name }}
            </RouterLink>
            <template v-if="project.memberCount !== undefined">
                <RouterLink
                    v-if="isAdmin"
                    :to="{ name: 'projectSettingsMembers', params: { id: project.id } }"
                    class="mr-1 shrink-0 rounded-full bg-brand/15 px-1.5 py-0.5 text-[10px] font-medium text-brand-text"
                    :aria-label="memberCountLabel"
                    :title="memberCountLabel">
                    {{ project.memberCount }}
                </RouterLink>
                <span
                    v-else
                    class="mr-1 shrink-0 rounded-full bg-raised px-1.5 py-0.5 text-[10px] font-medium text-muted"
                    :aria-label="memberCountLabel"
                    :title="memberCountLabel">
                    {{ project.memberCount }}
                </span>
            </template>
            <Button aria-label="Project actions" severity="secondary" text size="small"
                    label="⋯" class="opacity-100 lg:opacity-0 lg:group-hover:opacity-100"
                    aria-haspopup="true"
                    @click="toggleMenu"/>
        </div>
        <Menu ref="menu" :model="menuItems" popup/>
    </li>
</template>
