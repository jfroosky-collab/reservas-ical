(function(){
"use strict";
function parseDate(s){var p=s.split("-").map(Number);return new Date(p[0],p[1]-1,p[2],12,0,0,0)}
function fmt(d){return d.getFullYear()+"-"+String(d.getMonth()+1).padStart(2,"0")+"-"+String(d.getDate()).padStart(2,"0")}
function add(d,n){var x=new Date(d);x.setDate(x.getDate()+n);return x}
function esc(s){return String(s).replace(/[&<>"']/g,function(c){return {"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#039;"}[c]})}
document.querySelectorAll(".riv-property").forEach(function(root){
 var blocked;try{blocked=new Set(JSON.parse(root.dataset.blocked||"[]"))}catch(e){blocked=new Set()}
 var minNights=parseInt(root.dataset.minNights||"1",10),today=root.dataset.today,seasons=[];try{seasons=JSON.parse(root.dataset.seasons||"[]")}catch(e){seasons=[]}
 var priceNotes='';try{priceNotes=JSON.parse(root.dataset.priceNotes||'""')}catch(e){priceNotes=''}
 var month=new Date(),first=parseDate(today);month=new Date(first.getFullYear(),first.getMonth(),1,12);
 var start=null,end=null,days=root.querySelector(".riv-days"),label=root.querySelector(".riv-month-label"),summary=root.querySelector(".riv-date-summary"),form=root.querySelector(".riv-form"),submit=form.querySelector(".riv-submit");
 var inField=form.querySelector('[name="checkin"]'),outField=form.querySelector('[name="checkout"]'),feedback=form.querySelector(".riv-feedback"),pricingBox=root.querySelector(".riv-pricing-summary");
 function dateBlocked(s){return blocked.has(s)}
 function rangeFree(a,b){for(var d=parseDate(a);d<parseDate(b);d=add(d,1)){if(dateBlocked(fmt(d)))return false}return true}
 function render(){
  label.textContent=month.toLocaleDateString("pt-PT",{month:"long",year:"numeric"});
  days.innerHTML="";
  var offset=(new Date(month.getFullYear(),month.getMonth(),1).getDay()+6)%7;
  for(var i=0;i<offset;i++){var blank=document.createElement("span");blank.setAttribute("aria-hidden","true");days.appendChild(blank)}
  var count=new Date(month.getFullYear(),month.getMonth()+1,0).getDate();
  for(var n=1;n<=count;n++){
   var d=new Date(month.getFullYear(),month.getMonth(),n,12),s=fmt(d),b=document.createElement("button");
   b.type="button";b.className="riv-day";b.textContent=n;b.dataset.date=s;b.setAttribute("aria-label",d.toLocaleDateString("pt-PT"));
   var isPast=s<today,disabled=isPast||dateBlocked(s);
   // A blocked date may still be selected as checkout, because iCal DTEND is exclusive.
   if(start&&!end&&s>start){disabled=isPast||!rangeFree(start,s)}
   b.disabled=disabled;
   if(s===today)b.classList.add("riv-today");
   if(s===start||s===end)b.classList.add("riv-selected");
   if(start&&end&&s>start&&s<end)b.classList.add("riv-in-range");
   if(start&&!end&&s>start&&!rangeFree(start,s))b.title="O período inclui datas indisponíveis";
   b.addEventListener("click",function(ev){
    var chosen=ev.currentTarget.dataset.date;
    if(!start||end||chosen<=start){start=chosen;end=null}
    else {if(!rangeFree(start,chosen)){start=chosen;end=null;feedback.textContent="O período inclui datas indisponíveis. Escolha outras datas.";feedback.className="riv-feedback riv-error"}
      else if((Date.parse(chosen)-Date.parse(start))/86400000<minNights){feedback.textContent="A estadia mínima é de "+minNights+" noite(s).";feedback.className="riv-feedback riv-error";return}
      else {end=chosen;feedback.textContent="";feedback.className="riv-feedback"}}
    inField.value=start||"";outField.value=end||"";updateSummary();render();
   });
   days.appendChild(b)
  }
 }
 function getNightPrice(date){
  var md=fmt(date).slice(5);
  for(var i=0;i<seasons.length;i++){
   var a=seasons[i].start,b=seasons[i].end,match=(a<=b)?(md>=a&&md<=b):(md>=a||md<=b);
   if(match)return Number(seasons[i].price);
  }
  return null;
 }
 function money(v){return new Intl.NumberFormat("pt-PT",{style:"currency",currency:"EUR"}).format(v)}
 function calculatePrice(){
  if(!start||!end)return null;
  var groups=[],total=0,nights=0;
  for(var d=parseDate(start);d<parseDate(end);d=add(d,1)){
   var price=getNightPrice(d);if(price===null||!Number.isFinite(price))return null;
   var ds=fmt(d),last=groups.length-1;total+=price;nights++;
   if(last>=0&&groups[last].price===price&&groups[last].end===ds){groups[last].end=fmt(add(d,1));groups[last].nights++}
   else groups.push({start:ds,end:fmt(add(d,1)),price:price,nights:1});
  }
  return {groups:groups,total:total,nights:nights};
 }
 function updateSummary(){
  if(start&&end)summary.textContent="Entrada: "+parseDate(start).toLocaleDateString("pt-PT")+" · Saída: "+parseDate(end).toLocaleDateString("pt-PT")+" · "+((Date.parse(end)-Date.parse(start))/86400000)+" noite(s)";
  else if(start)summary.textContent="Entrada: "+parseDate(start).toLocaleDateString("pt-PT")+". Agora selecione a saída.";
  else summary.textContent="Selecione a data de entrada e depois a data de saída.";
  var calc=calculatePrice();
  if(start&&end){
   if(!calc){pricingBox.innerHTML='<p class="riv-price-warning">Não existe preço configurado para todas as noites selecionadas. Contacte o alojamento.</p>';}
   else {
    var html='<div class="riv-price-lines">';
    calc.groups.forEach(function(g){var lastNight=add(parseDate(g.end),-1);html+='<div>'+esc('De '+parseDate(g.start).toLocaleDateString('pt-PT',{day:'numeric',month:'short'})+' a '+lastNight.toLocaleDateString('pt-PT',{day:'numeric',month:'short'}))+': <strong>'+esc(money(g.price))+' / noite</strong> <small>('+g.nights+' noites)</small></div>'});
    html+='</div><div class="riv-price-total">Total estimado: <strong>'+esc(money(calc.total))+'</strong></div><small class="riv-price-note">Valor indicativo, sujeito a confirmação pelo proprietário.</small>';
    if(priceNotes && String(priceNotes).trim()){html+='<div class="riv-price-custom-notes">'+String(priceNotes).split(/\r?\n/).map(function(line){return esc(line)}).join('<br>')+'</div>';}
    pricingBox.innerHTML=html;
   }
  } else pricingBox.innerHTML='';
  submit.disabled=!(start&&end&&calc);
 }
 root.querySelector(".riv-prev").addEventListener("click",function(){month=new Date(month.getFullYear(),month.getMonth()-1,1,12);render()});
 root.querySelector(".riv-next").addEventListener("click",function(){month=new Date(month.getFullYear(),month.getMonth()+1,1,12);render()});
 form.addEventListener("submit",function(ev){
  ev.preventDefault();if(!start||!end)return;
  if(!calculatePrice()){feedback.textContent="Não existe preço configurado para todas as noites selecionadas.";feedback.className="riv-feedback riv-error";return}
  if(!rangeFree(start,end)){feedback.textContent="As datas deixaram de estar disponíveis. Escolha outro período.";feedback.className="riv-feedback riv-error";return}
  submit.disabled=true;submit.textContent=RIVData.strings.sending;feedback.textContent="";
  var data=new FormData(form);data.append("action","riv_submit_request");data.append("nonce",RIVData.nonce);
  fetch(RIVData.ajaxUrl,{method:"POST",credentials:"same-origin",body:data}).then(function(r){return r.json()}).then(function(res){
   feedback.textContent=res.data&&res.data.message?res.data.message:"Não foi possível enviar o pedido.";
   feedback.className="riv-feedback "+(res.success?"riv-success":"riv-error");
   if(res.success){form.reset();start=null;end=null;inField.value="";outField.value="";updateSummary();render()}
  }).catch(function(){feedback.textContent="Erro de comunicação. Tente novamente.";feedback.className="riv-feedback riv-error"}).finally(function(){submit.textContent="Enviar pedido de reserva";submit.disabled=!(start&&end&&calculatePrice())})
 });
 render();updateSummary();
});
})();