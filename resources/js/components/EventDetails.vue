<script setup>
import { computed, ref, watch } from 'vue';
import { eventJson, eventNotice, statuses } from '../presentation.js';
import Activity from './Activity.vue';
import HttpLog from './HttpLog.vue';
import Icon from './Icon.vue';

const props = defineProps({
    detail: Object, selectedId: Number, missing: Boolean, actions: Object,
    locked: Boolean, queued: Boolean, status: String, tab: String,
});
const emit = defineEmits(['act', 'announce', 'back', 'tab', 'page']);
const panel = ref(null);
const identifier = ref(null);
const copyButton = ref(null);
const retry = ref(null);
const record = computed(() => props.detail?.data);
const json = computed(() => eventJson(record.value));
const notice = computed(() => eventNotice(record.value, props.status, props.queued));
const delivery = computed(() => {
    if (!record.value) return '';
    const labels = {pending: 'Sending…', delivered: 'Delivered', failed: 'Delivery failed'};
    const label = labels[record.value.delivery_status] ?? 'Not sent';
    return (record.value.archived_at ? 'Archived · ' : '') + 'HTTP · ' + label;
});
const placeholder = computed(() => {
    if (props.missing) return ['Event unavailable', 'Select another event or refresh to check again.'];
    if (props.selectedId) return ['Loading event', 'Fetching event activity.'];
    return ['Select an event', 'Its delivery and processing history will appear here.'];
});

watch(() => props.actions.retry, available => {
    if (!available && document.activeElement === retry.value) copyButton.value.focus({preventScroll: true});
});

async function copyId() {
    if (!record.value) return;
    try {
        await navigator.clipboard.writeText(record.value.event_id);
        emit('announce', 'Event ID copied');
    } catch {
        const range = document.createRange();
        range.selectNodeContents(identifier.value);
        window.getSelection()?.removeAllRanges();
        window.getSelection()?.addRange(range);
        emit('announce', 'Event ID selected for copying');
    }
}

function focusOnMobile() {
    if (!matchMedia('(max-width: 1000px)').matches) return;
    panel.value.focus({preventScroll: true});
    panel.value.scrollIntoView({block: 'start'});
}

defineExpose({ focusOnMobile });
</script>

<template>
    <section class="panel detail" id="detail" ref="panel" aria-label="Selected event" tabindex="-1">
        <div class="between">
            <h2 class="kicker">Event details</h2>
            <button class="control" id="back" type="button" :hidden="!selectedId" @click="emit('back')">Back to events</button>
        </div>
        <div class="empty detail-empty" id="selection" :hidden="!!record">
            <span class="iconbox neutral"><Icon name="inbox" /></span>
            <h2 id="selection-heading">{{ placeholder[0] }}</h2><p id="selection-message">{{ placeholder[1] }}</p>
        </div>
        <div id="selected" :hidden="!record">
            <div class="between head">
                <div class="flex title">
                    <h2 class="name mono" id="identifier" ref="identifier">{{ record?.event_id }}</h2>
                    <button class="ico" title="Copy event ID" aria-label="Copy event ID" id="copy" ref="copyButton" type="button" @click="copyId">
                        <Icon name="copy" />
                    </button>
                </div>
                <button class="mainact" id="retry" ref="retry" type="button" :hidden="!actions.retry" :disabled="locked"
                    @click="emit('act', 'retry')"><span><Icon name="reset" /></span>Retry processing</button>
            </div>
            <div class="flex subtitle">
                <span id="badge" class="pill" :class="status">{{ statuses[status] }}</span>
                <span id="event-type" class="mono">{{ record?.type }}</span>
            </div>
            <div id="notice" class="notice" :class="status">
                <span id="notice-icon"><Icon :name="notice[0]" /></span>
                <div>
                    <strong id="notice-title">{{ notice[1] }}</strong><p id="notice-message">{{ notice[2] }}</p>
                    <code id="notice-code" :hidden="status !== 'failed' || !record?.last_error">{{ record?.last_error }}</code>
                </div>
            </div>
            <div class="delivery-actions">
                <span id="delivery-status" role="status" class="soft" :class="{ 'form-error': record?.delivery_status === 'failed' }">{{ delivery }}</span>
                <button class="control" type="button" id="change-status" :hidden="!actions.changeStatus" :disabled="locked" @click="emit('act', 'changeStatus')">Change status</button>
                <button class="control" type="button" id="redeliver" :hidden="!actions.redeliver" :disabled="locked" @click="emit('act', 'redeliver')">Redeliver</button>
                <button class="control" type="button" id="archive" :hidden="!actions.archive" :disabled="locked" @click="emit('act', 'archive')">Archive</button>
                <button class="control" type="button" id="restore" :hidden="!actions.restore" :disabled="locked" @click="emit('act', 'restore')">Restore</button>
            </div>
            <div class="tabs" aria-label="Event data">
                <button type="button" data-tab="activity" :aria-pressed="tab === 'activity'" aria-controls="activity" @click="emit('tab', 'activity')">
                    <span><Icon name="history" /></span>Activity
                </button>
                <button type="button" data-tab="http" :aria-pressed="tab === 'http'" aria-controls="http" @click="emit('tab', 'http')">HTTP log</button>
                <button type="button" data-tab="json" :aria-pressed="tab === 'json'" aria-controls="raw" @click="emit('tab', 'json')">
                    <span><Icon name="code" /></span>Event JSON
                </button>
            </div>
            <Activity :hidden="tab !== 'activity'" :pages="detail?.activity" @page="emit('page', 'activityPage', $event)" />
            <HttpLog :hidden="tab !== 'http'" :pages="detail?.http" @page="emit('page', 'httpPage', $event)" />
            <div id="raw" :hidden="tab !== 'json'"><p class="soft">Support API fields only</p><pre id="json" tabindex="0">{{ json }}</pre></div>
        </div>
    </section>
</template>
