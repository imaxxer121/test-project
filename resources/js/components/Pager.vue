<script setup>
import { computed } from 'vue';
import Icon from './Icon.vue';

const props = defineProps({ pages: Object, section: { type: String, default: 'events' } });
defineEmits(['change']);

const nested = computed(() => props.section !== 'events');
const prefix = computed(() => nested.value ? props.section + '-' : '');
const label = computed(() => props.section === 'http' ? 'HTTP' : props.section);
</script>

<template>
    <div class="pagination" :class="{ 'activity-pages': nested }" :id="nested ? prefix + 'pages' : null"
        :hidden="nested && (!pages || pages.last_page <= 1)">
        <button class="ico previous" :id="prefix + 'previous'" type="button" :aria-label="'Previous ' + label + ' page'"
            :disabled="!pages || pages.current_page <= 1" @click="$emit('change', pages.current_page - 1)">
            <Icon name="arrow" />
        </button>
        <span :id="prefix + 'page'" aria-live="polite">{{ pages ? 'Page ' + pages.current_page + ' of ' + pages.last_page : 'Page 1' }}</span>
        <button class="ico" :id="prefix + 'next'" type="button" :aria-label="'Next ' + label + ' page'"
            :disabled="!pages || pages.current_page >= pages.last_page" @click="$emit('change', pages.current_page + 1)">
            <Icon name="arrow" />
        </button>
    </div>
</template>
