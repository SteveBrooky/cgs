'use strict';
document.addEventListener('DOMContentLoaded',()=>{
 const select=document.querySelector('#sp-select');
 if(select){
  const boxes=[...select.querySelectorAll('.sp-pick')],count=select.querySelector('#sp-count'),off=Number(select.querySelector('#sp-offpage').value);
  const update=()=>{const n=off+boxes.filter(b=>b.checked).length;count.textContent=`${n} selected (${off} on other pages)`;boxes.forEach(b=>b.closest('tr').classList.toggle('sp-selected',b.checked));select.querySelectorAll('button[value="sp_select"]').forEach(b=>{b.disabled=n===0||n>100;b.textContent=`Configure ${n} selected items`;});};
  select.querySelector('#sp-all').addEventListener('click',()=>{const checked=boxes.every(b=>b.checked);boxes.forEach(b=>b.checked=!checked);update();});select.addEventListener('change',update);update();
 }
 const form=document.querySelector('#sp-configure');if(!form)return;
 const mode=form.elements.mode,product=form.querySelector('#sp-product'),search=form.querySelector('#sp-product-search');
 const destination=()=>{for(const el of [search,product])el.closest('label').hidden=mode.value!=='existing';form.elements.category_id.closest('label').hidden=mode.value==='existing';for(const k of ['product_name','description'])form.elements[k].closest('label').hidden=mode.value!=='new';for(const el of form.querySelectorAll('.sp-individual-description'))el.hidden=mode.value!=='individual';};mode.addEventListener('change',destination);destination();
 const options=[...product.options].map(o=>o.cloneNode(true));search.addEventListener('input',()=>{const q=search.value.trim().toLowerCase(),chosen=product.value;product.replaceChildren(...options.filter(o=>!o.value||o.value===chosen||o.textContent.toLowerCase().includes(q)).map(o=>o.cloneNode(true)));product.value=chosen;});
 const rate=Number(form.querySelector('#sp-calculator').dataset.rate);
 const val=(row,k)=>{const raw=row.querySelector(`[data-field="${k}"]`).value||form.elements[`bulk_${k}`].value;return raw===''?null:Number(raw);};
 const calc=()=>{form.querySelectorAll('.sp-card[data-source]').forEach(row=>{const landed=Math.round((Number(row.dataset.source)*rate+(val(row,'freight')||0)+(val(row,'other')||0)+Number.EPSILON)*100)/100;const retail=val(row,'retail'),trade=val(row,'trade')??retail;const metrics=p=>p>0?`${((p-landed)/p*100).toFixed(1)}% / ${landed>0?((p-landed)/landed*100).toFixed(1)+'%':'—'}`:'—';row.querySelector('[data-landed]').textContent='$'+landed.toFixed(2);row.querySelector('[data-retail]').textContent=metrics(retail);row.querySelector('[data-trade]').textContent=metrics(trade);});};
 form.addEventListener('input',calc);calc();
});
