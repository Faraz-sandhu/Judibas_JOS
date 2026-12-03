import type {Directive} from 'vue';
let sequence=0;
const cleanups=new WeakMap<HTMLElement,()=>void>();
export const vActionTooltip:Directive<HTMLElement>={
 mounted(el){
  let tip:HTMLDivElement|null=null;
  const described=el.getAttribute('aria-describedby');
  const hide=()=>{tip?.remove();tip=null;if(described)el.setAttribute('aria-describedby',described);else el.removeAttribute('aria-describedby');};
  const show=()=>{
   hide();const label=el.getAttribute('aria-label');if(!label)return;
   tip=document.createElement('div');tip.id='accounting-action-tip-'+(++sequence);tip.className='ac-action-tooltip';tip.role='tooltip';tip.textContent=label;document.body.appendChild(tip);
   const rect=el.getBoundingClientRect(),bounds=tip.getBoundingClientRect();
   tip.style.left=Math.max(8,Math.min(innerWidth-bounds.width-8,rect.left+(rect.width-bounds.width)/2))+'px';
   tip.style.top=(rect.top>bounds.height+14?rect.top-bounds.height-8:rect.bottom+8)+'px';
   el.setAttribute('aria-describedby',tip.id);
  };
  const leave=()=>{if(document.activeElement!==el)hide();};
  const key=(event:KeyboardEvent)=>{if(event.key==='Escape')hide();};
  el.removeAttribute('title');
  el.addEventListener('pointerenter',show);el.addEventListener('pointerleave',leave);el.addEventListener('focus',show);el.addEventListener('blur',hide);el.addEventListener('click',hide);el.addEventListener('keydown',key);
  window.addEventListener('scroll',hide,true);window.addEventListener('resize',hide);
  cleanups.set(el,()=>{hide();el.removeEventListener('pointerenter',show);el.removeEventListener('pointerleave',leave);el.removeEventListener('focus',show);el.removeEventListener('blur',hide);el.removeEventListener('click',hide);el.removeEventListener('keydown',key);window.removeEventListener('scroll',hide,true);window.removeEventListener('resize',hide);});
 },
 updated(el){el.removeAttribute('title');},
 beforeUnmount(el){cleanups.get(el)?.();cleanups.delete(el);}
};
