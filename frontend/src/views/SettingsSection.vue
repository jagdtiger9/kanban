<script setup lang="ts">
import { useRoute } from 'vue-router'
import SettingsSidebar from '../components/SettingsSidebar.vue'

const route = useRoute()
</script>

<template>
    <div class="flex flex-1 overflow-hidden">
        <SettingsSidebar/>
        <!-- Full pages (e.g. Users) bring their own <main>; settings panes share this one. -->
        <RouterView v-if="route.meta.fullPage === true"/>
        <main v-else class="flex flex-wrap flex-1 content-start gap-6 overflow-y-auto p-6">
            <RouterView/>
        </main>
    </div>
</template>
