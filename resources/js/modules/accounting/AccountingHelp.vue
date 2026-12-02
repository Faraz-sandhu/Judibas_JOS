<script setup lang="ts">
import {inject,ref,type Ref} from 'vue';
defineProps<{title?:string}>();
const design=inject<Ref<string>>('accountingDesign',ref('classic'));
</script>
<template><details v-if="design==='refreshed'" class="ac-help-disclosure"><summary>{{title||'How this works'}}</summary><div><slot/></div></details><p v-else class="ac-help"><slot/></p></template>
