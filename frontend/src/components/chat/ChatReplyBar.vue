<script setup lang="ts">
import Button from 'primevue/button'

defineProps<{ icon: string, title: string, text: string }>()

const emit = defineEmits<{ cancel: [] }>()
</script>

<template>
    <div class="flex items-center gap-2 border-l-2 border-brand px-2 py-1 text-xs">
        <i :class="['fa-solid', icon, 'text-brand-text']" aria-hidden="true"/>
        <p class="min-w-0 flex-1 truncate">
            <span class="font-medium text-brand-text">{{ title }}</span>
            <span v-if="text" class="text-muted"> {{ text }}</span>
        </p>
        <Button
            text severity="secondary" size="small" icon="fa-solid fa-xmark"
            aria-label="Cancel" title="Cancel (Esc)" @click="emit('cancel')"/>
    </div>
</template>
