import type {Directive} from 'vue';

// Report summaries link to the supporting statement already loaded on this page.
// No additional requests, accounting calculations or permission changes.
export const vReportMetrics:Directive<HTMLElement>={
 mounted(el){
  const activate=(event:Event)=>{
   const card=(event.target as HTMLElement).closest('article');
   if(!card||!el.contains(card)||document.documentElement.dataset.accountingDesign!=='refreshed')return;
   if(event instanceof KeyboardEvent&&!['Enter',' '].includes(event.key))return;
   event.preventDefault();
   const section=el.closest('section')||el.parentElement;
   const table=section?.querySelector<HTMLElement>('.ar-table,.ac-statement,.ac-table-wrap');
   if(!table)return;
   table.tabIndex=-1;
   table.scrollIntoView({behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth',block:'center'});
   table.focus({preventScroll:true});
  };
  el.addEventListener('click',activate);el.addEventListener('keydown',activate);
  const observer=new MutationObserver(()=>decorate(el));
  observer.observe(document.documentElement,{attributes:true,attributeFilter:['data-accounting-design']});
  (el as any).__metricsCleanup=()=>{observer.disconnect();el.removeEventListener('click',activate);el.removeEventListener('keydown',activate);};
  decorate(el);
 },
 updated:decorate,
 beforeUnmount(el){(el as any).__metricsCleanup?.();}
};
function decorate(el:HTMLElement){
 const refreshed=document.documentElement.dataset.accountingDesign==='refreshed';
 el.querySelectorAll('article').forEach(card=>{
  if(refreshed){card.setAttribute('role','button');card.tabIndex=0;card.title='View supporting report';card.setAttribute('aria-label',`${card.querySelector('small,span')?.textContent||'Summary'}: view supporting report`);}
  else{card.removeAttribute('role');card.removeAttribute('tabindex');card.removeAttribute('title');card.removeAttribute('aria-label');}
 });
}
