(function(){
  'use strict';
  var data=window.SBM_DATA||{};
  var storageKey='sbm_last_manage_url_v1';
  var slotCache={};
  var configPromise=null;

  function qs(root,sel){return root?root.querySelector(sel):null;}
  function qsa(root,sel){return root?Array.prototype.slice.call(root.querySelectorAll(sel)):[];}
  function esc(value){var d=document.createElement('div');d.textContent=value==null?'':value;return d.innerHTML;}
  function hasVisiblePrice(service){return !!service&&Number(service.price)>0;}
  function delay(ms){return new Promise(function(resolve){setTimeout(resolve,ms);});}
  function getStoredManageUrl(){try{return window.localStorage.getItem(storageKey)||'';}catch(e){return '';}}
  function storeManageUrl(url){if(!url)return;try{window.localStorage.setItem(storageKey,url);}catch(e){}}
  function clearSlotCache(){slotCache={};}
  function requestKey(){if(window.crypto&&typeof window.crypto.randomUUID==='function')return window.crypto.randomUUID().replace(/-/g,'');return 'sbm'+Date.now().toString(36)+Math.random().toString(36).slice(2)+Math.random().toString(36).slice(2);}

  async function api(path,options,attempt){
    var opts=Object.assign({credentials:'same-origin',cache:'no-store'},options||{});
    var idempotent=!!opts.idempotent;delete opts.idempotent;
    opts.headers=Object.assign({'Content-Type':'application/json','Cache-Control':'no-cache'},(options&&options.headers)||{});
    attempt=attempt||0;
    var canRetry=!opts.method||String(opts.method).toUpperCase()==='GET'||idempotent;
    try{
      var response=await fetch(data.restUrl+path,opts);
      var json=await response.json().catch(function(){return {};});
      if(!response.ok){
        if(canRetry&&response.status>=500&&attempt<1&&(!opts.signal||!opts.signal.aborted)){await delay(250);return api(path,options,attempt+1);}
        var err=new Error(json.message||(data.strings&&data.strings.error)||'Error');err.code=json.code||'';err.status=response.status;throw err;
      }
      return json;
    }catch(error){
      if(error.name==='AbortError')throw error;
      if(canRetry&&attempt<1&&(!opts.signal||!opts.signal.aborted)){await delay(250);return api(path,options,attempt+1);}
      throw error;
    }
  }

  function getConfig(){
    if(data.config)return Promise.resolve(data.config);
    if(!configPromise)configPromise=api('config',{method:'GET'});
    return configPromise;
  }

  function cachedSlots(key){var item=slotCache[key];if(!item||item.expires<Date.now()){delete slotCache[key];return null;}return item.value;}
  async function requestSlots(params,key,signal){
    var cached=cachedSlots(key);if(cached)return cached;
    var result=await api('slots?'+params.toString(),{method:'GET',signal:signal});
    slotCache[key]={value:result,expires:Date.now()+5000};
    return result;
  }

  function setMessage(root,text,type){var box=qs(root,'.sbm-message');if(!box)return;box.className='sbm-message '+(type?'sbm-message--'+type:'');box.innerHTML=text||'';}
  function fillSelect(select,items,first,previous){
    if(!select)return;
    select.innerHTML='<option value="'+esc(first.value)+'">'+esc(first.label)+'</option>'+items.map(function(item){return '<option value="'+item.id+'">'+esc(item.name)+'</option>';}).join('');
    if(previous&&items.some(function(item){return String(item.id)===String(previous);})){select.value=String(previous);}else if(items.length===1){select.value=String(items[0].id);}
  }
  function activeStep(root,number){qsa(root,'.sbm-step').forEach(function(s){s.classList.toggle('is-active',Number(s.dataset.step)===number);});qsa(root,'.sbm-progress span').forEach(function(s,i){s.classList.toggle('is-active',i<number);});root.scrollIntoView({behavior:'smooth',block:'start'});}
  function validateStep(root,step){
    var section=qs(root,'.sbm-step[data-step="'+step+'"]'),fields=qsa(section,'[required]');
    for(var i=0;i<fields.length;i++){if(!fields[i].checkValidity()){fields[i].reportValidity();return false;}}
    if(step===2&&!qs(root,'[name="start_at"]').value){setMessage(root,data.strings.selectSlot||'Selecciona un horario disponible.','error');return false;}
    setMessage(root,'','');return true;
  }
  function showStoredBookingLink(root){var wrap=qs(root,'.sbm-last-booking'),url=getStoredManageUrl();if(!wrap||!url)return;wrap.hidden=false;var link=qs(wrap,'a');if(link)link.href=url;}

  function filterRelations(root,config){
    var sid=Number(qs(root,'[name="service_id"]').value||0),service=config.services.find(function(x){return x.id===sid;});
    var staff=config.staff.slice(),locations=config.locations.slice();
    if(service&&service.staff_ids&&service.staff_ids.length)staff=staff.filter(function(x){return service.staff_ids.indexOf(x.id)>=0;});
    if(service&&service.location_ids&&service.location_ids.length)locations=locations.filter(function(x){return service.location_ids.indexOf(x.id)>=0;});
    var staffSelect=qs(root,'[name="staff_id"]'),locationSelect=qs(root,'[name="location_id"]');
    var previousStaff=staffSelect.value,previousLocation=locationSelect.value,fixedStaff=Number(root.dataset.staff||0),fixedLocation=Number(root.dataset.location||0);
    fillSelect(staffSelect,staff,{value:'0',label:'Cualquier profesional'},previousStaff);fillSelect(locationSelect,locations,{value:'0',label:'Cualquier sede'},previousLocation);
    if(fixedStaff){staffSelect.value=String(fixedStaff);qs(root,'.sbm-staff-field').hidden=true;}else{qs(root,'.sbm-staff-field').hidden=!config.staff.length;}
    if(fixedLocation){locationSelect.value=String(fixedLocation);qs(root,'.sbm-location-field').hidden=true;}else{qs(root,'.sbm-location-field').hidden=!config.locations.length;}
    var summary=qs(root,'.sbm-service-summary');
    if(service){var serviceDetails=esc(service.duration)+' min'+(hasVisiblePrice(service)?' · '+esc(service.price_formatted):'');summary.hidden=false;summary.innerHTML='<strong>'+esc(service.name)+'</strong><span>'+serviceDetails+'</span><p>'+esc(service.description||'')+'</p>';}else{summary.hidden=true;summary.innerHTML='';}
  }

  function renderSuggestions(dates){
    if(!dates||!dates.length)return '';
    return '<div class="sbm-date-suggestions"><strong>'+esc(data.strings.nextAvailable||'Próximas fechas disponibles:')+'</strong><div>'+dates.map(function(item){return '<button type="button" class="sbm-date-suggestion" data-date="'+esc(item.date)+'">'+esc(item.label)+'</button>';}).join('')+'</div></div>';
  }
  function bindSlotButtons(root,box,hiddenSelector){qsa(box,'.sbm-slot').forEach(function(btn){btn.addEventListener('click',function(){qsa(box,'.sbm-slot').forEach(function(x){x.classList.remove('is-selected');});btn.classList.add('is-selected');qs(root,hiddenSelector||'[name="start_at"]').value=btn.dataset.value;setMessage(root,'','');});});}
  function bindDateSuggestions(root,box,manage){qsa(box,'.sbm-date-suggestion').forEach(function(btn){btn.addEventListener('click',function(){var input=qs(root,manage?'.sbm-reschedule-date':'[name="date"]');input.value=btn.dataset.date;if(manage)manageSlots(root,input.value);else loadSlots(root);});});}
  function scheduleLoadSlots(root){clearTimeout(root._sbmLoadTimer);root._sbmLoadTimer=setTimeout(function(){loadSlots(root);},80);}

  async function loadSuggestions(root,params,box,seq,manage){
    if(root._sbmSuggestionController)root._sbmSuggestionController.abort();
    root._sbmSuggestionController=new AbortController();
    var loading='<div class="sbm-suggestions-loading">'+esc(data.strings.loading||'Cargando…')+'</div>';
    box.insertAdjacentHTML('beforeend',loading);
    try{
      var result=await api('next-dates?'+params.toString(),{method:'GET',signal:root._sbmSuggestionController.signal});
      var currentSeq=manage?root._sbmManageSeq:root._sbmSlotSeq;if(seq!==currentSeq)return;
      var loader=qs(box,'.sbm-suggestions-loading');if(loader)loader.remove();
      if(result.suggested_dates&&result.suggested_dates.length){box.insertAdjacentHTML('beforeend',renderSuggestions(result.suggested_dates));bindDateSuggestions(root,box,manage);}
    }catch(e){if(e.name==='AbortError')return;var loader=qs(box,'.sbm-suggestions-loading');if(loader)loader.remove();}
  }

  async function loadSlots(root){
    var service=qs(root,'[name="service_id"]').value,date=qs(root,'[name="date"]').value;if(!service||!date)return;
    var staff=qs(root,'[name="staff_id"]').value,locationId=qs(root,'[name="location_id"]').value,criteria=[service,date,staff,locationId].join('|');
    var slotBox=qs(root,'.sbm-step[data-step="2"] .sbm-slots'),hidden=qs(root,'[name="start_at"]'),selectedValue=(root._sbmSlotCriteria===criteria)?hidden.value:'';
    root._sbmSlotSeq=(root._sbmSlotSeq||0)+1;var seq=root._sbmSlotSeq;
    if(root._sbmSlotController)root._sbmSlotController.abort();if(root._sbmSuggestionController)root._sbmSuggestionController.abort();root._sbmSlotController=new AbortController();
    slotBox.classList.add('is-loading');if(root._sbmSlotCriteria!==criteria||!qs(slotBox,'.sbm-slot'))slotBox.innerHTML='<p>'+esc(data.strings.loading)+'</p>';
    var params=new URLSearchParams({service_id:service,date:date,staff_id:staff,location_id:locationId});
    try{
      var result=await requestSlots(params,'booking|'+criteria,root._sbmSlotController.signal);if(seq!==root._sbmSlotSeq)return;
      root._sbmSlotCriteria=criteria;hidden.value='';slotBox.classList.remove('is-loading');
      if(!result.slots.length){slotBox.innerHTML='<p>'+esc(data.strings.noSlots)+'</p>';loadSuggestions(root,params,slotBox,seq,false);return;}
      slotBox.innerHTML=result.slots.map(function(slot){var selected=selectedValue===slot.value?' is-selected':'';return '<button type="button" class="sbm-slot'+selected+'" data-value="'+esc(slot.value)+'">'+esc(slot.label)+'</button>';}).join('');
      if(selectedValue&&result.slots.some(function(slot){return slot.value===selectedValue;}))hidden.value=selectedValue;
      bindSlotButtons(root,slotBox);
    }catch(e){if(e.name==='AbortError'||seq!==root._sbmSlotSeq)return;slotBox.classList.remove('is-loading');slotBox.innerHTML='<p>'+esc(e.message)+'</p>';}
  }

  function review(root,config){
    var service=config.services.find(function(x){return String(x.id)===qs(root,'[name="service_id"]').value;}),staff=config.staff.find(function(x){return String(x.id)===qs(root,'[name="staff_id"]').value;}),locationItem=config.locations.find(function(x){return String(x.id)===qs(root,'[name="location_id"]').value;});
    var date=qs(root,'[name="date"]').value,selected=qs(root,'.sbm-slot.is-selected');
    var priceLine=hasVisiblePrice(service)?'<br><strong>'+esc(service.price_formatted)+'</strong>':'';
    qs(root,'.sbm-review').innerHTML='<h3>Resumen</h3><p><strong>'+esc(service?service.name:'')+'</strong><br>'+esc(date)+' · '+esc(selected?selected.textContent:'')+'<br>'+esc(staff?staff.name:'Cualquier profesional')+(locationItem?'<br>'+esc(locationItem.name):'')+priceLine+'</p>';
  }

  async function initBooking(root){
    root.style.setProperty('--sbm-primary',data.primaryColor||'#2563eb');root.style.setProperty('--sbm-secondary',data.secondaryColor||'#0f172a');showStoredBookingLink(root);
    try{
      var config=await getConfig();
      var serviceSelect=qs(root,'[name="service_id"]');fillSelect(serviceSelect,config.services,{value:'',label:'Seleccionar servicio'},'');
      var fixedService=Number(root.dataset.service||new URLSearchParams(window.location.search).get('service')||0);if(fixedService){serviceSelect.value=String(fixedService);serviceSelect.closest('label').hidden=true;}
      filterRelations(root,config);
      var dateInput=qs(root,'[name="date"]');dateInput.min=config.min_date;dateInput.max=config.max_date;
      serviceSelect.addEventListener('change',function(){filterRelations(root,config);qs(root,'[name="start_at"]').value='';root._sbmSlotCriteria='';if(dateInput.value)scheduleLoadSlots(root);});
      qs(root,'[name="staff_id"]').addEventListener('change',function(){if(dateInput.value)scheduleLoadSlots(root);});qs(root,'[name="location_id"]').addEventListener('change',function(){if(dateInput.value)scheduleLoadSlots(root);});dateInput.addEventListener('change',function(){scheduleLoadSlots(root);});
      qsa(root,'.sbm-next').forEach(function(btn){btn.addEventListener('click',function(){var current=Number(btn.closest('.sbm-step').dataset.step);if(validateStep(root,current)){if(current===2)review(root,config);activeStep(root,Number(btn.dataset.next));}});});
      qsa(root,'.sbm-back').forEach(function(btn){btn.addEventListener('click',function(){activeStep(root,Number(btn.dataset.back));});});
      qs(root,'form').addEventListener('submit',async function(ev){
        ev.preventDefault();if(!validateStep(root,3))return;var submit=qs(root,'.sbm-submit');submit.disabled=true;submit.textContent=data.strings.sending;
        var form=new FormData(ev.currentTarget),payload={};form.forEach(function(v,k){payload[k]=v;});payload.service_id=Number(payload.service_id);payload.staff_id=Number(payload.staff_id||0);payload.location_id=Number(payload.location_id||0);root._sbmRequestKey=root._sbmRequestKey||requestKey();payload.request_key=root._sbmRequestKey;
        try{
          var result=await api('bookings',{method:'POST',body:JSON.stringify(payload),idempotent:true});root._sbmRequestKey='';clearSlotCache();storeManageUrl(result.manage_url);root.querySelector('.sbm-form').hidden=true;
          var links='<p><a class="sbm-button" href="'+esc(result.manage_url)+'">Gestionar reserva</a>'+(result.whatsapp_url?' <a class="sbm-button sbm-button--whatsapp" target="_blank" rel="noopener" href="'+esc(result.whatsapp_url)+'">Abrir WhatsApp</a>':'')+'</p>';
          setMessage(root,'<h2>¡Reserva registrada!</h2><p>'+esc(result.message)+'</p><p>Este acceso queda guardado en este navegador y también puedes recuperarlo con tu correo y teléfono.</p>'+links,'success');showStoredBookingLink(root);
        }catch(e){if(e.code==='slot_unavailable'||e.code==='staff_unavailable'||e.code==='booking_in_progress'){root._sbmRequestKey='';clearSlotCache();activeStep(root,2);await loadSlots(root);}setMessage(root,esc(e.message),'error');submit.disabled=false;submit.textContent='Confirmar reserva';}
      });
    }catch(e){setMessage(root,esc(e.message),'error');}
  }

  async function manageSlots(root,date){
    var box=qs(root,'.sbm-reschedule .sbm-slots'),hidden=qs(root,'.sbm-reschedule-start');root._sbmManageSeq=(root._sbmManageSeq||0)+1;var seq=root._sbmManageSeq;
    if(root._sbmManageController)root._sbmManageController.abort();if(root._sbmSuggestionController)root._sbmSuggestionController.abort();root._sbmManageController=new AbortController();box.innerHTML='<p>'+esc(data.strings.loading)+'</p>';hidden.value='';
    var params=new URLSearchParams({service_id:root.dataset.service,date:date,staff_id:root.dataset.staff,location_id:root.dataset.location,booking_token:root.dataset.token});
    var key='manage|'+root.dataset.token+'|'+date;
    try{
      var result=await requestSlots(params,key,root._sbmManageController.signal);if(seq!==root._sbmManageSeq)return;
      if(!result.slots.length){box.innerHTML='<p>'+esc(data.strings.noSlots)+'</p>';loadSuggestions(root,params,box,seq,true);return;}
      box.innerHTML=result.slots.map(function(slot){return '<button type="button" class="sbm-slot" data-value="'+esc(slot.value)+'">'+esc(slot.label)+'</button>';}).join('');bindSlotButtons(root,box,'.sbm-reschedule-start');
    }catch(e){if(e.name==='AbortError'||seq!==root._sbmManageSeq)return;box.innerHTML='<p>'+esc(e.message)+'</p>';}
  }

  function initManage(root){
    root.style.setProperty('--sbm-primary',data.primaryColor||'#2563eb');storeManageUrl(window.location.href);
    var toggle=qs(root,'.sbm-toggle-reschedule');if(toggle)toggle.onclick=function(){var panel=qs(root,'.sbm-reschedule');panel.hidden=!panel.hidden;};
    var date=qs(root,'.sbm-reschedule-date');if(date){date.min=data.minDate||'';date.max=data.maxDate||'';date.onchange=function(){manageSlots(root,date.value);};}
    var save=qs(root,'.sbm-reschedule-submit');if(save)save.onclick=async function(){var start=qs(root,'.sbm-reschedule-start').value;if(!start){setMessage(root,data.strings.selectSlot||'Selecciona un horario.','error');return;}save.disabled=true;try{var result=await api('bookings/'+encodeURIComponent(root.dataset.token)+'/reschedule',{method:'POST',body:JSON.stringify({start_at:start})});clearSlotCache();setMessage(root,esc(result.message),'success');setTimeout(function(){window.location.reload();},500);}catch(e){if(e.code==='slot_unavailable'){clearSlotCache();manageSlots(root,date.value);}setMessage(root,esc(e.message),'error');save.disabled=false;}};
    qsa(root,'form[data-confirm]').forEach(function(form){form.addEventListener('submit',function(e){if(!window.confirm(form.dataset.confirm))e.preventDefault();});});
  }

  function initRecovery(root){
    root.style.setProperty('--sbm-primary',data.primaryColor||'#2563eb');showStoredBookingLink(root);var form=qs(root,'form');if(!form)return;
    form.addEventListener('submit',async function(ev){ev.preventDefault();var submit=qs(form,'button[type="submit"]');submit.disabled=true;var fd=new FormData(form),payload={};fd.forEach(function(v,k){payload[k]=v;});try{var result=await api('bookings/recover',{method:'POST',body:JSON.stringify(payload)});if(result.manage_url){storeManageUrl(result.manage_url);window.location.href=result.manage_url;return;}if(result.bookings&&result.bookings.length){storeManageUrl(result.bookings[0].manage_url);var cards='<div class="sbm-recovered-list">'+result.bookings.map(function(item){return '<a class="sbm-recovered-item" href="'+esc(item.manage_url)+'"><strong>'+esc(item.service)+'</strong><span>'+esc(item.date)+' · '+esc(item.time)+'</span><small>'+esc(item.status)+'</small></a>';}).join('')+'</div>';setMessage(root,'<h3>Selecciona la reserva</h3>'+cards,'success');submit.disabled=false;return;}setMessage(root,esc(result.message),'success');submit.disabled=false;}catch(e){setMessage(root,esc(e.message),'error');submit.disabled=false;}});
  }

  document.addEventListener('DOMContentLoaded',function(){qsa(document,'.sbm-booking').forEach(initBooking);qsa(document,'.sbm-manage').forEach(initManage);qsa(document,'.sbm-recovery').forEach(initRecovery);});
})();
