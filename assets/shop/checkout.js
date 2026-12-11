document.addEventListener('DOMContentLoaded',()=>{
 const form=document.querySelector('[data-checkout-addresses]');if(!form)return;
 function update(){const same=form.querySelector('[data-same-billing]').checked;const bill=form.querySelector('[data-billing-fields]');bill.hidden=same;
 form.querySelectorAll('[data-address-group]').forEach(group=>{const inactive=same&&bill.contains(group);const choice=group.querySelector('[data-address-choice]');choice.disabled=inactive;const manual=group.querySelector('[data-address-manual]');manual.hidden=choice.value!=='new';group.querySelectorAll('[data-saved-address]').forEach(el=>{el.hidden=el.dataset.savedAddress!==choice.value;});manual.querySelectorAll('input').forEach(el=>{el.disabled=inactive||manual.hidden;el.required=!el.disabled&&/_(recipient|line1|city|postcode)$/.test(el.name);});});}
 form.addEventListener('change',update);update();
});
document.addEventListener('DOMContentLoaded',()=>{const select=document.querySelector('[name=delivery_choice]');const instructions=document.querySelector('[name=instructions]');if(select&&instructions)select.addEventListener('change',()=>{instructions.value=select.selectedOptions[0]?.dataset.instructions||'';});});
