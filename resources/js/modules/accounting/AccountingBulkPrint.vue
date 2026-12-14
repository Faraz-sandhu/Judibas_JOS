<script setup lang="ts">
import {vActionTooltip} from './actionTooltip';
import AccountingActionIcon from './AccountingActionIcon.vue';
import {ref,watch,computed} from 'vue';
import AccountingDateInput from './AccountingDateInput.vue';
import AccountingDialog from './AccountingDialog.vue';
import {useAccountingPermissions} from './permissions';
const props=defineProps<{company:number;rows:any[];csrf?:string;from?:string;to?:string;search?:string;status?:string;mark?:string;kind?:string;vouchers?:boolean}>();
const can=useAccountingPermissions(),opened=ref(false),selected=ref<number[]>([]);
const matches=ref<any[]|null>(null),fromDate=ref(''),toDate=ref(''),loading=ref(false),error=ref('');
const printable=computed(()=>(matches.value??props.rows).filter(j=>can(({cash_receipt:'cash_receipts',cash_payment:'cash_payments',bank_receipt:'bank_receipts',bank_payment:'bank_payments',expense:'expense_vouchers',income:'income_vouchers'} as Record<string,string>)[j.kind]+'.print')||(!['cash_receipt','cash_payment','bank_receipt','bank_payment','expense','income'].includes(j.kind)&&can('journals.print'))));
watch(()=>props.company,()=>{opened.value=false;selected.value=[];});
watch([fromDate,toDate],()=>{selected.value=[];error.value='';},{flush:'sync'});
function open(){matches.value=null;error.value='';fromDate.value=props.from||'';toDate.value=props.to||'';selected.value=printable.value.map(r=>r.id);opened.value=true;}
async function find(){loading.value=true;error.value='';try{const params=new URLSearchParams({company_id:String(props.company),print_selection:'1',from:fromDate.value,to:toDate.value,search:props.search||'',status:props.status||'',mark:props.mark||''});if(props.vouchers||props.rows.some(r=>['cash_receipt','cash_payment','bank_receipt','bank_payment','expense','income','contra'].includes(r.kind)))params.set('vouchers','1');if(props.kind)params.set('kind',props.kind);const response=await fetch('/accounting/api/journals?'+params,{headers:{Accept:'application/json'}});const data=await response.json();if(!response.ok)throw Error(Object.values(data.errors||{}).flat().join(' ')||data.message);matches.value=data.entries;selected.value=printable.value.map(r=>r.id);}catch(e){error.value=(e as Error).message;}finally{loading.value=false;}}

const csrfToken=computed(()=>props.csrf||document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content||'');

</script>
<template>
<button v-if="printable.length||['journals','cash_receipts','cash_payments','bank_receipts','bank_payments','expense_vouchers','income_vouchers'].some(group=>can(group+'.print'))" type="button" v-action-tooltip class="button ac-icon-action" title="Bulk print vouchers" aria-label="Bulk print vouchers" @click="open"><AccountingActionIcon name="bulk-print"/></button>
<AccountingDialog v-if="opened" title="Print vouchers" subtitle="Select current-page vouchers or load matching vouchers across all pages." dialog-class="ac-bulk-print-dialog" @close="opened=false">
<form class="ac-filters" @submit.prevent="find"><label>From<AccountingDateInput v-model="fromDate"/></label><label>To<AccountingDateInput v-model="toDate" :min="fromDate||undefined"/></label><button class="button" :disabled="loading">{{loading?'Loading...':'Find across all pages'}}</button></form><p v-if="error" role="alert" class="notice admin-error">{{error}}</p><div class="ac-print-selection-bar"><label><input type="checkbox" :checked="selected.length===printable.length" :indeterminate="selected.length>0&&selected.length<printable.length" @change="selected=selected.length===printable.length?[]:printable.map(r=>r.id)">Select all</label><span>{{selected.length}} of {{printable.length}} selected</span></div>
<div class="ac-print-selection-list"><label v-for="j in printable" :key="j.id" class="ac-print-selection-row" :class="{'is-selected':selected.includes(j.id)}"><input type="checkbox" v-model="selected" :value="j.id"><span class="ac-print-voucher-info"><strong>{{j.number}}</strong><small>{{String(j.posting_date||'').slice(0,10).split('-').reverse().join('/')}}<template v-if="j.voucher_person"> &middot; {{j.voucher_person}}</template></small></span><span class="ac-print-voucher-amount">{{Number(j.total||0).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2})}}</span></label></div>
<footer class="ac-print-selection-footer"><button type="button" class="button" @click="opened=false">Cancel</button><form v-if="selected.length&&!loading" method="post" action="/accounting/vouchers/bulk-print" target="_blank"><input type="hidden" name="_token" :value="csrfToken"><input type="hidden" name="company_id" :value="company"><input type="hidden" name="ids_json" :value="JSON.stringify(selected)"><button class="button primary"><AccountingActionIcon name="print"/>Print selected ({{selected.length}})</button></form><button v-else type="button" class="button primary" disabled>Print selected</button></footer>
</AccountingDialog></template>
