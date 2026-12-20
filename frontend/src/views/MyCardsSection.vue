<script setup lang="ts">
import MyCardsSidebar from '../components/MyCardsSidebar.vue'
</script>

<template>
    <div class="flex flex-1 overflow-hidden">
        <MyCardsSidebar/>
        <main class="min-w-0 flex-1 overflow-y-auto p-6">
            <RouterView/>
        </main>
    </div>
</template>
