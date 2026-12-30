<script setup lang="ts">
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import { formatBytes } from '../../utils/attachments'

defineProps<{ file: File }>()

const emit = defineEmits<{ choose: [compress: boolean], close: [] }>()
</script>

<template>
    <Dialog
        :visible="true" modal :draggable="false" header="Compress the image?"
        class="w-md max-w-[90vw]" @update:visible="emit('close')">
        <p class="mb-4 text-body">
            {{ file.name }} · {{ formatBytes(file.size) }}<br>
            <span class="text-xs text-muted">Compressed: WebP, up to 1280 px on the longest side.</span>
        </p>
        <div class="flex justify-end gap-2">
            <Button severity="secondary" size="small" label="Send as is" @click="emit('choose', false)"/>
            <Button size="small" label="Compress" autofocus @click="emit('choose', true)"/>
        </div>
    </Dialog>
</template>
