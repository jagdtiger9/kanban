<script setup lang="ts">
import BoardsSidebar from '../components/BoardsSidebar.vue'
</script>

<template>
    <div class="flex flex-1 overflow-hidden">
        <BoardsSidebar/>
        <RouterView/>
    </div>
</template>
