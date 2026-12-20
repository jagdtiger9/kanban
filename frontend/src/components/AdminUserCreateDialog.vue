<script setup lang="ts">
import { ref } from 'vue'
import Button from 'primevue/button'
import Dialog from 'primevue/dialog'
import InputText from 'primevue/inputtext'
import Password from 'primevue/password'
import { ApiError } from '../api/client'
import { useAdminUsersStore } from '../stores/adminUsers'

const emit = defineEmits<{ close: [] }>()

const adminUsers = useAdminUsersStore()

const displayName = ref('')
const email = ref('')
const password = ref('')
const busy = ref(false)
const error = ref<string | null>(null)

async function submit(): Promise<void> {
    busy.value = true
    error.value = null
    try {
        await adminUsers.create({
            displayName: displayName.value.trim(),
            email: email.value.trim(),
            password: password.value,
        })
        emit('close')
    } catch (e) {
        error.value = e instanceof ApiError
            ? (e.errors[0]?.message ?? e.message)
            : 'Failed to add the user'
    } finally {
        busy.value = false
    }
}
</script>

<template>
    <Dialog
        :visible="true"
        modal
        header="Add user"
        class="w-md max-w-[90vw]"
        @update:visible="emit('close')">
        <form class="space-y-4" @submit.prevent="submit">
            <p class="mt-1 text-xs text-muted">The account is confirmed at once; no email is sent.</p>

            <p v-if="error" class="rounded-lg border border-danger/40 bg-danger/10 px-3 py-2 text-xs text-danger-text">
                {{ error }}
            </p>

            <div>
                <label for="new-user-name" class="mb-1 block text-body">Name</label>
                <InputText id="new-user-name" v-model="displayName" maxlength="100" autofocus size="small" class="w-full"/>
            </div>
            <div>
                <label for="new-user-email" class="mb-1 block text-body">Email</label>
                <InputText id="new-user-email" v-model="email" type="email" autocomplete="off" size="small" class="w-full"/>
            </div>
            <div>
                <label for="new-user-password" class="mb-1 block text-body">Password</label>
                <Password
                    v-model="password"
                    input-id="new-user-password"
                    :feedback="false"
                    toggle-mask
                    autocomplete="new-password"
                    size="small"
                    fluid/>
                <p class="mt-1 text-xs text-faint">At least 6 characters.</p>
            </div>

            <div class="flex justify-end gap-2">
                <Button severity="secondary" size="small" label="Cancel" @click="emit('close')"/>
                <Button
                    type="submit"
                    size="small"
                    label="OK"
                    :loading="busy"
                    :disabled="busy || displayName.trim() === '' || email.trim() === '' || password.length < 6"/>
            </div>
        </form>
    </Dialog>
</template>
