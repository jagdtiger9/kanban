<script setup lang="ts">
import { computed } from 'vue'
import ProjectSettingsSidebar from '../components/ProjectSettingsSidebar.vue'
import { useProjectsStore } from '../stores/projects'

const props = defineProps<{ id: string }>()

const projects = useProjectsStore()

const project = computed(() => projects.projects.find((p) => p.id === props.id) ?? null)
const isAdmin = computed(() => project.value?.role === 'admin')
</script>

<template>
    <div class="flex flex-1 overflow-hidden">
        <ProjectSettingsSidebar :id="id" :name="project?.name ?? ''"/>
        <main class="flex flex-1 flex-wrap content-start gap-6 overflow-y-auto p-4 sm:p-6">
            <p v-if="!projects.initialized" class="text-faint">Loading…</p>
            <p v-else-if="project === null" class="text-faint">Project not found.</p>
            <p v-else-if="!isAdmin" class="text-faint">Only project admins can change its settings.</p>
            <RouterView v-else/>
        </main>
    </div>
</template>
