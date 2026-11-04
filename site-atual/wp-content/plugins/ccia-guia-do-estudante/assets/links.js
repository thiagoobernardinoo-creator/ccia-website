(function(){'use strict';
const cfg=window.CCIA_GUIA_LINK;if(!cfg?.url)return;
function apply(){
 document.querySelectorAll('a[href="#/academico#guia"]').forEach(a=>{
   a.href=cfg.url;
   if(a.classList.contains('feature-card')){
     const title=a.querySelector('h3');if(title)title.textContent='Guia do Estudante';
     const d=a.querySelector('p');if(d)d.textContent='IRA/ID, estágios, conclusão do curso, transferências e mais.';
   }else{a.innerHTML=a.innerHTML.replace('Guia para calouros','Guia do Estudante');}
 });
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',start);else start();
function start(){apply();const main=document.getElementById('conteudo');if(!main)return;const observer=new MutationObserver(apply);observer.observe(main,{childList:true,subtree:true});}
})();
