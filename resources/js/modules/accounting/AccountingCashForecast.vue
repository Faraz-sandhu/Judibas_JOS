<script setup lang="ts">
import {computed, ref, watch, onMounted, onBeforeUnmount, useId} from 'vue';
import FinancialAmount from '../../components/FinancialAmount.vue';
const props=defineProps<{opening:string|number;outlook:any;currency:string}>();
const selected=ref(0),chartHost=ref<HTMLElement|null>(null),chartWidth=ref(900);
const gradientId='forecast-area-'+useId().replace(/:/g,'');
let observer:ResizeObserver|undefined;
function inspect(event:MouseEvent){const svg=event.currentTarget as SVGSVGElement;const rect=svg.getBoundingClientRect();const px=(event.clientX-rect.left)*chartWidth.value/rect.width;selected.value=Math.max(0,Math.min(points.value.length-1,Math.round((px-68)/(chartWidth.value-90)*(points.value.length-1))));}
onMounted(()=>{observer=new ResizeObserver(entries=>{chartWidth.value=Math.max(280,Math.round(entries[0].contentRect.width));});if(chartHost.value)observer.observe(chartHost.value);});
onBeforeUnmount(()=>observer?.disconnect());
const money=(v:number)=>v.toLocaleString('en-PK',{minimumFractionDigits:2,maximumFractionDigits:2});
const date=(v:string)=>v.split('-').reverse().join('/');
const points=computed(()=>{let balance=Math.round(Number(props.opening||0)*100);return [{date:props.outlook.as_of,balance:balance/100,inflow:0,outflow:0},...props.outlook.days.map((day:any)=>{balance+=Math.round(Number(day.inflow)*100)-Math.round(Number(day.outflow)*100);return {...day,balance:balance/100,inflow:Number(day.inflow),outflow:Number(day.outflow)};})];});
watch(()=>props.outlook,()=>selected.value=0);
const extent=computed(()=>{const values=points.value.map(p=>p.balance);const low=Math.min(...values),high=Math.max(...values);const pad=Math.max((high-low)*.15,Math.abs(high)*.04,1);return {low:low-pad,high:high+pad};});
const x=(i:number)=>68+i*(chartWidth.value-90)/Math.max(points.value.length-1,1);
const y=(n:number)=>250-(n-extent.value.low)/(extent.value.high-extent.value.low)*225;
const path=computed(()=>points.value.map((p,i)=>(i?'L':'M')+x(i)+','+y(p.balance)).join(' '));
const active=computed(()=>points.value[selected.value]||points.value[0]);
const ticks=computed(()=>Array.from({length:4},(_,i)=>extent.value.low+(extent.value.high-extent.value.low)*i/3));
const compact=(n:number)=>new Intl.NumberFormat('en',{notation:'compact',maximumFractionDigits:1}).format(n);
const totalIn=computed(()=>points.value.reduce((n,p)=>n+Math.round(p.inflow*100),0)/100);
const totalOut=computed(()=>points.value.reduce((n,p)=>n+Math.round(p.outflow*100),0)/100);
</script>
<template>
<article class="ac-forecast">
 <header><div><p class="eyebrow">CASH PLANNING</p><h3>Cash flow forecast</h3><p class="muted">{{date(outlook.as_of)}} &ndash; {{date(outlook.to)}} &middot; {{currency}}</p></div><span class="ac-forecast-basis">Based on scheduled PDCs</span></header>
 <div class="ac-forecast-summary"><div><small>Opening position</small><strong><FinancialAmount :formatted="money(Number(opening))"/></strong></div><div><small>Expected receipts</small><strong><FinancialAmount :formatted="money(totalIn)"/></strong></div><div><small>Expected payments</small><strong><FinancialAmount :formatted="money(totalOut)"/></strong></div><div><small>Projected closing</small><strong><FinancialAmount :formatted="money(points[points.length-1].balance)"/></strong></div></div>
 <div ref="chartHost" class="ac-forecast-plot">
  <svg @mousemove="inspect" class="ac-forecast-chart" :viewBox="'0 0 '+chartWidth+' 290'" role="img" :aria-label="'PDC-based forecast. Projected closing '+money(points[points.length-1].balance)+' '+currency">
   <defs><linearGradient :id="gradientId" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="var(--ac-accent)" stop-opacity=".18"/><stop offset="100%" stop-color="var(--ac-accent)" stop-opacity=".01"/></linearGradient></defs><path :d="path+' L'+x(points.length-1)+',250 L'+x(0)+',250 Z'" :fill="'url(#'+gradientId+')'"/>
   <g v-for="tick in ticks" :key="tick"><line x1="68" :x2="chartWidth-22" :y1="y(tick)" :y2="y(tick)" class="ac-forecast-grid"/><text x="56" :y="y(tick)+4" text-anchor="end">{{compact(tick)}}</text></g>
   <line v-if="extent.low<=0&&extent.high>=0" x1="68" :x2="chartWidth-22" :y1="y(0)" :y2="y(0)" class="ac-forecast-zero"/>
   <path :d="path" class="ac-forecast-line"/><g v-for="(point,i) in points.filter((p:any,index:number)=>index===0||p.inflow||p.outflow)" :key="point.date"><circle :cx="x(points.indexOf(point))" :cy="y(point.balance)" r="3" class="ac-forecast-dot"/></g>
   <g v-for="(point,i) in points" :key="point.date"><circle :cx="x(i)" :cy="y(point.balance)" r="10" fill="transparent" @mouseenter="selected=i" @click="selected=i"><title>{{date(point.date)}}: {{money(point.balance)}} {{currency}}</title></circle><text v-if="i===0||i===points.length-1||(chartWidth>550&&i%7===0&&i<points.length-3)" :x="x(i)" y="277" text-anchor="middle">{{date(point.date).slice(0,5)}}</text></g>
   <line :x1="x(selected)" :x2="x(selected)" y1="20" y2="252" class="ac-forecast-guide"/><circle :cx="x(selected)" :cy="y(active.balance)" r="4" class="ac-forecast-dot"/>
  </svg>
  <div v-if="totalIn||totalOut" class="ac-forecast-reading"><label>As of <select v-model.number="selected" aria-label="Forecast date"><option v-for="(point,i) in points" :key="point.date" :value="i">{{date(point.date)}}</option></select></label><span>Projected balance <strong>{{currency}} <FinancialAmount :formatted="money(active.balance)"/></strong></span></div>
  <p v-else class="ac-forecast-flat-note">No scheduled PDC receipts or payments in this period. Projected balance stays at {{currency}} {{money(Number(opening))}}.</p>
 </div>
 <details class="ac-forecast-note"><summary>Forecast basis &amp; exclusions</summary><p>Starts with the posted cash and bank balance at {{date(outlook.as_of)}}. Includes outstanding PDCs dated after this date, assuming clearance on their cheque dates. Excludes overdue, due-today and bounced cheques, unscheduled invoices and other future income/expenses. This estimate creates no ledger entries.</p></details>
