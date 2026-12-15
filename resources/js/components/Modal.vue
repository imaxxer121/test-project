<script setup>
import { ref, watch } from 'vue';

const props = defineProps({ active: Boolean, busy: Boolean });
const emit = defineEmits(['cancel', 'opened']);
const dialog = ref(null);

watch(() => props.active, active => {
    if (active) {
        dialog.value.showModal();
        emit('opened');
    } else {
        dialog.value.close();
    }
}, {flush: 'post'});
</script>

<template>
    <dialog ref="dialog" @cancel.prevent="!busy && emit('cancel')">
        <slot />
    </dialog>
</template>
