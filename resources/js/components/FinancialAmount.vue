<script setup lang="ts">
import {computed} from 'vue';
import {financialDisplay} from './financialDisplay';
const props=defineProps<{formatted:string|number|null|undefined}>();
const display=computed(()=>financialDisplay(props.formatted));
</script>
<template><span class="financial-amount" :class="{'financial-amount-negative':display.negative}">{{display.text}}</span></template>
<style scoped>.financial-amount{font-variant-numeric:tabular-nums}.financial-amount-negative{color:#bc2f35!important}:global([data-theme="dark"] .financial-amount-negative){color:#ff8585!important}@media print{.financial-amount-negative{color:#bc2f35!important;print-color-adjust:exact;-webkit-print-color-adjust:exact}}</style>
