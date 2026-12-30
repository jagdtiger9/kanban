<script setup lang="ts">
import Dialog from 'primevue/dialog'

defineProps<{ url: string, name: string }>()

const emit = defineEmits<{ close: [] }>()
</script>

<template>
    <Dialog
        :visible="true" modal dismissable-mask :draggable="false" :header="name"
        class="w-3xl max-w-[95vw]" @update:visible="emit('close')">
        <video :src="url" controls autoplay playsinline preload="metadata" class="max-h-[75vh] w-full rounded-lg bg-black"/>
        <div class="mt-2 text-right">
            <a :href="url" target="_blank" rel="noopener noreferrer" class="text-sm text-brand-text hover:underline">
                <i class="fa-solid fa-download mr-1" aria-hidden="true"/>Download</a>
        </div>
    </Dialog>
</template>
