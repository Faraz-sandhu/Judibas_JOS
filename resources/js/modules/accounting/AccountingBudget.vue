<script setup lang="ts">
import {computed,ref,onMounted,onBeforeUnmount} from 'vue';
import AccountingDateInput from './AccountingDateInput.vue';
import AccountingSelect from './AccountingSelect.vue';
import FinancialAmount from '../../components/FinancialAmount.vue';
import {useAccountingPermissions} from './permissions';
import {useAccountingAlerts} from './useAccountingAlerts';
import {connectAccountingNotifications} from './notificationRealtime';

type BudgetRow={id:number;parent_id:number|null;code:string;name:string;root_type:'Income'|'Expense';is_group:boolean;estimated:string;actual:string;remaining:string;variance:string};
type Scope=Record<string,string|number>;
const props=defineProps<{company:number;csrf?:string;editor?:boolean}>(),emit=defineEmits(['notice','report','add']);
const can=useAccountingPermissions(),today=new Date().toLocaleDateString('en-CA',{timeZone:'Asia/Karachi'});
const mode=ref<'month'|'custom'>('month'),month=ref(today.slice(0,7)),from=ref(today.slice(0,4)+'-01-01'),to=ref(today.slice(0,4)+'-12-31');
const data=ref<any>(null),busy=ref(false),error=ref(''),editing=ref(false),drafts=ref<Record<number,string>>({}),closed=ref<number[]>([]),applied=ref<Scope>({});
let stop:(()=>void)|undefined,generation=0;
function scope():Scope{return {company_id:props.company,...(mode.value==='month'?{month:month.value}:{from:from.value,to:to.value})};}
const filtersDirty=computed(()=>JSON.stringify(applied.value)!==JSON.stringify(scope()));
const validEstimate=(value:string)=>/^\d{1,10}(?:\.\d{1,2})?$/.test(value);
const invalidDrafts=computed(()=>editing.value&&Object.values(drafts.value).some(value=>!validEstimate(value)));
function cents(value:string):bigint{const text=String(value||'0'),negative=text.startsWith('-'),parts=text.replace(/^-/,'').split('.');return (BigInt(parts[0]||'0')*100n+BigInt((parts[1]||'').padEnd(2,'0')))*(negative?-1n:1n);}
function decimal(value:bigint):string{const absolute=value<0n?-value:value;return (value<0n?'-':'')+String(absolute/100n)+'.'+String(absolute%100n).padStart(2,'0');}
function money(value:string):string{const minor=cents(value),absolute=minor<0n?-minor:minor;return (minor<0n?'-':'')+(absolute/100n).toLocaleString('en-US')+'.'+String(absolute%100n).padStart(2,'0');}
async function request(selected:Scope,body?:any){
 const response=await fetch('/accounting/api/budget'+(!body?'?'+new URLSearchParams(Object.entries(selected).map(([key,value])=>[key,String(value)])):''),{method:body?'POST':'GET',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':props.csrf||''},body:body?JSON.stringify(body):undefined});
 const result=await response.json();if(!response.ok)throw Error(Object.values(result.errors||{}).flat().join(' ')||result.message);return result;
}
async function load(){
 if(mode.value==='month'&&!month.value){error.value='Select a budget month.';return;}
 const current=++generation,selected={...scope()};busy.value=true;error.value='';
 try{const result=await request(selected);if(current!==generation)return;data.value=result;applied.value=selected;drafts.value=Object.fromEntries(result.rows.filter((a:BudgetRow)=>!a.is_group).map((a:BudgetRow)=>[a.id,a.estimated]));editing.value=!!props.editor&&can('budget.manage');}
 catch(e){if(current===generation)error.value=(e as Error).message;}finally{if(current===generation)busy.value=false;}
}
function confirmLeave(){return window.confirm('Leave without saving your budget estimates?');}
function changePeriod(){
 const changed=editing.value&&data.value&&Object.entries(drafts.value).some(([id,value])=>value!==data.value.rows.find((a:BudgetRow)=>a.id===Number(id))?.estimated);
 if(changed&&!window.confirm('Discard unsaved estimates and change the budget period?')){mode.value=applied.value.month?'month':'custom';month.value=String(applied.value.month||month.value);from.value=String(applied.value.from||from.value);to.value=String(applied.value.to||to.value);return;}
 void load();
}
async function save(){
 if(busy.value||filtersDirty.value||invalidDrafts.value||!can('budget.manage'))return;
 busy.value=true;error.value='';
 try{await request(applied.value,{...applied.value,version:data.value.version,lines:Object.entries(drafts.value).map(([id,estimated])=>({account_id:Number(id),estimated}))});emit('notice','Budget saved for '+data.value.period_label+'.');await load();}
 catch(e){error.value=(e as Error).message;}finally{busy.value=false;}
}
const rows=computed<BudgetRow[]>(()=>{
 const all:BudgetRow[]=(data.value?.rows||[]).filter((a:BudgetRow)=>['Income','Expense'].includes(a.root_type));
 if(!editing.value)return all;
 const map=new Map(all.map(a=>[a.id,a])),totals=new Map<number,bigint>();
 for(const account of all.filter(a=>!a.is_group)){
  const draft=drafts.value[account.id]??'0.00',amount=validEstimate(draft)?cents(draft):0n,seen=new Set<number>();let node:BudgetRow|undefined=account;
  while(node&&!seen.has(node.id)){seen.add(node.id);totals.set(node.id,(totals.get(node.id)||0n)+amount);node=node.parent_id?map.get(node.parent_id):undefined;}
 }
 return all.map(a=>{const estimated=totals.get(a.id)||0n,remaining=estimated-cents(a.actual);return {...a,estimated:decimal(estimated),remaining:decimal(remaining),variance:decimal(a.root_type==='Income'?-remaining:remaining)};});
});
const summaries=computed(()=>['Income','Expense'].map(root=>{
 const leaves=rows.value.filter(a=>a.root_type===root&&!a.is_group),estimated=leaves.reduce((total,a)=>total+cents(a.estimated),0n),actual=leaves.reduce((total,a)=>total+cents(a.actual),0n),variance=root==='Income'?actual-estimated:estimated-actual;
 return {root,estimated:decimal(estimated),actual:decimal(actual),variance:decimal(variance)};
}));
const profit=computed(()=>{const income=summaries.value[0],expense=summaries.value[1],estimated=cents(income.estimated)-cents(expense.estimated),actual=cents(income.actual)-cents(expense.actual);return {estimated:decimal(estimated),actual:decimal(actual),variance:decimal(actual-estimated)};});
const tree=computed(()=>{const result:(BudgetRow&{depth:number})[]=[],all=rows.value,seen=new Set<number>();function walk(parent:number,depth:number){for(const a of all.filter(a=>a.parent_id===parent)){if(seen.has(a.id))continue;seen.add(a.id);result.push({...a,depth});if(!closed.value.includes(a.id))walk(a.id,depth+1);}}const ids=new Set(all.map(a=>a.id));for(const a of all.filter(a=>!a.parent_id||!ids.has(a.parent_id))){if(seen.has(a.id))continue;seen.add(a.id);result.push({...a,depth:0});if(!closed.value.includes(a.id))walk(a.id,1);}return result;});
function toggle(id:number){closed.value=closed.value.includes(id)?closed.value.filter(i=>i!==id):[...closed.value,id];}
useAccountingAlerts(error);
onMounted(()=>{void load();stop=connectAccountingNotifications(()=>props.csrf||'',event=>{if(!editing.value&&!busy.value&&!filtersDirty.value&&(!event||Number(event.company_id)===props.company))void load();},()=>{},'/accounting/api/realtime');});
onBeforeUnmount(()=>{generation++;stop?.();});
</script>

<template>
<section class="ac-budget-report">
 <div class="ac-section-heading"><div><h2>{{editor?'Add Budget':'Budget Report'}}</h2><p class="muted">{{editor?'Choose a month and enter estimated amounts against Income and Expense accounts. Group totals calculate automatically.':'Plan income and expenses, then compare them with posted transactions.'}}</p></div><div class="ac-budget-actions"><button v-if="editor" class="button" type="button" :disabled="busy" @click="(!editing||!Object.entries(drafts).some(([id,value])=>value!==data.rows.find((a:BudgetRow)=>a.id===Number(id))?.estimated)||confirmLeave())&&emit('report')">View budget report</button><button v-if="editing&&!editor" class="button" type="button" :disabled="busy" @click="load">Cancel edits</button><button v-if="can('budget.manage')&&data&&rows.length" class="button primary" type="button" :disabled="busy||filtersDirty||invalidDrafts" @click="editing?save():editing=true">{{busy?'Please wait...':editing?'Save budget':data.saved?'Edit estimates':'Add budget'}}</button></div></div>
 <form class="ac-filters ac-budget-filters" @submit.prevent="changePeriod">
  <label>Budget period<AccountingSelect><select v-model="mode" :disabled="busy||(editing&&!editor)" @change="changePeriod"><option value="month">Monthly</option><option value="custom">Custom date range</option></select></AccountingSelect></label>
  <label v-if="mode==='month'">Budget month<input v-model="month" type="month" required :disabled="busy||(editing&&!editor)" @change="changePeriod"></label>
  <template v-else><label>From<AccountingDateInput v-model="from" required :disabled="busy||(editing&&!editor)"/></label><label>To<AccountingDateInput v-model="to" required :min="from" :disabled="busy||(editing&&!editor)"/></label><button class="button" :disabled="busy||(editing&&!editor)">Apply period</button></template>
  <span v-if="busy" class="ac-budget-loading" role="status"><span class="ac-spinner"></span>Loading budget...</span>
 </form>
 <p v-if="error" class="notice admin-error" role="alert">{{error}}</p>
 <template v-if="data">
  <div class="ac-budget-period"><strong>{{data.period_label}}</strong><span>{{data.currency}} &middot; Income &amp; Expense accounts only</span><span v-if="editing" class="ac-budget-editing">Editing estimates</span></div>
  <p v-if="!data.saved" class="ac-budget-unsaved">No estimates saved for {{data.month?'this month':'this date range'}} yet. Monthly and custom-period budgets are saved separately.</p>
  <div class="ac-budget-summaries"><section v-for="summary in summaries" :key="summary.root" :aria-label="summary.root+' budget summary'"><h3>{{summary.root}}</h3><div class="ac-budget-metrics"><article><small>{{summary.root==='Income'?'Income target':'Expense budget'}}</small><strong><FinancialAmount :formatted="money(summary.estimated)"/></strong></article><article><small>{{summary.root==='Income'?'Actual income':'Actual expenses'}}</small><strong><FinancialAmount :formatted="money(summary.actual)"/></strong></article><article><small>{{summary.root==='Income'?'Above / (below) target':'Budget remaining'}}</small><strong><FinancialAmount :formatted="money(summary.variance)"/></strong></article></div></section><section class="ac-budget-profit" aria-label="Profit / Loss budget summary"><h3>Profit / Loss <small>Income minus Expense</small></h3><div class="ac-budget-metrics"><article><small>Estimated profit / (loss)</small><strong><FinancialAmount :formatted="money(profit.estimated)"/></strong></article><article><small>Actual profit / (loss)</small><strong><FinancialAmount :formatted="money(profit.actual)"/></strong></article><article><small>Above / (below) budget</small><strong><FinancialAmount :formatted="money(profit.variance)"/></strong></article></div></section></div>
  <p class="muted ac-budget-explainer">Actuals include posted period movements and reversals. Variance: income = actual minus target; expenses = budget minus actual. Negative values indicate a shortfall or overspend.</p>
  <div class="ac-table-wrap ac-budget-scroll"><table class="ac-finance-table"><thead><tr><th>Income / Expense account</th><th class="numeric">Estimated amount</th><th class="numeric">Actual amount</th><th class="numeric">Variance</th></tr></thead><tbody>
   <tr v-for="a in tree" :key="a.id" :class="{'ac-budget-group':a.is_group}"><td><div :style="{paddingLeft:(a.depth*22)+'px'}" class="ac-budget-node"><button v-if="a.is_group" class="button" type="button" :aria-expanded="!closed.includes(a.id)" :aria-label="'Toggle '+a.name" @click="toggle(a.id)">{{closed.includes(a.id)?'+':'\u2212'}}</button><span class="ac-budget-account"><small>{{a.code}}</small>{{a.name}}</span></div></td><td class="numeric"><template v-if="editing&&!a.is_group"><input v-model="drafts[a.id]" :disabled="busy" type="text" inputmode="decimal" maxlength="13" :aria-label="'Estimate for '+a.name" :aria-invalid="!validEstimate(drafts[a.id])"><small v-if="!validEstimate(drafts[a.id])" class="ac-budget-input-error">Use a non-negative amount with up to 2 decimals.</small></template><FinancialAmount v-else :formatted="money(a.estimated)"/></td><td class="numeric"><FinancialAmount :formatted="money(a.actual)"/></td><td class="numeric"><FinancialAmount :formatted="money(a.variance)"/></td></tr>
   <tr v-if="!tree.length"><td colspan="4">No Income or Expense accounts in this company. Add them in Chart of accounts.</td></tr>
  </tbody></table></div>
 </template>
</section>
</template>

<style scoped>
.ac-budget-actions{display:flex;gap:9px;flex-wrap:wrap}.ac-budget-filters{align-items:end}.ac-budget-filters input[type=month]{min-height:38px;min-width:180px;color-scheme:light dark}.ac-budget-period{display:flex;align-items:center;flex-wrap:wrap;gap:8px 16px;margin:18px 0 12px}.ac-budget-period>strong{font-size:16px}.ac-budget-period>span{color:var(--muted);font-size:12px}.ac-budget-period .ac-budget-editing{color:var(--accent,#7560ed);margin-left:auto}.ac-budget-unsaved{padding:12px 14px;border:1px solid var(--line);border-radius:9px;color:var(--muted);font-size:12px;line-height:1.6}.ac-budget-summaries{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin:16px 0}.ac-budget-summaries>section{border:1px solid var(--line);border-radius:12px;padding:16px;background:var(--panel,var(--bg))}.ac-budget-summaries h3{font-size:13px;margin:0 0 15px}.ac-budget-metrics{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px}.ac-budget-metrics article{display:grid;gap:7px;min-width:0}.ac-budget-metrics small{font-size:10px;line-height:1.5;color:var(--muted)}.ac-budget-metrics strong{font-size:17px;font-variant-numeric:tabular-nums;overflow-wrap:anywhere}.ac-budget-explainer{font-size:12px;line-height:1.7;margin-bottom:14px}.ac-budget-scroll{max-height:65vh;overflow:auto}.ac-budget-scroll table{min-width:650px}.ac-budget-node{display:flex;align-items:center;gap:8px;border-left:1px solid var(--line,#555)}.ac-budget-node .button{padding:0;width:24px;min-height:24px;flex-shrink:0}.ac-budget-group{font-weight:600}.ac-budget-account{display:flex;gap:12px;align-items:center}.ac-budget-account small{font-family:monospace;white-space:nowrap}.ac-budget-group td{background:color-mix(in srgb,var(--accent,#7560ed) 5%,transparent)}.numeric input{width:140px;text-align:right;font-variant-numeric:tabular-nums}.numeric input[aria-invalid=true]{border-color:#c64150}.ac-budget-input-error{display:block;color:light-dark(#ac293d,#ffadb8);font-size:10px;max-width:160px;white-space:normal;margin-top:5px}.ac-budget-scroll thead{position:sticky;top:0;background:var(--surface,#202020);z-index:1}.ac-budget-loading{display:flex;align-items:center;gap:8px;color:var(--muted);font-size:12px;padding-bottom:10px}
@media(max-width:900px){.ac-budget-summaries{grid-template-columns:1fr}}@media(max-width:480px){.ac-budget-filters label{min-width:0}.ac-budget-filters input[type=month]{min-width:0;width:100%;box-sizing:border-box}.ac-budget-metrics{grid-template-columns:1fr}.ac-budget-metrics article{display:flex;align-items:center;justify-content:space-between;gap:14px}.ac-budget-metrics strong{font-size:16px}.ac-budget-period .ac-budget-editing{margin-left:0}}
.ac-budget-summaries .ac-budget-profit{grid-column:1/-1;border-color:color-mix(in srgb,var(--ac-accent,#7560ed) 40%,var(--line));background:color-mix(in srgb,var(--ac-accent,#7560ed) 5%,var(--panel,var(--bg)))}.ac-budget-profit h3 small{font-size:11px;font-weight:400;color:var(--muted);margin-left:10px}
</style>
