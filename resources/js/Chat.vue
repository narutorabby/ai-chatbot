<script setup>
import { computed, nextTick, onMounted, ref } from 'vue';

const props = defineProps({ messages: Array, enabled: Boolean, needsHuman: Boolean, resolved: Boolean });
const transcript = ref(props.messages);
const needsHuman = ref(props.needsHuman);
const resolved = ref(props.resolved);
const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
const draft = ref('');
const sending = ref(false);
const error = ref('');
const pending = ref(null);
const messageList = ref(null);

const unanswered = computed(() => {
    if (needsHuman.value) return null;

    const last = transcript.value.at(-1);
    return last?.role === 'customer' ? { message: last.body, turn_id: last.turn_id } : null;
});
const retry = computed(() => pending.value ?? unanswered.value);
const canSend = computed(() => !resolved.value && (props.enabled || needsHuman.value));
const messageLabels = { customer: 'You', assistant: 'Trailcase assistant', support: 'Trailcase support' };

async function scrollToLatest() {
    await nextTick();
    if (messageList.value) messageList.value.scrollTop = messageList.value.scrollHeight;
}

onMounted(scrollToLatest);

async function send(turn) {
    if (sending.value || !canSend.value) return;

    sending.value = true;
    error.value = '';
    pending.value = turn;

    try {
        const response = await fetch('/chat/messages', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify(turn),
        });
        const data = await response.json();
        if (data.messages) transcript.value = data.messages;
        if (typeof data.needsHuman === 'boolean') needsHuman.value = data.needsHuman;
        if (typeof data.resolved === 'boolean') resolved.value = data.resolved;
        if (!response.ok) throw new Error(data.message || 'Could not send the message.');
        pending.value = null;
    } catch (failure) {
        error.value = failure instanceof SyntaxError || failure instanceof TypeError
            ? 'Connection interrupted. Try sending again.'
            : failure.message;
    } finally {
        sending.value = false;
        scrollToLatest();
    }
}

function submit() {
    if (!draft.value.trim() || sending.value || retry.value) return;
    const turn = { message: draft.value.trim(), turn_id: crypto.randomUUID() };
    draft.value = '';
    send(turn);
}

function assistantTextParts(text) {
    return text.split(/\*\*([^*\n]+)\*\*/g);
}
</script>

<template>
    <main class="min-h-screen bg-stone-100 px-4 py-8 text-stone-900 sm:py-14">
        <div class="mx-auto max-w-3xl">
            <header class="mb-8">
                <p class="mb-2 text-sm font-semibold text-emerald-800">Trailcase</p>
                <h1 class="text-4xl font-semibold tracking-tight sm:text-5xl">Customer support</h1>
                <p class="mt-3 text-sm text-stone-600">Demo store. Please use fictional details in this chat.</p>
            </header>

            <section aria-label="Support chat" class="overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-sm">
                <div ref="messageList" role="log" aria-label="Conversation" class="flex h-[min(55vh,30rem)] flex-col gap-4 overflow-y-auto p-5 sm:p-7">
                    <p v-if="!transcript.length" class="my-auto text-center text-stone-600">Try asking how long you have to request a return.</p>
                    <div v-for="message in transcript" :key="message.id"
                        :class="message.role === 'customer' ? 'self-end bg-emerald-900 text-white' : 'self-start bg-stone-100'"
                        class="max-w-[90%] rounded-2xl px-4 py-3 sm:max-w-[75%]">
                        <p class="mb-1 text-xs font-semibold">{{ messageLabels[message.role] }}</p>
                        <p class="whitespace-pre-wrap break-words text-sm leading-6">
                            <template v-if="message.role === 'assistant'">
                                <template v-for="(part, index) in assistantTextParts(message.body)" :key="index"><strong v-if="index % 2">{{ part }}</strong><template v-else>{{ part }}</template></template>
                            </template>
                            <template v-else>{{ message.body }}</template>
                        </p>
                        <details v-if="message.source" class="mt-2 text-xs text-emerald-900">
                            <summary class="cursor-pointer font-semibold">Source consulted · {{ message.source.title }}</summary>
                            <p class="mt-2 leading-5">{{ message.source.body }}</p>
                        </details>
                    </div>
                    <p v-if="sending" class="text-sm text-stone-600">Waiting for a reply…</p>
                </div>

                <div class="border-t border-stone-200 p-4 sm:p-6">
                    <p v-if="resolved" role="status" class="mb-3 text-sm font-semibold text-emerald-900">Conversation resolved</p>
                    <p v-else-if="needsHuman" role="status" class="mb-3 text-sm font-semibold text-emerald-900">Marked for human support. Refresh to check for a reply.</p>
                    <p v-else-if="!enabled" class="mb-3 text-sm text-amber-900">Set an API key for the configured provider to enable chat.</p>
                    <p v-if="error" role="alert" class="mb-3 text-sm text-red-800">{{ error }}</p>
                    <button v-if="canSend && retry && !sending" type="button" class="mb-3 rounded-lg border px-3 py-2 text-sm font-semibold"
                        @click="send(retry)">Retry message</button>
                    <form v-if="resolved" action="/chat/new" method="post">
                        <input type="hidden" name="_token" :value="csrfToken">
                        <button class="rounded-xl bg-emerald-900 px-5 py-2.5 text-sm font-semibold text-white">Start a new chat</button>
                    </form>
                    <form v-else class="flex items-end gap-2" @submit.prevent="submit">
                        <label for="message" class="sr-only">Your message</label>
                        <textarea id="message" v-model="draft" rows="2" maxlength="1000" :disabled="!canSend || !!retry"
                            placeholder="Write a message…" class="min-w-0 flex-1 resize-y rounded-xl border border-stone-300 px-3 py-2 text-sm focus:border-emerald-800 focus:outline-emerald-800"></textarea>
                        <button type="submit" :disabled="!canSend || sending || !!retry || !draft.trim()"
                            class="rounded-xl bg-emerald-900 px-5 py-2.5 text-sm font-semibold text-white disabled:opacity-45">Send</button>
                    </form>
                </div>
            </section>
        </div>
    </main>
</template>
