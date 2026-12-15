<script setup>
import Pager from './Pager.vue';
import Timestamp from './Timestamp.vue';

defineProps({ pages: Object });
defineEmits(['page']);

function result(row) {
    const status = row.status ? 'HTTP ' + row.status : row.error_code ? 'No response' : 'In progress';
    const duration = row.duration_ms == null ? '' : row.duration_ms + ' ms';
    return [status, duration, row.error_code].filter(Boolean).join(' · ');
}
</script>

<template>
    <div id="http">
        <ol id="http-log" aria-label="Most recent HTTP attempts first">
            <li v-if="pages && !pages.data.length" class="soft">No HTTP attempts recorded.</li>
            <li v-for="row in pages?.data" :key="row.attempt_id">
                <div class="between">
                    <strong>{{ row.direction === 'outbound' ? 'Outbound · Run ' + row.generation : 'Inbound' }} · Attempt {{ row.attempt }}</strong>
                    <Timestamp :value="row.created_at" />
                </div>
                <p :class="row.error_code ? 'form-error' : 'soft'">{{ result(row) }}</p>
                <code>{{ row.method }} {{ row.address }}</code>
                <small class="soft">Attempt ID · {{ row.attempt_id }}</small>
                <code>Request  {{ row.request_preview }}</code>
                <code>Response {{ row.response_preview ?? '—' }}</code>
            </li>
        </ol>
        <Pager section="http" :pages="pages" @change="$emit('page', $event)" />
    </div>
</template>
