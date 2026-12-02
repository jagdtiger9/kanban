import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { isGlobalAdmin } from '../utils/roles'

const router = createRouter({
    history: createWebHistory(),
    routes: [
        {
            path: '/',
            component: () => import('../views/Layout.vue'),
            children: [
                { path: '', name: 'board', component: () => import('../views/BoardHomeView.vue') },
                { path: 'daily', name: 'daily', component: () => import('../views/DailyView.vue') },
                { path: 'settings', name: 'settings', component: () => import('../views/SettingsView.vue') },
                // Calls diagnostics for any signed-in user (not linked from the menu).
                {
                    path: 'calls-check',
                    name: 'calls-check',
                    component: () => import('../views/CallsCheckView.vue')
                },
                {
                    path: 'admin/users',
                    name: 'adminUsers',
                    component: () => import('../views/AdminUsersView.vue'),
                    meta: { requiresGlobalAdmin: true },
                },
                {
                    path: 'projects/:id',
                    name: 'project',
                    component: () => import('../views/ProjectView.vue')
                },
                {
                    path: ':pathMatch(.*)*',
                    name: 'notFound',
                    component: () => import('../views/NotFoundView.vue'),
                },
            ],
        },
        { path: '/login', name: 'login', component: () => import('../views/LoginView.vue') },
        { path: '/register', name: 'register', component: () => import('../views/RegisterView.vue') },
        { path: '/confirm/:token', name: 'confirm', component: () => import('../views/ConfirmView.vue') },
        // OAuth consent screen: the authorization endpoint web connectors (ChatGPT, Claude) open
        { path: '/oauth/authorize', name: 'oauthAuthorize', component: () => import('../views/OAuthConsentView.vue') },
    ],
})

router.beforeEach(async (to) => {
    const auth = useAuthStore()
    if (!auth.initialized) {
        await auth.fetchMe()
    }
    if (!auth.isAuth && to.name !== 'login' && to.name !== 'register' && to.name !== 'confirm') {
        // come back here after signing in (the OAuth consent screen needs this)
        return to.name === 'board' ? { name: 'login' } : { name: 'login', query: { redirect: to.fullPath } }
    }
    if (auth.isAuth && (to.name === 'login' || to.name === 'register' || to.name === 'confirm')) {
        return { name: 'board' }
    }
    if (to.meta.requiresGlobalAdmin && !isGlobalAdmin(auth.user)) {
        return { name: 'board' }
    }
})

export default router