</article>
</template>
<style scoped>
.ac-forecast{border:1px solid var(--line);border-radius:12px;background:var(--rail);padding:18px 20px;margin:16px 0;min-width:0}
.ac-forecast header{display:flex;justify-content:space-between;gap:12px;align-items:start}.ac-forecast header p{margin:0;font-size:11px}.ac-forecast header h3{margin:5px 0 7px}.ac-forecast-basis{font-size:10px;color:var(--muted);background:var(--bg);border:1px solid var(--line);padding:5px 8px;border-radius:6px;white-space:nowrap}
.ac-forecast-summary{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px;margin:18px 0 12px;padding-bottom:14px;border-bottom:1px solid var(--line)}.ac-forecast-summary>div{min-width:0}.ac-forecast-summary>div+div{border-left:1px solid var(--line);padding-left:16px}.ac-forecast-summary small,.ac-forecast-inspect small{display:block;font-size:11px;color:var(--muted);margin-bottom:7px}.ac-forecast-summary strong{font-size:17px;overflow-wrap:anywhere;font-variant-numeric:tabular-nums}
.ac-forecast-plot{width:100%;min-width:0}.ac-forecast-chart{display:block;width:100%;height:205px}.ac-forecast-chart text{fill:var(--muted);font-size:11px}.ac-forecast-grid{stroke:var(--line)}.ac-forecast-zero{stroke:var(--muted);stroke-dasharray:4 5;opacity:.45}.ac-forecast-line{stroke:var(--ac-accent);stroke-width:2.5;fill:none;stroke-linejoin:round;stroke-linecap:round}.ac-forecast-guide{stroke:var(--ac-accent);stroke-dasharray:3 5;opacity:.3;pointer-events:none}.ac-forecast-dot{fill:var(--ac-accent);stroke:var(--rail);stroke-width:2;pointer-events:none}
.ac-forecast-inspect{display:grid;grid-template-columns:1fr 1fr 1fr 1.3fr;gap:16px;align-items:center;border-top:1px solid var(--line);padding-top:12px;margin-top:6px;font-size:12px}.ac-forecast-inspect label{font-size:11px;color:var(--muted)}.ac-forecast-inspect select{display:block;margin-top:6px;max-width:150px;font-size:12px;padding:6px 9px}.ac-forecast-inspect>div:last-child{text-align:right}.ac-forecast-inspect strong{font-variant-numeric:tabular-nums}
.ac-forecast-empty{display:flex;align-items:center;gap:14px;padding:16px;background:var(--bg);border:1px dashed var(--line);border-radius:9px}.ac-forecast-empty svg{width:30px;height:30px;flex:none;color:var(--ac-accent)}.ac-forecast-empty strong{font-size:13px}.ac-forecast-empty p{font-size:11px;color:var(--muted);line-height:1.7;margin:5px 0 0;max-width:700px}
.ac-forecast-note{font-size:10px;color:var(--muted);line-height:1.7;margin-top:12px}.ac-forecast-note summary{cursor:pointer}.ac-forecast-note p{margin:8px 0 0}
@media(max-width:650px){.ac-forecast{padding:14px}.ac-forecast header{flex-wrap:wrap}.ac-forecast-summary{grid-template-columns:1fr 1fr;gap:14px}.ac-forecast-summary>div+div{padding-left:0;border:0}.ac-forecast-summary strong{font-size:15px}.ac-forecast-inspect{grid-template-columns:1fr 1fr;gap:12px}.ac-forecast-inspect>div:last-child{text-align:left}.ac-forecast-empty{align-items:start;padding:12px}}
</style>

