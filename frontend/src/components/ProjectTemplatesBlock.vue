<script setup lang="ts">
import type { ProjectTemplateId } from '../api/projects'
import { PROJECT_TEMPLATES } from '../utils/projectTemplates'

const emit = defineEmits<{ select: [id: ProjectTemplateId] }>()
</script>

<template>
    <div class="space-y-2">
        <button
            v-for="tpl in PROJECT_TEMPLATES"
            :key="tpl.id"
            type="button"
            class="flex w-full cursor-pointer items-start gap-3 rounded-lg border border-line bg-panel/60 px-3 py-2 text-left transition-colors hover:bg-raised"
            @click="emit('select', tpl.id)">
            <i class="mt-0.5 text-muted" :class="tpl.icon" aria-hidden="true"></i>
            <span class="min-w-0 flex-1">
                <span class="block font-medium text-strong">{{ tpl.title }}</span>
                <span class="block text-xs text-faint">{{ tpl.description }}</span>
            </span>
        </button>
    </div>
</template>
