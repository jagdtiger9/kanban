<script setup lang="ts">
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import type { ChatMessagePayload } from '../../api/chat'

const props = defineProps<{
    message: ChatMessagePayload
    own: boolean
    canDelete: boolean
}>()

const emit = defineEmits<{
    reply: [message: ChatMessagePayload]
    edit: [message: ChatMessagePayload]
    remove: [message: ChatMessagePayload]
    close: []
}>()
</script>

<template>
    <Dialog
        :visible="true" modal dismissable-mask :draggable="false" :show-header="false"
        class="w-64 max-w-[90vw]" :pt="{ content: 'p-2' }"
        @update:visible="emit('close')">
        <div class="flex flex-col">
            <Button
                v-if="!own" text severity="secondary" icon="fa-solid fa-reply" label="Reply"
                class="justify-start" @click="emit('reply', props.message)"/>
            <Button
                v-if="own" text severity="secondary" icon="fa-solid fa-pen" label="Edit"
                class="justify-start" @click="emit('edit', props.message)"/>
            <Button
                v-if="canDelete" text severity="danger" icon="fa-solid fa-trash" label="Delete"
                class="justify-start" @click="emit('remove', props.message)"/>
        </div>
    </Dialog>
</template>
