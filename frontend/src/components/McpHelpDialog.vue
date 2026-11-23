<script setup lang="ts">
import Modal from './Modal.vue'

const props = defineProps<{ serverUrl: string }>()

defineEmits<{ close: [] }>()

interface Agent {
    name: string
    where: string
    snippet: string
    after?: string
}

const agents: Agent[] = [
    {
        name: 'Claude Code',
        where: 'Run in a terminal:',
        snippet: `claude mcp add --transport http kanban ${props.serverUrl} --header "Authorization: Bearer <TOKEN>"`,
        after: 'Check with "claude mcp list" or /mcp inside Claude Code.',
    },
    {
        name: 'Codex CLI',
        where: 'Append to ~/.codex/config.toml:',
        snippet: `[mcp_servers.kanban]\nurl = "${props.serverUrl}"\nbearer_token_env_var = "KANBAN_MCP_TOKEN"`,
        after: 'Then put the token into the environment: export KANBAN_MCP_TOKEN=\'<TOKEN>\'',
    },
    {
        name: 'Gemini CLI',
        where: 'Add to ~/.gemini/settings.json:',
        snippet: JSON.stringify({
            mcpServers: {
                kanban: {
                    httpUrl: props.serverUrl,
                    headers: { Authorization: 'Bearer <TOKEN>' },
                },
            },
        }, null, 2),
    },
    {
        name: 'DeepSeek (via opencode)',
        where: 'Add to ~/.config/opencode/opencode.json (or opencode.json in a project):',
        snippet: opencodeConfig('deepseek/deepseek-chat'),
        after: 'Store the DeepSeek API key once: opencode auth login',
    },
    {
        name: 'Grok (via opencode)',
        where: 'Add to ~/.config/opencode/opencode.json (or opencode.json in a project):',
        snippet: opencodeConfig('xai/<MODEL>'),
        after: 'Store the xAI API key once: opencode auth login. Replace <MODEL> with a Grok model id from: opencode models xai',
    },
]

function opencodeConfig(model: string): string {
    return JSON.stringify({
        $schema: 'https://opencode.ai/config.json',
        model,
        mcp: {
            kanban: {
                type: 'remote',
                url: props.serverUrl,
                enabled: true,
                headers: { Authorization: 'Bearer <TOKEN>' },
            },
        },
    }, null, 2)
}
</script>

<template>
    <Modal @close="$emit('close')">
        <template #title>How to connect an agent</template>

        <div class="space-y-6 text-sm text-body">
            <ol class="list-decimal space-y-1 pl-5">
                <li>Create a token on this page and copy it — it is shown only once.</li>
                <li>Pick your agent below and replace <code>&lt;TOKEN&gt;</code> with your token.</li>
                <li>Restart the agent and ask: "What's new on my boards?"</li>
            </ol>

            <section v-for="agent in agents" :key="agent.name">
                <h3 class="mb-2 font-semibold text-strong">{{ agent.name }}</h3>
                <p class="mb-1 text-muted">{{ agent.where }}</p>
                <pre class="overflow-x-auto rounded-lg border border-line bg-panel px-3 py-2 text-xs"><code>{{ agent.snippet }}</code></pre>
                <p v-if="agent.after" class="mt-1 text-muted">{{ agent.after }}</p>
            </section>

            <p class="text-xs text-faint">
                A new token replaces the old one: agents with the old token get 401. A token is valid for
                90 days; the limit is 60 requests per minute.
            </p>
        </div>
    </Modal>
</template>
