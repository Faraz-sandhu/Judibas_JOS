<script setup lang="ts">
import {computed,ref,onMounted,onBeforeUnmount} from 'vue';
const props=defineProps<{modelValue:string;categories:any[]}>();
const emit=defineEmits<{ 'update:modelValue':[value:string] }>();
const open=ref(false),search=ref(''),root=ref<HTMLElement>();
const options=computed(()=>props.categories.filter(c=>(c.active||c.path===props.modelValue)&&c.path.toLowerCase().includes(search.value.toLowerCase())));
function choose(value:string){emit('update:modelValue',value);open.value=false;search.value='';}
function outside(e:PointerEvent){if(!root.value?.contains(e.target as Node))open.value=false;}
onMounted(()=>document.addEventListener('pointerdown',outside));onBeforeUnmount(()=>document.removeEventListener('pointerdown',outside));
</script>
<template><div ref="root" class="ims-category-select" @keydown.esc="open=false"><button type="button" :aria-expanded="open" aria-label="Choose item category" @click="open=!open">{{modelValue||'Uncategorized'}} <span aria-hidden="true">⌄</span></button><div v-if="open" class="ims-category-options"><input v-model="search" type="search" placeholder="Search categories…" aria-label="Search categories"><div role="listbox" aria-label="Item categories"><button type="button" role="option" :aria-selected="!modelValue" @click="choose('')">Uncategorized</button><button v-for="c in options" :key="c.id" type="button" role="option" :aria-selected="modelValue===c.path" @click="choose(c.path)">{{c.path}}</button><p v-if="!options.length">No matching categories.</p></div></div></div></template>
<style scoped>.ims-category-select{position:relative}.ims-category-select>button{width:100%;display:flex;justify-content:space-between;text-align:left;min-height:40px}.ims-category-options{position:absolute;left:0;right:0;top:calc(100% + 5px);z-index:10;padding:8px;border:1px solid var(--line);border-radius:9px;background:var(--bg);box-shadow:0 12px 30px #0003}.ims-category-options [role=listbox]{max-height:210px;overflow:auto;margin-top:6px}.ims-category-options button{display:block;width:100%;text-align:left;border:0;margin:2px 0}.ims-category-options [aria-selected=true]{background:#8067ef22;color:#8067ef}</style>
