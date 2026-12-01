// Presentation only: never use this output as a ledger amount or input value.
export function financialDisplay(value: string | number | null | undefined): {text: string; negative: boolean} {
 const text=String(value??'');
 const match=text.match(/([\u2212-]\s*|\()(\d[\d,]*(?:\.\d+)?)(\))?/);
 if(!match||(match[1]==='('&&!match[3]))return {text,negative:false};
 const number=Number(match[2].replace(/,/g,''));
 if(!Number.isFinite(number))return {text,negative:false};
 return {text:text.slice(0,match.index)+(number===0?match[2]:'('+match[2]+')')+text.slice((match.index||0)+match[0].length),negative:number>0};
}
