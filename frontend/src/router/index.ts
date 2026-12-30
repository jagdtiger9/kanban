import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { isAdminTier, isGlobalAdmin } from '../utils/roles'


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
                        { path: '', name: 'board', component: () => import('../views/BoardHomeView.vue') },
                        // The new home page, trialled at its own address before it replaces the old one.
                        {
                            path: 'new',
                            name: 'homeNew',
                            component: () => import('../views/HomePage.vue'),
                            meta: { noSidebar: true },
                        },
                        { path: 'daily', name: 'daily', component: () => import('../views/DailyView.vue') },
                        { path: 'wiki', name: 'wiki', component: () => import('../views/WikiIndexView.vue') },
                        {
                            path: 'wiki/new',
                            name: 'wikiNew',
                            component: () => import('../views/WikiEditorView.vue'),
                        },
                        {
                            path: 'wiki/:slug/edit',
                            name: 'wikiEdit',
                            component: () => import('../views/WikiEditorView.vue'),
                        },
                        {
                            path: 'wiki/:slug',
                            name: 'wikiArticle',
                            component: () => import('../views/WikiArticleView.vue'),
                        },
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
                            path: 'registration',
                            name: 'adminRegistration',
                            component: () => import('../views/AdminRegistrationView.vue'),
                            meta: { requiresGlobalAdmin: true },
                        },
                        {
                            path: 'chat',
                            name: 'adminChat',
                            component: () => import('../views/AdminChatView.vue'),
                            meta: { requiresGlobalAdmin: true },
                        },
                        {
                            path: 'delete-account',
                            name: 'settingsDeleteAccount',
                            component: () => import('../components/SettingsDeleteAccount.vue'),
                        },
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
                            path: 'chat',
                            name: 'projectSettingsChat',
                            component: () => import('../components/ProjectSettingsChat.vue'),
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
        // The board chat opens in its own window, without the site menu and header.
        {
            path: '/projects/:id/chat',
            name: 'projectChat',
            component: () => import('../views/ChatView.vue'),
            props: true,
        },
        { path: '/login', name: 'login', component: () => import('../views/LoginView.vue') },
        { path: '/register', name: 'register', component: () => import('../views/RegisterView.vue') },
        { path: '/confirm/:token', name: 'confirm', component: () => import('../views/ConfirmView.vue') },
        {
            path: '/resend-confirmation',
            name: 'resendConfirmation',
            component: () => import('../views/EmailRequestView.vue'),
            props: { kind: 'resendConfirmation' },
        },
        {
            path: '/forgot-password',
            name: 'forgotPassword',
            component: () => import('../views/EmailRequestView.vue'),
            props: { kind: 'forgotPassword' },
        },
        { path: '/reset-password/:token', name: 'resetPassword', component: () => import('../views/ResetPasswordView.vue') },
        // OAuth consent screen: the authorization endpoint web connectors (ChatGPT, Claude) open
        { path: '/oauth/authorize', name: 'oauthAuthorize', component: () => import('../views/OAuthConsentView.vue') },
    ],
})

// pages for visitors who are not signed in; a signed-in user is sent to the board
const SIGNED_OUT_PAGES = ['login', 'register', 'confirm', 'resendConfirmation', 'forgotPassword', 'resetPassword']

router.beforeEach(async (to) => {
    const auth = useAuthStore()
    if (!auth.initialized) {
        await auth.fetchMe()
    }
    const signedOutPage = typeof to.name === 'string' && SIGNED_OUT_PAGES.includes(to.name)
    if (!auth.isAuth && !signedOutPage) {
        // come back here after signing in (the OAuth consent screen needs this)
        return to.name === 'board' ? { name: 'login' } : { name: 'login', query: { redirect: to.fullPath } }
    }
    if (auth.isAuth && signedOutPage) {
        return { name: 'board' }
    }
    if (to.meta.requiresAdminTier && !isAdminTier(auth.user)) {
        return { name: 'board' }
    }
    if (to.meta.requiresGlobalAdmin && !isGlobalAdmin(auth.user)) {
        return { name: 'board' }
    }
})

export default router
