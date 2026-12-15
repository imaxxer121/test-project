<script setup>
import { ref } from 'vue';
import Modal from './Modal.vue';

const props = defineProps({ active: Boolean, account: String, busy: Boolean, error: String });
const emit = defineEmits(['cancel', 'open']);
const input = ref(null);

function prepare() {
    input.value.value = props.account;
    input.value.select();
}
</script>

<template>
    <Modal id="choose-account" aria-labelledby="choose-account-title" :active="active" :busy="busy"
        @cancel="emit('cancel')" @opened="prepare">
        <form id="account-form" @submit.prevent="emit('open', input.value.trim())">
            <h2 id="choose-account-title">Switch support account</h2>
            <label>Support account
                <input name="account" ref="input" pattern="[a-z0-9\-]{1,64}" maxlength="64" autocomplete="off" required autofocus>
            </label>
            <p class="form-error" id="account-error" role="alert" :hidden="!error">{{ error }}</p>
            <div class="actions">
                <button type="button" id="cancel-account" class="control" :disabled="busy" @click="emit('cancel')">Cancel</button>
                <button type="submit" id="apply-account" class="mainact" :disabled="busy">Open account</button>
            </div>
        </form>
    </Modal>
</template>
