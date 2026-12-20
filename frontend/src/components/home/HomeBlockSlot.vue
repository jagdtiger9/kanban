<script setup lang="ts">
import { provide } from 'vue'
import { homeBlockControlKey } from './homeBlockControl'

const emit = defineEmits<{ close: [] }>()

provide(homeBlockControlKey, { close: () => emit('close') })
</script>

<template>
    <div class="min-w-0">
        <slot/>
    </div>
</template>
