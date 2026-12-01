'use strict';
function cpProposal(mode,p,cost,old,v){
 let result;
 switch(mode){case 'keep':result=p;break;case 'margin':result=old>0&&p>0?Math.ceil(p*cost/old*100-1e-7)/100:NaN;break;case 'profit':result=p+cost-old;break;case 'target':result=v>=0&&v<100?Math.ceil(cost/(1-v/100)*100-1e-7)/100:NaN;break;case 'percent':result=p*(1+v/100);break;case 'amount':result=p+v;break;case 'fixed':result=v;break;default:return null;}
 return Number.isFinite(result)&&result>=0&&result<=9999999999.99?result.toFixed(2):null;
}
if(typeof module!=='undefined')module.exports=cpProposal;
if(typeof document!=='undefined')(()=>{
 const form=document.getElementById('pr-form');if(!form)return;
 const rows=[...form.querySelectorAll('[data-pr-row]')].filter(r=>r.querySelector('[data-pr-select]'));
 const input=(r,k)=>r.querySelector(`[data-pr-price="${k}"]`);
 const value=s=>/^(?:\d{1,10}(?:\.\d{0,2})?|\.\d{1,2})$/.test(s.trim())?Number(s):NaN;
 function refresh(r){const cost=Number(r.dataset.cost),ret=value(input(r,'retail').value);for(const k of ['retail','trade']){const el=input(r,k),p=k==='trade'&&el.value.trim()===''?ret:value(el.value),m=r.querySelector(`[data-pr-margin="${k}"]`),target=r.dataset[k+'Target'],margin=p>0?(1-cost/p)*100:NaN;m.textContent=Number.isFinite(margin)?margin.toFixed(1)+'%':'—';m.classList.toggle('pr-down',Number.isFinite(p)&&(p<cost||(target!==''&&(!Number.isFinite(margin)||margin<Number(target)-1e-8))));r.querySelector(`[data-pr-gst="${k}"]`).textContent=Number.isFinite(p)?'$'+(p*1.15).toFixed(2)+' incl GST':'—';}}
 rows.forEach(r=>{r.addEventListener('input',()=>refresh(r));refresh(r);});
 form.querySelector('#pr-all')?.addEventListener('change',e=>rows.forEach(r=>r.querySelector('[data-pr-select]').checked=e.target.checked));
 function apply(mode,values={}){let n=0,skipped=0;for(const r of rows){if(!r.querySelector('[data-pr-select]').checked)continue;const old=Number(r.dataset.old),cost=Number(r.dataset.cost);let proposals={};for(const k of ['retail','trade']){const raw=r.dataset[k],p=Number(raw===''?r.dataset.retail:raw),arg=mode==='targets'?r.dataset[k+'Target']:values[k];let v;if(['keep','margin','profit'].includes(mode)){v=raw===''?'':cpProposal(mode,p,cost,old,0);}else if(arg===undefined||arg===''){v=raw;}else{v=cpProposal(mode==='targets'?'target':mode,p,cost,old,Number(arg));}if(v===null){proposals=null;break;}proposals[k]=v;}if(!proposals){skipped++;continue;}for(const k of ['retail','trade'])input(r,k).value=proposals[k];refresh(r);n++;}document.getElementById('pr-status').textContent=`${n} selected proposal(s) updated; ${skipped} skipped. Nothing saved.`;}
 form.querySelectorAll('[data-pr-mode]').forEach(b=>b.addEventListener('click',()=>apply(b.dataset.prMode)));
 form.querySelector('#cp-apply')?.addEventListener('click',()=>{const vals={retail:document.getElementById('cp-retail').value.trim(),trade:document.getElementById('cp-trade').value.trim()};if(Object.values(vals).some(s=>s!==''&&!/^[+-]?(?:\d+(?:\.\d{0,2})?|\.\d{1,2})$/.test(s))||Object.values(vals).every(s=>s==='')){document.getElementById('pr-status').textContent='Enter at least one valid numeric bulk value (two decimal places maximum).';return;}apply(document.getElementById('cp-strategy').value,vals);});
})();
