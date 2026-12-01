<script setup lang="ts">
import AccountingSelect from './AccountingSelect.vue';
defineProps<{modelValue?:string|null}>();
defineEmits<{ 'update:modelValue':[value:string] }>();
</script>
<template><label>Payment method<AccountingSelect><select :value="modelValue||''" @change="$emit('update:modelValue',($event.target as HTMLSelectElement).value)"><option value="">Not specified</option><option value="cash">Cash</option><option value="cash_deposit">Cash deposit</option><option value="bank_transfer">Bank transfer</option><option value="bank_deposit">Bank deposit</option><option value="cheque">Cheque payment</option><option value="non_cash">Non-cash adjustment</option></select></AccountingSelect></label></template>
