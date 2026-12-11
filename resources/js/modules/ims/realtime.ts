import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

export function connectIms(company:number,csrf:()=>string,onChange:(event:{company_id:number})=>void,onState:(state:string)=>void,onSubscribed:()=>void){
 let closed=false,echo:Echo<any>|undefined;
 onState('connecting');
 void fetch('/ims/api/realtime/config?company_id='+company,{headers:{Accept:'application/json'}}).then(async response=>{
  if(!response.ok)throw Error('Realtime configuration unavailable.');
  const config=await response.json();if(closed)return;
  if(!config.enabled||!config.key){onState('disabled');return;}
  const client=new Pusher(config.key,{
   cluster:config.cluster||'mt1',forceTLS:config.provider==='pusher'||config.scheme==='https',disableStats:true,
   ...(config.provider==='reverb'?{wsHost:config.host||location.hostname,wsPort:Number(config.port),wssPort:Number(config.port),enabledTransports:['ws','wss'] as ('ws'|'wss')[]} : {}),
   authorizer:channel=>({authorize:(socketId,callback)=>{
    void fetch('/ims/api/realtime/auth',{method:'POST',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':csrf()},body:JSON.stringify({company_id:company,socket_id:socketId,channel_name:channel.name})}).then(async response=>{if(!response.ok)throw Error('IMS channel authorization failed.');const result=await response.json();if(!closed)callback(null,result);}).catch(error=>{if(!closed){onState('unavailable');callback(error,null);}});
   }}),
  });
  echo=new Echo({broadcaster:config.provider,client});
  client.connection.bind('state_change',({current}:{current:string})=>{if(!closed)onState(current==='connected'?'connecting':['failed','unavailable'].includes(current)?'unavailable':'reconnecting');});
  echo.private(config.channel).listen('.ims.changed',onChange).subscribed(()=>{if(!closed){onState('live');onSubscribed();}}).error(()=>{if(!closed)onState('unavailable');});
 }).catch(()=>{if(!closed)onState('unavailable');});
 return ()=>{closed=true;echo?.disconnect();};
}
