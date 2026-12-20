import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { isAdminTier } from '../utils/roles'

// One list for every "my cards" slice; the route says which.
const MyCardsList = () => import('../components/MyCardsList.vue')

const router = createRouter({
    history: createWebHistory(),
    routes: [
        {
            path: '/',
            component: () => import('../views/Layout.vue'),
            children: [
                {
                    path: '',
                    component: () => import('../views/BoardsSection.vue'),
                    children: [
                        {
                            path: '',
                            name: 'board',
                            component: () => import('../views/HomePage.vue'),
                            meta: { noSidebar: true },
                        },
                        // The previous home page, kept for comparison until it is removed.
                        { path: 'home_v1', name: 'homeV1', component: () => import('../views/BoardHomeView.vue') },
                        { path: 'daily', name: 'daily', component: () => import('../views/DailyView.vue') },
                        // Calls diagnostics for any signed-in user (not linked from the menu).
                        {
                            path: 'calls-check',
                            name: 'calls-check',
                            component: () => import('../views/CallsCheckView.vue')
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
                {
                    path: 'settings',
                    component: () => import('../views/SettingsSection.vue'),
                    children: [
                        { path: '', name: 'settings', component: () => import('../components/SettingsGeneral.vue') },
                        { path: 'avatar', name: 'settingsAvatar', component: () => import('../components/SettingsAvatar.vue') },
                        { path: 'password', name: 'settingsPassword', component: () => import('../components/SettingsPassword.vue') },
                        { path: 'mcp', name: 'settingsMcp', component: () => import('../components/SettingsMcp.vue') },
                        {
                            path: 'notifications',
                            name: 'settingsNotifications',
                            component: () => import('../components/NotificationSettings.vue'),
                        },
                        {
                            path: 'users',
                            name: 'adminUsers',
                            component: () => import('../views/AdminUsersView.vue'),
                            meta: { requiresAdminTier: true, fullPage: true },
                        },
                        {
                            path: 'delete-account',
                            name: 'settingsDeleteAccount',
                            component: () => import('../components/SettingsDeleteAccount.vue'),
                        },
                    ],
                },
                {
                    path: 'my-cards',
                    component: () => import('../views/MyCardsSection.vue'),
                    children: [
                        { path: '', name: 'myCards', component: MyCardsList, props: { view: 'active', title: 'Active' } },
                        { path: 'executor', name: 'myCardsExecutor', component: MyCardsList, props: { view: 'executor', title: 'Executor' } },
                        { path: 'assignee', name: 'myCardsAssignee', component: MyCardsList, props: { view: 'assignee', title: 'Assignee' } },
                        { path: 'created', name: 'myCardsCreated', component: MyCardsList, props: { view: 'created', title: 'Created by me' } },
                        { path: 'drafts', name: 'myCardsDrafts', component: MyCardsList, props: { view: 'drafts', title: 'Drafts' } },
                        { path: 'archived', name: 'myCardsArchived', component: MyCardsList, props: { view: 'archived', title: 'Archive' } },
                    ],
                },
                {
                    path: 'projects/:id/settings',
                    component: () => import('../views/ProjectSettingsSection.vue'),
                    props: true,
                    children: [
                        {
                            path: '',
                            name: 'projectSettings',
                            component: () => import('../components/ProjectSettingsGeneral.vue'),
                            props: true,
                        },
                        {
                            path: 'notes',
                            name: 'projectSettingsNotes',
                            component: () => import('../components/ProjectSettingsNotes.vue'),
                            props: true,
                        },
                        {
                            path: 'members',
                            name: 'projectSettingsMembers',
                            component: () => import('../components/ProjectSettingsMembers.vue'),
                            props: true,
                        },
                        {
                            path: 'danger',
                            name: 'projectSettingsDanger',
                            component: () => import('../components/ProjectSettingsDanger.vue'),
                            props: true,
                        },
                    ],
                },
                // Old address of the users page.
                { path: 'admin/users', redirect: { name: 'adminUsers' } },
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
    if (to.meta.requiresAdminTier && !isAdminTier(auth.user)) {
        return { name: 'board' }
    }
})

export default router
