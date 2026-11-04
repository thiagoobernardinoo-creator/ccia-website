(function(){
  'use strict';
  function mount(){
    var panel=document.querySelector('#participacao .participation-panel');
    if(!panel || panel.classList.contains('ccia-apoio-ready')) return;
    var html=window.CCIA_APOIO && window.CCIA_APOIO.html;
    if(!html) return;
    panel.classList.add('ccia-apoio-ready');
    panel.innerHTML=html;
    var section=document.querySelector('#participacao');
    var heading=section && section.querySelector('.section-head h2');
    if(heading){
      var textNode=Array.prototype.find.call(heading.childNodes,function(n){return n.nodeType===3;});
      if(textNode) textNode.nodeValue='Apoie o CCIA ';
    }
    var subtitle=section && section.querySelector('.section-head .section-subtitle');
    if(subtitle) subtitle.textContent='FAÇA PARTE DA CONSTRUÇÃO';
  }
  function handleClick(ev){
    var target=ev.target.closest && ev.target.closest('.ccia-apoio-copy');
    if(!target) return;
    var pix=target.getAttribute('data-ccia-pix');
    if(!pix) return;
    var original=target.textContent;
    function status(s){target.textContent=s; setTimeout(function(){target.textContent=original;},2000);}
    if(navigator.clipboard && navigator.clipboard.writeText){
      navigator.clipboard.writeText(pix).then(function(){status('Chave copiada');},function(){status('Não foi possível copiar');});
    } else {
      var input=document.createElement('textarea'); input.value=pix; input.setAttribute('readonly',''); input.style.position='fixed'; input.style.opacity='0';document.body.appendChild(input);input.select();
      var success=false;
      try{success=document.execCommand('copy');}catch(err){}
      input.remove();status(success?'Chave copiada':'Não foi possível copiar');
    }
  }
  function ready(){
    mount();
    document.addEventListener('click',handleClick);
    var root=document.getElementById('conteudo');
    if(root && typeof MutationObserver!=='undefined') new MutationObserver(mount).observe(root,{childList:true,subtree:true});
  }
  if(document.readyState==='loading') document.addEventListener('DOMContentLoaded',ready,{once:true});else ready();
})();
