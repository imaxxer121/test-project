<script>
const paths = {
    plus: 'M12 4v16M4 12h16',
    box: 'M3 6.5 12 2l9 4.5V17l-9 5-9-5ZM3 6.5 12 12l9-5.5M12 12v10M7 4.5l9 5',
    video: 'M4 5h10q2 0 2 2v10q0 2-2 2H4q-2 0-2-2V7q0-2 2-2ZM16 10l6-4v12l-6-4',
    refresh: 'M20 10a8 8 0 0 0-14-4L3 9m0-5v5h5m-4 5a8 8 0 0 0 14 4l3-3m0 5v-5h-5',
    reset: 'M3 5v5h5M3 10a9 9 0 1 1 1 7',
    moon: 'M21 14A9 9 0 0 1 10 3a9.1 9.1 0 1 0 11 11Z',
    sun: 'M16 12a4 4 0 1 1-8 0 4 4 0 0 1 8 0M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5',
    search: 'M17 10a7 7 0 1 1-14 0 7 7 0 0 1 14 0Zm-2 5 6 6',
    enter: 'M20 5v10H4m5-5-5 5 5 5',
    copy: 'M9 9h12v12H9ZM15 5V3H3v12h2',
    arrow: 'm9 6 6 6-6 6',
    history: 'M3 5v5h5M3 10a9 9 0 1 1 1 7M12 7v5l3 2',
    code: 'm7 6-6 6 6 6m10-12 6 6-6 6M14 4l-4 16',
    alert: 'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0ZM12 7v6m0 4v-.5',
    cross: 'M6 6l12 12M6 18 18 6',
    done: 'm4 12 5 5L20 6',
    inbox: 'M3 12l3-8h12l3 8v8H3ZM3 12h5l2 3h4l2-3h5',
    clock: 'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0ZM12 7v5l3 2',
};
</script>

<script setup>
defineProps({ name: { type: String, required: true } });
</script>

<template>
    <svg viewBox="0 0 24 24" aria-hidden="true"><path :d="paths[name]" /></svg>
</template>
