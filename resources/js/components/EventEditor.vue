<script setup>
import { computed, ref, watch } from 'vue';
import { statuses } from '../presentation.js';
import Modal from './Modal.vue';

const props = defineProps({ active: Boolean, account: String, record: Object, busy: Boolean, error: String });
const emit = defineEmits(['cancel', 'save']);
const form = ref(null);
const status = ref('');

const statusDescriptions = {
    pending: 'Queue the saved event for background processing.',
    failed: 'Hold this event for review. It will stay failed until an operator acts.',
    processed: 'Record the demo payment now and queue its notification if enabled. This is final.',
};

const options = computed(() => Object.keys(statusDescriptions).filter(key => key !== props.record?.status));
const context = computed(() => props.record
    ? props.record.event_id + ' · Currently ' + props.record.status
    : props.account + ' · payment.succeeded · Demo only');

watch(() => props.active, active => {
    if (!active) return;
    form.value.reset();
    status.value = options.value[0];
});

function focusField() {
    const fields = form.value.elements;
    if (props.record) fields.status.focus();
    else {
        fields.event_id.value = 'demo_' + crypto.randomUUID().replaceAll('-', '').slice(0, 12);
        fields.event_id.select();
    }
}

watch(() => props.error, error => {
    if (props.active && error && !props.record) form.value.elements.event_id.focus();
});

function save() {
    const fields = Object.fromEntries(new FormData(form.value));
    if (!props.record) fields.amount_cents = Number(fields.amount_cents);
    emit('save', fields);
}
</script>

<template>
    <Modal id="event-editor" aria-labelledby="editor-title" :active="active" :busy="busy"
        @cancel="emit('cancel')" @opened="focusField">
        <form id="event-form" ref="form" @submit.prevent="save">
            <h2 id="editor-title">{{ record ? 'Change status' : 'New event' }}</h2>
            <p class="soft" id="editor-context">{{ context }}</p>
            <fieldset id="payment-fields" :hidden="!!record" :disabled="!!record">
                <label>Event ID
                    <input name="event_id" required maxlength="76" pattern="demo_[a-z0-9_\-]+" autocomplete="off" spellcheck="false" aria-describedby="event-format">
                    <small class="soft" id="event-format">Start with demo_ and use lowercase letters, digits, _ or -.</small>
                </label>
                <div class="amount-fields">
                    <label>Amount in cents
                        <input type="number" name="amount_cents" required value="1200" min="1" max="100000000" step="1" inputmode="numeric">
                    </label>
                    <label>Currency
                        <select name="currency"><option>USD</option><option>EUR</option><option>GBP</option></select>
                    </label>
                </div>
            </fieldset>
            <label><span id="status-label">{{ record ? 'New status' : 'Initial status' }}</span>
                <select name="status" v-model="status" aria-describedby="status-note" required>
                    <option v-for="key in options" :key="key" :value="key">{{ statuses[key] }}</option>
                </select>
            </label>
            <p id="status-note" class="soft" aria-live="polite">{{ statusDescriptions[status] }}</p>
            <p class="form-error" id="editor-error" role="alert" :hidden="!error">{{ error }}</p>
            <div class="actions">
                <button type="button" class="control" id="cancel-editor" :disabled="busy" @click="emit('cancel')">Cancel</button>
                <button type="submit" class="mainact" id="save-event" :disabled="busy">{{ record ? 'Change status' : 'Create event' }}</button>
            </div>
        </form>
    </Modal>
</template>
