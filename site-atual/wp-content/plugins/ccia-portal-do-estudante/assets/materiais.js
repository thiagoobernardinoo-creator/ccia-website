(()=>{
  'use strict';
  document.addEventListener('click', event=>{
    const root = event.target.closest('.ccia-mat');
    if(!root) return;
    const open = event.target.closest('[data-ccia-mat-open]');
    if(open){const dialog=root.querySelector('[data-ccia-mat-form-dialog]'); if(dialog && !dialog.open)dialog.showModal();}
    const report=event.target.closest('[data-ccia-mat-report]');
    if(report){
      const dialog=root.querySelector('[data-ccia-mat-report-dialog]');
      if(dialog && typeof dialog.showModal==='function'){
        const form=dialog.querySelector('form');
        form.reset();
        dialog.querySelector('[data-ccia-mat-report-title]').textContent=report.dataset.reportTitle||'Material';
        dialog.querySelector('[data-ccia-mat-report-id]').value=report.dataset.reportId||'';
        dialog.querySelector('[data-ccia-mat-report-nonce]').value=report.dataset.reportNonce||'';
        dialog.showModal();
      }
    }
    const preview = event.target.closest('[data-ccia-mat-view]');
    if(preview){
      const dialog=root.querySelector('[data-ccia-mat-preview-dialog]');
      if(dialog && typeof dialog.showModal==='function'){
        event.preventDefault();
        dialog.querySelector('[data-ccia-mat-preview-title]').textContent=preview.dataset.title||'Material CCIA';
        dialog.querySelector('[data-ccia-mat-frame]').src=preview.href;
        dialog.querySelector('[data-ccia-mat-open-tab]').href=preview.href;
        const url=new URL(preview.href); url.searchParams.set('ver','0');
        dialog.querySelector('[data-ccia-mat-download]').href=url.href;
        dialog.showModal();
      }
    }
    const close=event.target.closest('[data-ccia-mat-close]');
    if(close){const dialog=close.closest('dialog'); if(dialog)dialog.close();}
  });
  document.addEventListener('change', event=>{
    if(!event.target.matches('[data-ccia-mat-format]'))return;
    const form=event.target.closest('form');
    if(!form)return;
    const pdf=form.querySelector('[data-ccia-mat-pdf]');
    const link=form.querySelector('[data-ccia-mat-link]');
    const isLink=event.target.value==='link';
    pdf.hidden=isLink;
    link.hidden=!isLink;
    pdf.querySelector('input').required=!isLink;
    link.querySelector('input').required=isLink;
  });
  document.addEventListener('close', event=>{
    if(event.target.matches('[data-ccia-mat-preview-dialog]')){
      const frame=event.target.querySelector('[data-ccia-mat-frame]');
      if(frame)frame.removeAttribute('src');
    }
  },true);
  document.querySelectorAll('.ccia-mat [data-ccia-mat-format]').forEach(select=>{
    const form=select.closest('form');
    const pdf=form?.querySelector('[data-ccia-mat-pdf] input');
    if(pdf)pdf.required=select.value==='pdf';
  });
})();
