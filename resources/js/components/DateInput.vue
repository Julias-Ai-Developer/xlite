<script setup lang="ts">
import { ref, watch } from 'vue';
import { formatDate, parseDisplayDate } from '@/lib/date';
const props = defineProps<{
    modelValue: string;
    id: string;
    required?: boolean;
    disabled?: boolean;
    class?: string;
}>();
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();
const display = ref(props.modelValue ? formatDate(props.modelValue) : '');
let lastEmitted = props.modelValue;
watch(
    () => props.modelValue,
    (value) => {
        if (value === lastEmitted) return;
        display.value = value ? formatDate(value) : '';
        lastEmitted = value;
    },
);
function onInput(event: Event) {
    const input = event.target as HTMLInputElement;
    const digits = input.value.replace(/\D/g, '').slice(0, 8);
    display.value =
        digits.slice(0, 2) +
        (digits.length > 2 ? '/' + digits.slice(2, 4) : '') +
        (digits.length > 4 ? '/' + digits.slice(4) : '');
    input.value = display.value;
    const parsed = parseDisplayDate(display.value);
    input.setCustomValidity(
        display.value && !parsed
            ? 'Enter a valid date in dd/mm/yyyy format.'
            : '',
    );
    lastEmitted = parsed ?? '';
    emit('update:modelValue', lastEmitted);
}
</script>
<template>
    <input
        :id="id"
        :value="display"
        type="text"
        inputmode="numeric"
        placeholder="dd/mm/yyyy"
        maxlength="10"
        :required="required"
        :disabled="disabled"
        :class="props.class"
        @input="onInput"
    />
</template>
