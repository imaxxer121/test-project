<script setup>
import Modal from './Modal.vue';
import { actions } from '../useEventActions.js';

defineProps({ action: String, eventId: String, busy: Boolean });
defineEmits(['cancel', 'confirm']);
</script>

<template>
    <Modal id="confirm" aria-labelledby="retry-title" :active="!!action" :busy="busy" @cancel="$emit('cancel')">
        <form @submit.prevent="$emit('confirm')">
            <h2 id="retry-title">{{ actions[action]?.[0] }}?</h2>
            <p><code id="confirm-id">{{ action ? eventId : '' }}</code></p>
            <p id="confirm-description">{{ actions[action]?.[1] }}</p>
            <div class="actions">
                <button type="button" value="cancel" class="control" autofocus @click="$emit('cancel')">Cancel</button>
                <button id="confirm-action" :value="action" class="mainact" :disabled="busy">{{ actions[action]?.[0] }}</button>
            </div>
        </form>
    </Modal>
</template>
