<script setup lang="ts">
import { computed, onBeforeUnmount } from 'vue'
import Button from 'primevue/button'
import { formatBytes, isImageMime } from '../../utils/attachments'

const props = defineProps<{ file: File, sending: boolean }>()

const emit = defineEmits<{ remove: [] }>()

const isImage = computed(() => isImageMime(props.file.type))
let url: string | null = null
const previewUrl = computed(() => {
    if (url !== null) URL.revokeObjectURL(url)
    url = isImage.value ? URL.createObjectURL(props.file) : null

    return url
})

onBeforeUnmount(() => {
    if (url !== null) URL.revokeObjectURL(url)
})
</script>

<template>
    <div class="flex items-start gap-2 px-1 py-1">
        <img
            v-if="previewUrl"
            :src="previewUrl" :alt="file.name"
            class="max-h-[150px] max-w-1/4 rounded-lg object-contain" :class="{ 'opacity-60': sending }"/>
        <span v-else class="flex h-10 w-10 shrink-0 items-center justify-center rounded bg-active text-muted">
            <i class="fa-solid fa-file" aria-hidden="true"/>
        </span>
        <div class="min-w-0 flex-1 text-xs">
            <p class="truncate text-strong">{{ file.name }}</p>
            <p class="text-faint">
                {{ formatBytes(file.size) }}<template v-if="sending"> · <i class="fa-solid fa-spinner fa-spin"/> sending…</template>
            </p>
        </div>
        <Button
            v-if="!sending"
            text severity="secondary" size="small" icon="fa-solid fa-xmark"
            aria-label="Remove file" title="Remove file" @click="emit('remove')"/>
    </div>
</template>
