<script setup>
import { computed, ref, watch } from 'vue';
import { statuses } from '../presentation.js';
import Icon from './Icon.vue';
import Pager from './Pager.vue';
import Timestamp from './Timestamp.vue';

const props = defineProps({
    summary: Object, events: Object, selectedId: Number, query: String, status: String, recovered: Boolean, loading: Boolean,
});
const emit = defineEmits(['filter', 'select', 'page']);
const list = ref(null);
const search = ref(null);
const draft = ref(props.query);
watch(() => props.query, query => { draft.value = query; });
const counts = computed(() => props.summary?.counts);
const total = computed(() => {
    const data = counts.value;
    return data ? data.processed + data.pending + data.failed : 0;
});
const ring = computed(() => {
    if (!total.value) return '';
    const processed = 100 * counts.value.processed / total.value;
    const pending = processed + 100 * counts.value.pending / total.value;
    return `conic-gradient(#15a780 0 ${processed}%, #e6a024 ${processed}% ${pending}%, #e25669 ${pending}% 100%)`;
});
const pages = computed(() => props.events?.meta);
const filtered = computed(() => Boolean(props.query || props.status));
const emptyHeading = computed(() => {
    if (props.status === 'failed' && props.recovered) return 'No failed events in this view';
    return filtered.value ? 'No matching events' : 'No events yet';
});
const emptyMessage = computed(() => {
    if (!filtered.value) return 'New deliveries will appear here.';
    return props.selectedId ? 'The selected event is still open in the details panel.' : 'Check the exact event ID or clear your filters.';
});

function filter(query, status) {
    draft.value = query;
    emit('filter', query, status);
}

function back() {
    const active = list.value.querySelector('[aria-pressed="true"]');
    (active ?? search.value).focus();
    list.value.scrollIntoView({block: 'start'});
}

defineExpose({ back });
</script>

<template>
    <div class="stack">
        <section class="panel overview" aria-label="All account events">
            <button type="button" class="stat all" data-status="" :aria-pressed="!status" @click="filter('', '')">
                <span class="ring" id="ring" aria-hidden="true" :style="{ background: ring }"></span>
                <span class="stat-label"><span>All events</span><strong id="count-all">{{ counts ? total : '—' }}</strong></span>
            </button>
            <button v-for="(label, key) in statuses" :key="key" type="button" class="stat" :class="key"
                :data-status="key" :aria-pressed="status === key" @click="filter('', key)">
                <span><i aria-hidden="true"></i>{{ label }}</span><strong :id="'count-' + key">{{ counts?.[key] ?? '—' }}</strong>
            </button>
        </section>
        <section class="panel" id="list" ref="list" aria-labelledby="events-title" :aria-busy="loading || null">
            <div class="between tools">
                <h2 id="events-title">Events</h2>
                <form class="filters" id="filters" @submit.prevent="filter(search.value.trim(), status)">
                    <div class="search">
                        <span><Icon name="search" /></span>
                        <input id="query" ref="search" type="search" maxlength="80" aria-label="Exact event ID"
                            placeholder="Exact event ID" autocomplete="off" v-model="draft"
                            @input="!$event.target.value && query && filter('', status)">
                        <button type="submit" aria-label="Search" title="Search"><Icon name="enter" /></button>
                    </div>
                    <select id="status" aria-label="Processing status" :value="status" @change="filter(query, $event.target.value)">
                        <option value="">All statuses</option>
                        <option v-for="(label, key) in statuses" :key="key" :value="key">{{ label }}</option>
                        <option value="archived">Archived{{ summary ? ' (' + summary.archived + ')' : '' }}</option>
                    </select>
                    <button id="clear" class="control" type="button" aria-label="Clear filters" title="Clear filters"
                        :hidden="!filtered" @click="filter('', ''); search.focus()"><Icon name="cross" /></button>
                </form>
            </div>
            <table aria-label="Events">
                <thead>
                    <tr>
                        <th scope="col">Event ID</th><th scope="col" class="evtype">Type</th>
                        <th scope="col" class="received">Received · UTC</th>
                        <th scope="col">Status</th><th scope="col" aria-label="Open"></th>
                    </tr>
                </thead>
                <tbody id="rows">
                    <tr v-for="event in events?.data" :key="event.id" :data-active="selectedId === event.id" @click="emit('select', event.id)">
                        <td>
                            <button type="button" class="id mono event-id" :title="event.event_id"
                                :data-event-id="event.id" :aria-pressed="selectedId === event.id">{{ event.event_id }}</button>
                        </td>
                        <td class="evtype">{{ event.type }}</td>
                        <td class="received"><Timestamp :value="event.received_at" compact /></td>
                        <td><span class="pill" :class="event.status">{{ statuses[event.status] ?? 'Unknown' }}</span></td>
                        <td><Icon name="arrow" /></td>
                    </tr>
                </tbody>
            </table>
            <div id="empty" class="empty" :hidden="!events || events.data.length > 0">
                <h2 id="empty-heading">{{ emptyHeading }}</h2><p id="empty-message">{{ emptyMessage }}</p>
            </div>
            <div class="between foot">
                <span id="total">{{ pages?.from ? `${pages.from}–${pages.to} of ${pages.total} events` : '0 events' }}</span>
                <Pager :pages="pages" @change="emit('page', $event)" />
            </div>
        </section>
    </div>
</template>
