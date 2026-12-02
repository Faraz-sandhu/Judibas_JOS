<script setup lang="ts">
import {inject,ref,onBeforeUnmount,type Ref} from 'vue';
const props=defineProps<{title:string;busy?:boolean}>();
const design=inject<Ref<string>>('accountingDesign',ref('classic'));
const leaving=ref(false);let closeTimer:ReturnType<typeof setTimeout>|undefined;
function close(){if(props.busy||leaving.value)return;if(design.value!=='refreshed'||matchMedia('(prefers-reduced-motion: reduce)').matches){emit('close');return;}leaving.value=true;closeTimer=setTimeout(()=>{leaving.value=false;emit('close');},130);}
onBeforeUnmount(()=>clearTimeout(closeTimer));
const emit=defineEmits(['close']);
</script>
<template><section class="ac-document ac-dialog" :class="{'ac-ui-leaving':leaving}" :aria-label="title"><header class="ac-document-heading"><div class="ac-document-title"><span class="ac-document-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M7 3h8l4 4v14H5V3h2m8 0v5h4M8 12h8M8 16h5"/></svg></span><div><span class="eyebrow">ACCOUNTING DOCUMENT</span><h2>{{title}}</h2></div></div><button type="button" class="button" :disabled="busy" aria-label="Close document" @click="close">&larr; Back to records</button></header><div class="ac-document-body"><slot/></div></section></template>

<style>.ac-document-mark{display:none}</style>
