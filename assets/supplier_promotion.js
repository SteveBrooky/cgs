'use strict';
document.addEventListener('DOMContentLoaded',()=>{
 const all=document.querySelector('#sp-all');
 if(all)all.addEventListener('click',()=>{const boxes=[...document.querySelectorAll('.sp-pick')];const checked=boxes.every(b=>b.checked);boxes.forEach(b=>b.checked=!checked);});
 const form=document.querySelector('#sp-review');if(!form)return;
 const val=(row,k)=>{const raw=row.querySelector(`[data-field="${k}"]`).value||form.elements[`bulk_${k}`].value;return raw===''?null:Number(raw);};
 const calc=()=>{form.querySelectorAll('tr[data-source]').forEach(row=>{const landed=Math.round((Number(row.dataset.source)*Number(form.dataset.rate)+(val(row,'freight')||0)+(val(row,'other')||0))*100)/100;const retail=val(row,'retail'),trade=val(row,'trade')??retail;const margin=p=>p>0?((p-landed)/p*100).toFixed(1)+'%':'—';row.querySelector('[data-landed]').textContent='$'+landed.toFixed(2);row.querySelector('[data-margin]').textContent=margin(retail)+' / '+margin(trade);});};
 form.addEventListener('input',calc);calc();
});