<style scoped>
.ac-forecast{padding:16px 18px}.ac-forecast header h3{font-size:15px}.ac-forecast-summary{margin:14px 0 6px;padding-bottom:12px}.ac-forecast-summary strong{font-size:15px}.ac-forecast-summary small{font-size:10px;margin-bottom:5px}.ac-forecast-chart{height:160px}.ac-forecast-reading{display:flex;justify-content:space-between;align-items:center;gap:12px;font-size:11px;color:var(--muted);padding-top:8px;border-top:1px solid var(--line)}.ac-forecast-reading label{display:flex;align-items:center;gap:8px}.ac-forecast-reading select{width:128px;font-size:11px;padding:5px 8px}.ac-forecast-reading strong{color:var(--text);margin-left:8px}.ac-forecast-flat-note{font-size:11px;color:var(--muted);line-height:1.6;margin:4px 0 0}.ac-forecast-note{margin-top:8px;font-size:10px}@media(max-width:650px){.ac-forecast-reading{align-items:start;flex-direction:column}.ac-forecast-chart{height:170px}.ac-forecast{padding:14px}}
</style>

<style scoped>@media(min-width:1001px) and (max-width:1500px){.ac-forecast-summary{grid-template-columns:1fr 1fr;gap:12px}.ac-forecast-summary>div+div{padding-left:0;border-left:0}}</style>

<style scoped>.ac-forecast{display:flex;flex-direction:column}.ac-forecast-plot{flex:1;display:flex;flex-direction:column;justify-content:center}.ac-forecast-chart{height:200px;cursor:crosshair}.ac-forecast-note{margin-top:10px}.ac-forecast-line{stroke-width:2.8}.ac-forecast-summary strong{font-size:16px}</style>

<style scoped>
.ac-forecast header h3{font-size:13px;margin:0 0 3px}.ac-forecast header .eyebrow{display:none}.ac-forecast-summary{margin:8px 0 4px;padding-bottom:8px;gap:8px}.ac-forecast-summary small{font-size:10px;margin-bottom:3px}.ac-forecast-summary strong{font-size:15px}.ac-forecast-chart{height:290px}.ac-forecast-line{stroke-width:3.5;vector-effect:non-scaling-stroke}.ac-forecast-plot{justify-content:flex-start}.ac-forecast header p{font-size:10px}@media(max-width:650px){.ac-forecast-chart{height:260px}}
</style>
