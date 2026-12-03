<script setup lang="ts">
import {vActionTooltip} from './actionTooltip';
import AccountingActionIcon from './AccountingActionIcon.vue';
import {ref,watch,computed} from 'vue';
import AccountingDialog from './AccountingDialog.vue';
import {useAccountingPermissions} from './permissions';
const props=defineProps<{company:number;rows:any[]}>();
const can=useAccountingPermissions(),opened=ref(false),selected=ref<number[]>([]);
const printable=computed(()=>props.rows.filter(j=>can(({cash_receipt:'cash_receipts',cash_payment:'cash_payments',bank_receipt:'bank_receipts',bank_payment:'bank_payments',expense:'expense_vouchers',income:'income_vouchers'} as Record<string,string>)[j.kind]+'.print')||(!['cash_receipt','cash_payment','bank_receipt','bank_payment','expense','income'].includes(j.kind)&&can('journals.print'))));
watch(()=>props.company,()=>{opened.value=false;selected.value=[];});
function open(){selected.value=printable.value.map(r=>r.id);opened.value=true;}
const url=computed(()=>'/accounting/vouchers/bulk-print?'+new URLSearchParams({company_id:String(props.company)}).toString()+selected.value.map(id=>'&ids[]='+id).join(''));
</script>
<template>
<button v-if="printable.length" type="button" v-action-tooltip class="button ac-icon-action" title="Bulk print vouchers" aria-label="Bulk print vouchers" @click="open"><AccountingActionIcon name="bulk-print"/></button>
<AccountingDialog v-if="opened" title="Print vouchers" subtitle="Choose vouchers from the current page." dialog-class="ac-bulk-print-dialog" @close="opened=false">
<div class="ac-print-selection-bar"><label><input type="checkbox" :checked="selected.length===printable.length" :indeterminate="selected.length>0&&selected.length<printable.length" @change="selected=selected.length===printable.length?[]:printable.map(r=>r.id)">Select all</label><span>{{selected.length}} of {{printable.length}} selected</span></div>
<div class="ac-print-selection-list"><label v-for="j in printable" :key="j.id" class="ac-print-selection-row" :class="{'is-selected':selected.includes(j.id)}"><input type="checkbox" v-model="selected" :value="j.id"><span class="ac-print-voucher-info"><strong>{{j.number}}</strong><small>{{String(j.posting_date||'').slice(0,10).split('-').reverse().join('/')}}<template v-if="j.voucher_person"> &middot; {{j.voucher_person}}</template></small></span><span class="ac-print-voucher-amount">{{Number(j.total||0).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2})}}</span></label></div>
<footer class="ac-print-selection-footer"><button type="button" class="button" @click="opened=false">Cancel</button><a v-if="selected.length" class="button primary" :href="url" target="_blank" rel="noopener" @click="opened=false"><AccountingActionIcon name="print"/>Print selected ({{selected.length}})</a><button v-else type="button" class="button primary" disabled>Print selected</button></footer>
</AccountingDialog></template>
