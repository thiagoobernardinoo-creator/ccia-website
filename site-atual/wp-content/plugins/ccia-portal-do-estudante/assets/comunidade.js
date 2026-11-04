(()=>{
 'use strict';
 const ajax=window.CCIA_COMUNIDADE?.ajax||'/wp-admin/admin-ajax.php';
 const send=async fields=>{
   const response=await fetch(ajax,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded;charset=UTF-8'},body:new URLSearchParams(fields).toString()});
   const json=await response.json();
   if(!response.ok||!json.success) throw new Error(json?.data?.message||'Não foi possível completar a ação.');
   return json.data;
 };
 document.addEventListener('click', async event=>{
   const root=event.target.closest('.ccia-mat');
   if(!root) return;
   const trigger=event.target.closest('[data-ccia-open-discussion]');
   if(trigger && !trigger.disabled){
     trigger.disabled=true;
     try{
       const id=trigger.dataset.cciaOpenDiscussion;
       const result=await send({action:'ccia_carregar_discussao',id,nonce:trigger.dataset.discussionNonce||''});
       const holder=document.createElement('div');
       holder.innerHTML=result.html||'';
       const dialog=holder.querySelector('[data-ccia-discussion]');
       if(!dialog) throw new Error('Não foi possível abrir a conversa.');
       // Replace previous dialog of this material if the discussion was re-opened.
       root.querySelectorAll('[data-ccia-discussion]').forEach(existing=>existing.remove());
       root.append(dialog);
       dialog.showModal();
     }catch(err){window.alert(err?.message||'Erro ao carregar comentários.');}
     finally{trigger.disabled=false;}
     return;
   }
   const close=event.target.closest('[data-ccia-discussion-close]');
   if(close){const dialog=close.closest('dialog'); if(dialog) dialog.close(); return;}
   const vote=event.target.closest('[data-ccia-com-vote]');
   if(!vote||vote.disabled) return;
   vote.disabled=true;
   vote.setAttribute('aria-busy','true');
   try{
     const data=await send({action:'ccia_voto_material',id:vote.dataset.cciaComVote||'',nonce:vote.dataset.nonce||''});
     vote.classList.toggle('is-on',Boolean(data.active));
     vote.setAttribute('aria-pressed',data.active?'true':'false');
     const count=vote.querySelector('[data-ccia-vote-count]');
     if(count) count.textContent=String(data.count);
   }catch(err){window.alert(err?.message||'Erro ao salvar o voto.');}
   finally{vote.disabled=false;vote.removeAttribute('aria-busy');}
 });
})();

// Editor de perfil progressivo: formulário nativo funciona mesmo sem este JavaScript.
(()=>{
 'use strict';
 const editor=document.querySelector('[data-ccia-editor]');
 if(!editor)return;
 const name=editor.querySelector('[data-ccia-public-name]');
 const preview=editor.querySelector('[data-ccia-preview-name]');
 const previewImage=editor.querySelector('.ccia-profile-preview-row img');
 const previewCircle=editor.querySelector('.ccia-profile-preview-row .ccia-avatar-circle');
 const color=editor.querySelector('[data-ccia-color]');
 const animals=()=>editor.querySelector('input[name="animal"]:checked');
 const mode=()=>editor.querySelector('input[name="avatar_tipo"]:checked')?.value||'animal';
 const photo=editor.querySelector('[data-ccia-profile-file]');
 let localPreview=null;
 let animalNameMode=false;
 function suggestedName(){
  const animal=animals()?.dataset.animalName||'Capivara';
  const adjective=color?.selectedOptions?.[0]?.textContent?.trim()||'Azul';
  const feminine=/^(capivara|coruja|raposa|onça|lontra|arara|jaguatirica|tartaruga)$/i.test(animal);
  const pair={Vermelho:'Vermelha',Dourado:'Dourada',Roxo:'Roxa',Preto:'Preta',Branco:'Branca',Índigo:'Índiga'};
  return animal+' '+(feminine && pair[adjective]?pair[adjective]:adjective);
 }
 function update(){
  if(preview)preview.textContent=name?.value.trim()||'Seu nome público';
  const bg=color?.selectedOptions?.[0]?.dataset.bg||'#d8e7fa';
  editor.querySelectorAll('.ccia-profile-animal-img').forEach(el=>el.style.setProperty('--ccia-avatar-bg',bg));
  previewCircle?.style.setProperty('--ccia-avatar-bg',bg);
  editor.querySelector('[data-ccia-animal-options]')?.toggleAttribute('hidden',mode()==='foto');
  editor.querySelector('[data-ccia-photo-options]')?.toggleAttribute('hidden',mode()!=='foto');
  const chosen=animals()?.closest('label')?.querySelector('img');
  if(previewImage && mode()==='animal' && chosen){
   previewImage.src=chosen.src;
   previewImage.alt='Avatar ' + (animals()?.dataset.animalName||'CCIA');
  }
  if(previewImage && mode()==='foto' && (localPreview||editor.dataset.cciaStoredPhoto)) previewImage.src=localPreview||editor.dataset.cciaStoredPhoto;
 }
 name?.addEventListener('input',()=>{animalNameMode=false;update();});
 color?.addEventListener('change',()=>{if(animalNameMode && name)name.value=suggestedName();update();});
 editor.querySelectorAll('input[name="animal"],input[name="avatar_tipo"]').forEach(input=>input.addEventListener('change',()=>{if(animalNameMode && name)name.value=suggestedName();update();}));
 editor.querySelector('[data-ccia-generate]')?.addEventListener('click',()=>{
  animalNameMode=true;
  name.value=suggestedName();
  update();
 });
 photo?.addEventListener('change',()=>{
  if(localPreview){URL.revokeObjectURL(localPreview);localPreview=null;}
  if(photo.files?.[0]){
   localPreview=URL.createObjectURL(photo.files[0]);
   const radio=editor.querySelector('input[name="avatar_tipo"][value="foto"]');
   if(radio)radio.checked=true;
  }
  update();
 });
 update();
})();
