<script setup>
import { computed } from 'vue';
import { timestamp } from '../presentation.js';

const props = defineProps({ value: String, compact: Boolean });
const time = computed(() => timestamp(props.value));
</script>

<template>
    <time v-if="time" class="mono" :datetime="time.iso"
        :title="compact ? time.full : null" :aria-label="compact ? time.full : null"
    >{{ compact ? time.short : time.full }}</time>
    <span v-else>—</span>
</template>
