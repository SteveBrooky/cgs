'use strict';
(() => {
 const form=document.querySelector('[data-customer-picker]');
 if(!form)return;
 const input=form.elements.q, results=document.getElementById('customer-picker-results'), status=document.getElementById('customer-picker-status');
 if(!input||!results||!status)return;
 let timer,controller,revision=0;
 const search=async (current)=>{
  controller=new AbortController();
  const url=new URL(form.dataset.searchUrl,location.href);
  url.searchParams.set('q',input.value.trim());
  try {
   const response=await fetch(url,{signal:controller.signal,credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}});
   if(!response.ok)throw Error('Search unavailable');
   const rows=await response.json();
   if(current!==revision)return;
   if(!Array.isArray(rows))throw Error('Search unavailable');
   const fragment=document.createDocumentFragment();
   for(const row of rows){
    const tr=document.createElement('tr'), td=document.createElement('td'), link=document.createElement('a'), state=document.createElement('td');
    if(form.hasAttribute('data-direct-picker')){
     if(!Number.isSafeInteger(row.id)||row.id<1||row.status!=='active')continue;
     const button=document.createElement('button');button.type='submit';button.className='secondary';button.name='customer';button.value=String(row.id);button.textContent=row.name+' · '+row.code;td.append(button);state.textContent=row.status;tr.append(td,state);fragment.append(tr);continue;
    }
    const target=new URL(row.url,location.href);
    if(target.origin!==location.origin)throw Error('Invalid result');
    link.href=target.href;link.textContent=row.name;td.append(link,document.createTextNode(' · '+row.code));state.textContent=row.status;tr.append(td,state);fragment.append(tr);
   }
   results.replaceChildren(fragment);status.textContent=rows.length?`${rows.length} matching customers (up to 100).`:'No matching customers.';
  }catch(e){if(e.name!=='AbortError'&&current===revision)status.textContent='Live search unavailable. Use the Search button.';}
 };
 input.addEventListener('input',()=>{clearTimeout(timer);controller?.abort();const current=++revision;results.replaceChildren();status.textContent='Searching…';timer=setTimeout(()=>search(current),250);});
})();
