document.querySelectorAll('input[type="password"]').forEach(field => {
  const wrap=document.createElement('div'); wrap.className='password-wrap';
  field.before(wrap); wrap.append(field);
  const button=document.createElement('button'); button.type='button'; button.className='password-toggle';
  const eye='<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>';
  button.innerHTML=eye; button.setAttribute('aria-label','Show password'); button.setAttribute('aria-pressed','false');
  button.addEventListener('click',()=>{const show=field.type==='password';field.type=show?'text':'password';button.setAttribute('aria-label',show?'Hide password':'Show password');button.setAttribute('aria-pressed',String(show));});
  wrap.append(button);
});
