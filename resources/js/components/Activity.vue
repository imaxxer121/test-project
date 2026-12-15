<script setup>
import { computed } from 'vue';
import Icon from './Icon.vue';
import Pager from './Pager.vue';
import Timestamp from './Timestamp.vue';

const props = defineProps({ pages: Object });
defineEmits(['page']);

const activities = {
    'manual_create:pending': ['pending', 'plus', 'Event created · Pending'],
    'manual_create:failed': ['failed', 'plus', 'Event created · Failed'],
    'manual_create:processed': ['processed', 'plus', 'Event created · Processed'],
    'manual_status:pending_to_failed': ['failed', 'alert', 'Status changed · Pending → Failed'],
    'manual_status:pending_to_processed': ['processed', 'done', 'Status changed · Pending → Processed'],
    'manual_status:failed_to_processed': ['processed', 'done', 'Status changed · Failed → Processed'],
    'manual_status:failed_to_pending': ['pending', 'history', 'Status changed · Failed → Pending'],
    'delivery:accepted': ['processed', 'inbox', 'Delivery accepted'],
    'delivery:duplicate': ['neutral', 'copy', 'Duplicate ignored'],
    'delivery:conflict': ['failed', 'alert', 'Delivery conflict'],
    'processing:retry_scheduled': ['pending', 'clock', 'Automatic retry scheduled'],
    'processing:failed': ['failed', 'alert', 'Processing failed'],
    'processing:processed': ['processed', 'done', 'Processing complete'],
    'notification:queued': ['neutral', 'clock', 'Notification queued'],
    'notification:delivered': ['processed', 'done', 'Notification delivered'],
    'notification:retry_scheduled': ['pending', 'clock', 'HTTP retry scheduled'],
    'notification:failed': ['failed', 'alert', 'Notification failed'],
    'redelivery:queued': ['accent', 'reset', 'Manual redelivery queued'],
    'archive:archived': ['neutral', 'box', 'Event archived'],
    'archive:restored': ['accent', 'reset', 'Event restored'],
    'manual_retry:queued': ['accent', 'reset', 'Manual retry queued'],
};

const rows = computed(() => (props.pages?.data ?? []).map(item => {
    const [tone, icon, title] = activities[item.kind + ':' + item.outcome] ?? ['neutral', 'history', 'Event activity'];
    const details = [
        item.generation && 'Run ' + item.generation,
        item.attempt && 'Attempt ' + item.attempt,
        item.error_code,
    ].filter(Boolean).join(' · ');
    return {tone, icon, title, details, time: item.created_at};
}));
</script>

<template>
    <div id="activity">
        <ol class="history" id="history" aria-label="Most recent activity first">
            <li v-if="pages && !rows.length" class="soft">No activity yet.</li>
            <li v-for="(row, index) in rows" :key="index">
                <span class="iconbox" :class="row.tone"><Icon :name="row.icon" /></span>
                <div class="logline">
                    <div class="between"><strong>{{ row.title }}</strong><Timestamp :value="row.time" /></div>
                    <small v-if="row.details">{{ row.details }}</small>
                </div>
            </li>
        </ol>
        <Pager section="activity" :pages="pages" @change="$emit('page', $event)" />
    </div>
</template>
