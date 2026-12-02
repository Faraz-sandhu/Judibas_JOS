<script setup lang="ts">
import {inject,ref,onBeforeUnmount,type Ref} from 'vue';
import BaseDialog from '../../AdminDialog.vue';
defineOptions({inheritAttrs:false});
defineProps<{title:string;subtitle?:string;busy?:boolean;dialogClass?:string}>();
const emit=defineEmits<{close:[]}>();
const leaving=ref(false);let closeTimer:ReturnType<typeof setTimeout>|undefined;
function close(){if(leaving.value)return;if(design.value!=='refreshed'||matchMedia('(prefers-reduced-motion: reduce)').matches){emit('close');return;}leaving.value=true;closeTimer=setTimeout(()=>{leaving.value=false;emit('close');},130);}
onBeforeUnmount(()=>clearTimeout(closeTimer));
const design=inject<Ref<string>>('accountingDesign',ref('classic'));
</script>
<template><BaseDialog :title="title" :subtitle="subtitle" :busy="busy" v-bind="$attrs" @close="close" :dialog-class="[dialogClass,design==='refreshed'?'ac-refreshed-dialog':'',leaving?'ac-ui-leaving':''].filter(Boolean).join(' ')"><slot/></BaseDialog></template>
