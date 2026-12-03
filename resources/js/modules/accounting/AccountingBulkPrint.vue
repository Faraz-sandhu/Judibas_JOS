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
<template><button v-if="printable.length" type="button" v-action-tooltip class="button ac-icon-action" title="Bulk print" aria-label="Bulk print" @click="open"><AccountingActionIcon name="bulk-print"/></button><AccountingDialog v-if="opened" title="Bulk voucher printing" @close="opened=false"><p>Select vouchers from this page. Use the list filters to find other vouchers.</p><label class="ac-check"><input type="checkbox" :checked="selected.length===printable.length" @change="selected=selected.length===printable.length?[]:printable.map(r=>r.id)">Select all on this page</label><div style="max-height:340px;overflow:auto"><label v-for="j in printable" :key="j.id" class="ac-check" style="padding:10px 0"><input type="checkbox" v-model="selected" :value="j.id">{{j.number}} &middot; {{j.posting_date}} &middot; {{j.total}}</label></div><div class="ac-form-actions"><button type="button" class="button" @click="opened=false">Cancel</button><a v-if="selected.length" class="button primary" :href="url" target="_blank" rel="noopener" @click="opened=false">Print {{selected.length}} vouchers</a></div></AccountingDialog></template>
