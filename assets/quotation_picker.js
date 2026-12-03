'use strict';
(() => {
 const kind=document.getElementById('ql-kind');
 if(kind)kind.addEventListener('change',()=>kind.form.requestSubmit());
 const category=document.getElementById('ql-category'), product=document.getElementById('ql-product'), filter=document.getElementById('ql-product-filter');
 if(category)category.addEventListener('change',()=>{product.value='0';category.form.elements.item_q.value='';category.form.requestSubmit();});
 if(product)product.addEventListener('change',()=>{product.form.elements.item_q.value='';product.form.requestSubmit();});
 if(filter&&product)filter.addEventListener('input',()=>{const term=filter.value.toLowerCase();for(const option of product.options){option.hidden=option.value!=='0'&&!option.text.toLowerCase().includes(term);}});
 for(const input of document.querySelectorAll('#quotation-lines input[inputmode="numeric"]')){
  input.addEventListener('beforeinput',e=>{if(e.data&&!/^[0-9]+$/.test(e.data))e.preventDefault();});
  input.addEventListener('input',()=>{input.setCustomValidity(input.value&&!/^[0-9]{1,6}$/.test(input.value)?'Enter a whole number.':'');});
 }
 for(const form of document.querySelectorAll('.ql-bulk-form'))form.addEventListener('submit',e=>{if(!Array.from(form.querySelectorAll('.ql-qty')).some(i=>Number(i.value)>0)){e.preventDefault();alert('Enter a quantity for at least one item.');}});
})();
(() => {
 const body=document.getElementById('ql-order-body'), form=document.getElementById('ql-order-form');
 if(!body||!form)return;
 let source=null;
 body.addEventListener('dragstart',e=>{const grip=e.target.closest('.ql-grip');if(!grip)return;source=grip.closest('tr');e.dataTransfer.effectAllowed='move';e.dataTransfer.setData('text/plain',source.dataset.lineId);source.classList.add('ql-dragging');});
 body.addEventListener('dragover',e=>{if(!source)return;const target=e.target.closest('tr[data-line-id]');if(!target||target===source)return;e.preventDefault();e.dataTransfer.dropEffect='move';for(const r of body.rows)r.classList.remove('ql-drop-before','ql-drop-after');const b=target.getBoundingClientRect();target.classList.add(e.clientY<b.top+b.height/2?'ql-drop-before':'ql-drop-after');});
 body.addEventListener('drop',e=>{if(!source)return;const target=e.target.closest('tr[data-line-id]');if(!target||target===source)return;e.preventDefault();const b=target.getBoundingClientRect();body.insertBefore(source,e.clientY<b.top+b.height/2?target:target.nextSibling);form.elements.line_order.value=JSON.stringify(Array.from(body.rows,r=>r.dataset.lineId));form.requestSubmit();});
 body.addEventListener('dragend',()=>{for(const r of body.rows)r.classList.remove('ql-dragging','ql-drop-before','ql-drop-after');source=null;});
})();
(() => {
 const money=c=>new Intl.NumberFormat('en-NZ',{style:'currency',currency:'NZD'}).format(c/100);
 const margin=(net,cost)=>net>0?((net-cost)/net*100).toFixed(1)+'%':'—';
 const valid=(n,min,max)=>Number.isFinite(n)&&n>=min&&n<=max;
 for(const f of document.querySelectorAll('.ql-pricing-edit')){
  const price=f.elements.unit_price, qty=f.elements.quantity, discount=f.elements.discount_percent, output=f.querySelector('.ql-live');
  if(!price||!qty||!discount||!output)continue;
  const cost=()=>Math.round(Number(f.elements.unit_cost?.value??f.dataset.cost)*100);
  const preview=()=>{const p=Number(price.value),q=Number(qty.value),d=Number(discount.value),c=cost();if(!price.value||!qty.value||!discount.value||!valid(p,0,9999999.99)||!Number.isInteger(q)||!valid(q,1,999999)||!valid(d,0,100)||!valid(c,0,999999999)){output.textContent='Enter valid pricing and quantity.';return;}const gross=Math.round(p*100)*q,net=gross-Math.round(gross*d/100),totalCost=c*q;output.textContent=`Net line ${money(net)} · Gross profit ${money(net-totalCost)} · Margin ${margin(net,totalCost)} (before overall discount)`;output.classList.toggle('ql-loss',net<totalCost);};
  f.addEventListener('input',preview);preview();
  f.querySelector('.ql-target-button')?.addEventListener('click',()=>{const t=Number(f.dataset.target),d=Number(discount.value);if(!valid(t,0,99.99)||!valid(d,0,99.99)){output.textContent='Target and discount must be below 100%.';return;}const cents=Math.ceil(cost()/((1-t/100)*(1-d/100))-1e-9);if(!valid(cents,0,999999999)){output.textContent='Suggested price exceeds the supported maximum.';return;}price.value=(cents/100).toFixed(2);preview();});
 }
 for(const f of document.querySelectorAll('.ql-overall-edit')){const output=f.querySelector('.ql-live');const preview=()=>{const d=Number(f.elements.discount_percent.value);if(!f.elements.discount_percent.value||!valid(d,0,100)){output.textContent='Enter a discount between 0 and 100%.';return;}const base=Number(f.dataset.net),cost=Number(f.dataset.cost),net=base-Math.round(base*d/100),tax=Math.round(net*Number(f.dataset.gst)/100);output.textContent=`Total ex GST ${money(net)} · Incl GST ${money(net+tax)} · Gross profit ${money(net-cost)} · Margin ${margin(net,cost)}`;output.classList.toggle('ql-loss',net<cost);};f.addEventListener('input',preview);preview();}
})();
