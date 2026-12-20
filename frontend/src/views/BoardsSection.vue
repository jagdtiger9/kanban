<script setup lang="ts">
import { useRoute } from 'vue-router'
import BoardsSidebar from '../components/BoardsSidebar.vue'

const route = useRoute()
</script>

<template>
    <div class="flex flex-1 overflow-hidden">
        <!-- The home page lists the boards itself. -->
        <BoardsSidebar v-if="route.meta.noSidebar !== true"/>
        <RouterView/>
    </div>
</template>
