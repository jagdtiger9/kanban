import { ref } from 'vue'
import { defineStore } from 'pinia'

export const useUiStore = defineStore('ui', () => {
    /** Mobile sidebar drawer; on lg+ the sidebar is always visible. */
    const sidebarOpen = ref(false)

    function toggleSidebar(): void {
        sidebarOpen.value = !sidebarOpen.value
    }

    function closeSidebar(): void {
        sidebarOpen.value = false
    }

    return { sidebarOpen, toggleSidebar, closeSidebar }
})
