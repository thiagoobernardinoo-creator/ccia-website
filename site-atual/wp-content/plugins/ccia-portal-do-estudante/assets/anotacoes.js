/* CCIA — Cadernos pessoais e anotações compartilhadas, V1.2.0. */
(()=>{
  'use strict';
  const root=document.querySelector('.ccia-mat');
  if(!root || !window.CCIA_NOTES)return;
  const editor=root.querySelector('[data-note-dialog]');
  const reader=root.querySelector('[data-note-reader-dialog]');
  if(!editor || !reader)return;
  const title=editor.querySelector('[data-note-title]');
  const subject=editor.querySelector('[data-note-subject]');
  const content=editor.querySelector('[data-note-content]');
  const status=editor.querySelector('[data-note-status]');
  const consent=editor.querySelector('[data-note-consent]');
  const btnPrivate=editor.querySelector('[data-note-private]');
  const btnPublish=editor.querySelector('[data-note-publish]');
  let id=0, published=false, blocked=false, changes=0, saved=0, timer=null, chain=Promise.resolve(), loading=false;

  function message(text, error=false){
    status.textContent=text;
    status.classList.toggle('is-error',!!error);
  }
  function setControls(disabled){
    editor.querySelectorAll('[data-note-save],[data-note-publish],[data-note-private]').forEach(b=>b.disabled=disabled || (b===btnPublish && blocked));
  }
  function localValues(mode){
    return {action:mode==='load'?'ccia_note_load':'ccia_note_save',nonce:CCIA_NOTES.nonce,
      id:String(id),mode,title:title.value,subject:subject.value,content:content.innerHTML,
      consent:consent.checked?'1':'0'};
  }
  async function request(values){
    const fd=new FormData();
    Object.entries(values).forEach(([key,value])=>fd.set(key,value));
    let response;
    try{
      response=await fetch(CCIA_NOTES.ajaxUrl,{method:'POST',body:fd,credentials:'same-origin',cache:'no-store'});
      const body=await response.json();
      if(!response.ok || !body || !body.success) throw Error(body?.data?.message||'Não foi possível concluir a operação.');
      return body.data;
    }catch(error){throw Error(error?.message||'Não foi possível conectar ao WordPress.');}
  }
  function dirty(){
    changes++;
    message('Alterações pendentes…');
    if(timer)clearTimeout(timer);
    timer=setTimeout(()=>{if(editor.open)queueSave('draft');},1200);
  }
  function queueSave(mode){
    if(timer){clearTimeout(timer);timer=null;}
    const mustSave=mode!=='draft' || changes!==saved || !id;
    if(!mustSave)return chain;
    const rev=changes;
    chain=chain.catch(()=>{}).then(async()=>{
      if(!editor.open)return false;
      setControls(true);
      message(mode==='publish'?'Publicando…':mode==='private'?'Retirando da biblioteca…':'Salvando…');
      try{
        const data=await request(localValues(mode));
        id=data.id;
        published=!!data.published;blocked=!!data.blocked;
        btnPrivate.hidden=!published;
        btnPublish.textContent=published?'Publicar atualização':'Compartilhar anotação';
        if(changes===rev)saved=changes;
        message(data.message || 'Salvo.');
        if(mode==='publish' || mode==='private'){
          window.location.reload();
        }else if(changes!==saved){
          timer=setTimeout(()=>queueSave('draft'),1200);
        }
        return true;
      }catch(error){
        message(error.message,true);
        return false;
      }finally{setControls(false);}
    });
    return chain;
  }
  function reset(){
    if(timer){clearTimeout(timer);timer=null;}
    id=0;published=false;blocked=false;changes=0;saved=0;
    title.value='';subject.value='';content.innerHTML='';consent.checked=false;
    btnPrivate.hidden=true;btnPublish.disabled=false;btnPublish.textContent='Compartilhar anotação';
    message('Rascunho privado');
  }
  async function openEdit(noteId){
    if(loading)return;
    loading=true;
    reset();
    editor.showModal();
    try{
      if(noteId){
        message('Carregando seu caderno…');
        const data=await request({action:'ccia_note_load',nonce:CCIA_NOTES.nonce,id:String(noteId),type:'private'});
        id=data.id;title.value=data.title||'';subject.value=data.subject||'';
        content.innerHTML=data.content||'';
        published=!!data.published;blocked=!!data.blocked;
        btnPrivate.hidden=!published;
        btnPublish.textContent=data.blocked?'Retirada pela moderação':(published?'Publicar atualização':'Compartilhar anotação');
        btnPublish.disabled=!!data.blocked;
        message(data.blocked?'Publicação retirada pela moderação. Contate o CCIA.':(published?'Compartilhada · alterações futuras continuam privadas':'Rascunho privado · salvo'));
      }
      title.focus();
    }catch(error){message(error.message,true);}
    finally{loading=false;}
  }
  async function closeEditor(){
    if(loading)return;
    if(changes!==saved){
      const ok=await queueSave('draft');
      if(!ok)return;
    }
    editor.close();reset();
    // Mostrar cadernos novos ou editados sem perder o que já foi salvo.
    window.location.reload();
  }
  async function readPublic(noteId){
    reader.querySelector('[data-note-reader-title]').textContent='Carregando…';
    reader.querySelector('[data-note-reader-content]').textContent='';
    reader.showModal();
    try{
      const data=await request({action:'ccia_note_load',nonce:CCIA_NOTES.nonce,id:String(noteId),type:'public'});
      reader.querySelector('[data-note-reader-title]').textContent=data.title||'Anotação';
      reader.querySelector('[data-note-reader-subject]').textContent=data.subject||'ANOTAÇÃO · CCIA';
      reader.querySelector('[data-note-reader-content]').innerHTML=data.content||'<p>Sem conteúdo.</p>';
    }catch(error){reader.querySelector('[data-note-reader-content]').textContent=error.message;}
  }
  function insertFormat(kind){
    content.focus();
    if(kind==='bold')document.execCommand('bold',false,null);
    if(kind==='italic')document.execCommand('italic',false,null);
    if(kind==='ul')document.execCommand('insertUnorderedList',false,null);
    if(kind==='ol')document.execCommand('insertOrderedList',false,null);
    if(kind==='h3')document.execCommand('formatBlock',false,'h3');
    if(kind==='code')document.execCommand('formatBlock',false,'pre');
    if(kind==='link'){
      const url=prompt('Cole o link HTTPS:');
      if(url && /^https:\/\//i.test(url.trim()))document.execCommand('createLink',false,url.trim());
      else if(url)message('Use um link HTTPS válido.',true);
    }
    dirty();
  }
  root.addEventListener('mousedown',e=>{
    if(e.target.closest('[data-note-format]'))e.preventDefault(); // mantém seleção do texto
  });
  root.addEventListener('click',e=>{
    const newNote=e.target.closest('[data-note-new]');
    if(newNote){openEdit(0);return;}
    const edit=e.target.closest('[data-note-edit]');
    if(edit){openEdit(Number(edit.dataset.noteEdit));return;}
    const read=e.target.closest('[data-note-read]');
    if(read){readPublic(Number(read.dataset.noteRead));return;}
    if(e.target.closest('[data-note-close]')){closeEditor();return;}
    if(e.target.closest('[data-note-reader-close]')){reader.close();return;}
    const format=e.target.closest('[data-note-format]');
    if(format){insertFormat(format.dataset.noteFormat);return;}
    if(e.target.closest('[data-note-save]')){queueSave('draft');return;}
    if(e.target.closest('[data-note-publish]')){
      if(!consent.checked){message('Marque a autorização de compartilhamento antes de publicar.',true);return;}
      queueSave('publish');return;
    }
    if(e.target.closest('[data-note-private]')){
      if(confirm('Retirar a anotação da biblioteca? Seu rascunho continuará salvo.'))queueSave('private');
    }
  });
  [title,subject,content].forEach(element=>element.addEventListener('input',dirty));
  content.addEventListener('paste',e=>{
    const plain=e.clipboardData?.getData('text/plain');
    if(typeof plain==='string' && plain.length){
      e.preventDefault();document.execCommand('insertText',false,plain);
    }
  });
  editor.addEventListener('cancel',e=>{e.preventDefault();closeEditor();});
  reader.addEventListener('click',e=>{if(e.target===reader)reader.close();});
  editor.addEventListener('click',e=>{if(e.target===editor)closeEditor();});
  window.addEventListener('beforeunload',e=>{
    if(editor.open && changes!==saved){e.preventDefault();e.returnValue='';}
  });
})();
