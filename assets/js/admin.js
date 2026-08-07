(function(){
  'use strict';
  document.addEventListener('DOMContentLoaded',function(){
    document.querySelectorAll('.sbm-entity-type').forEach(function(type){
      var form=type.closest('form'),select=form.querySelector('.sbm-entity-id');
      function update(){
        Array.from(select.options).forEach(function(o){o.hidden=!!o.dataset.type&&o.dataset.type!==type.value;});
        select.value=type.value==='global'?'0':(Array.from(select.options).find(function(o){return o.dataset.type===type.value;})||{value:'0'}).value;
      }
      type.addEventListener('change',update);update();
    });

    document.querySelectorAll('.sbm-relation-field').forEach(function(field){
      var checkboxes=function(){return Array.from(field.querySelectorAll('input[type="checkbox"]'));};
      var selectAll=field.querySelector('.sbm-relation-select-all');
      var clear=field.querySelector('.sbm-relation-clear');
      var hint=field.querySelector('.sbm-relation-coverage');
      function refresh(){
        if(!hint)return;
        var all=checkboxes(),marked=all.filter(function(input){return input.checked;}).length;
        var state=!marked?'none':(marked<all.length?'partial':'all');
        hint.textContent=(hint.dataset[state]||'').replace(/%marked%/g,marked).replace(/%total%/g,all.length);
        hint.classList.toggle('sbm-relation-coverage--warning',state!=='none');
      }
      if(selectAll)selectAll.addEventListener('click',function(){checkboxes().forEach(function(input){input.checked=true;});refresh();});
      if(clear)clear.addEventListener('click',function(){checkboxes().forEach(function(input){input.checked=false;});refresh();});
      field.addEventListener('change',function(ev){if(ev.target&&ev.target.type==='checkbox')refresh();});
    });
  });
})();
