import {onMounted,onBeforeUnmount} from 'vue';
export type VoucherMark={company_id:number;journal_id:number;marked:boolean};
const eventName='judibas-accounting-voucher-mark';
export function publishVoucherMark(mark:VoucherMark){window.dispatchEvent(new CustomEvent(eventName,{detail:mark}));}
export function useVoucherMarks(company:()=>number,rows:()=>any[],editor:()=>any){
 const receive=(event:Event)=>{const mark=(event as CustomEvent<VoucherMark>).detail;if(Number(company())!==Number(mark.company_id))return;for(const row of rows()){if(Number(row.journal_id??row.id)===Number(mark.journal_id))row.marked_red=mark.marked;}const open=editor();if(open&&Number(open.id)===Number(mark.journal_id))open.marked_red=mark.marked;};
 onMounted(()=>window.addEventListener(eventName,receive));onBeforeUnmount(()=>window.removeEventListener(eventName,receive));
}
