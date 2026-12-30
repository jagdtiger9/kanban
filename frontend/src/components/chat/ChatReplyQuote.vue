<script setup lang="ts">
import type { ChatReplyPayload } from '../../api/chat'
import { DELETED_USER_NAME } from '../../utils/people'

defineProps<{ reply: ChatReplyPayload }>()

const emit = defineEmits<{ open: [id: string] }>()
</script>

<template>
    <span v-if="reply.deleted" class="block truncate border-l-2 border-line-strong pl-2 text-xs text-faint italic">
        Message deleted</span>
    <button
        v-else
        type="button"
        class="block w-full cursor-pointer truncate border-l-2 border-brand pl-2 text-left text-xs text-muted hover:text-body"
        @click.stop="emit('open', reply.id)">
        <span class="font-medium text-brand-text">{{ reply.authorName ?? DELETED_USER_NAME }}:</span>
        {{ reply.excerpt }}</button>
</template>
