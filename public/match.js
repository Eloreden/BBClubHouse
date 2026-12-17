(() => {
 'use strict';
 const app=document.getElementById('match-app'); if(!app)return;
 const cfg=JSON.parse(app.dataset.config), form=document.getElementById('match-form');
 const key=`clubhouse:match:v1:${cfg.user}:${cfg.id}`, status=document.getElementById('save-status'), error=document.getElementById('match-error');
 const steps=[...document.querySelectorAll('[data-step]')], buttons=[...document.querySelectorAll('[data-go]')];
 const order=['scheduled','pre','live','post','review','closed'];let current=steps.findIndex(s=>s.dataset.phase===cfg.phase), revision=cfg.revision;
 const available=p=>order.indexOf(p)<=order.indexOf(cfg.phase) || (cfg.mode==='free' && ['pre','live','post'].includes(cfg.phase) && ['pre','live','post'].includes(p));
 let blocked=false, dirty=false, cacheOK=true, timer, request=null, acting=false;
 const controls=()=>[...form.querySelectorAll('input[name],select[name],textarea[name]')].filter(el=>!el.matches(':disabled'));
 const collect=()=>Object.assign({},cfg.document,Object.fromEntries(controls().map(el=>[el.name,el.value])));
 const message=(text)=>{error.textContent=text;error.hidden=!text;};
 function cache(){if(!cfg.editable || blocked)return;try{localStorage.setItem(key,JSON.stringify({version:1,revision,phase:cfg.phase,document:collect(),dirty,updated:Date.now()}));cacheOK=true;}catch{cacheOK=false;status.textContent=cfg.ui.noCache;}}
 function conflict(text){blocked=true;clearTimeout(timer);document.getElementById('cache-conflict').hidden=false;message(text||cfg.ui.conflict);}
 function show(index){
  current=Math.max(0,Math.min(steps.length-1,index));
  steps.forEach((s,i)=>s.hidden=i!==current);
  buttons.forEach(b=>{b.setAttribute('aria-current',b.dataset.go===steps[current].dataset.step?'step':'false');const p=steps.find(s=>s.dataset.step===b.dataset.go).dataset.phase;b.disabled=!available(p);});
  document.getElementById('step-prev').disabled=current===0;
  const next=steps[current+1];document.getElementById('step-next').disabled=!next || !available(next.dataset.phase);
  const hash='#'+steps[current].dataset.step;
  if(location.hash!==hash)history.replaceState(null,'',location.pathname+location.search+hash);
 }
 function validPhase(stage,side=''){
  for(const el of controls().filter(el=>(!stage || el.closest('[data-step]')?.dataset.phase===stage) && (!side || el.name.startsWith(side+'_'))))if(!el.checkValidity()){
   show(steps.indexOf(el.closest('[data-step]')));const details=el.closest('details');if(details)details.open=true;el.reportValidity();return false;
  }return true;
 }
 function apply(data){
  for(const el of form.querySelectorAll('input[name],select[name],textarea[name]'))if(Object.hasOwn(data,el.name))el.value=data[el.name];
  document.querySelectorAll('[data-advance-row]').forEach(row=>{if(data[row.dataset.prefix+'type'] && data[row.dataset.prefix+'type']!=='none'){row.hidden=false;row.querySelector('fieldset').disabled=false;}});
  document.querySelectorAll('[data-injury-for]').forEach(row=>revealInjuries(row.dataset.injuryFor));
  document.querySelectorAll('[data-mvp-side]').forEach(section=>{
   const mode=section.querySelector('[data-mvp-mode]');
   const prefix=section.dataset.mvpSide+'_mvp_';
   if(!Object.hasOwn(data,mode.name) && ['d6',1,2,3,4,5,6].some(field=>data[prefix+field]))mode.value='dice';
   syncMvp(section);
  });
 }
 async function save(){
  if(cfg.phase==='scheduled')return true;
  if(!cfg.editable || blocked || acting)return false;
  if(request){await request;return dirty?save():true;}
  if(!dirty)return true;
  const sent=collect();status.textContent=cfg.ui.loading;
  request=(async()=>{
   try{
    const response=await fetch(location.pathname+location.search,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:cfg.csrf,revision,action:'save',document:sent})});
    const result=await response.json();
    if(response.status===409){conflict(result.error);return false;}
    if(!response.ok){message(result.error||cfg.ui.offline);return false;}
    revision=result.revision;cfg.document=sent;
    dirty=JSON.stringify(collect())!==JSON.stringify(sent);cache();
    status.textContent=cacheOK?cfg.ui.saved:cfg.ui.savedServer;message('');return true;
   }catch{status.textContent=cfg.ui.offline;cache();return false;}
  })();
  const ok=await request;request=null;if(ok && dirty)timer=setTimeout(save,600);return ok;
 }
 function changed(e){if(!cfg.editable||blocked||e?.target&&!e.target.name)return;
  const mvpSection=e?.target?.closest('[data-mvp-side]');
  if(mvpSection)syncMvp(mvpSection);
  if(e?.target?.name && /^(h|a)_(p[0-9]+|star_[a-z0-9_]+)_td$/.test(e.target.name)){
   const side=e.target.name[0],total=[...form.querySelectorAll(`input[name^="${side}_p"][name$="_td"],input[name^="${side}_star_"][name$="_td"]`)].reduce((n,el)=>n+(Number(el.value)||0),0);
   const score=form.elements.namedItem(side+'_score');if(score)score.value=total;
  }
  dirty=true;cache();status.textContent=cacheOK?cfg.ui.local:cfg.ui.noCache;clearTimeout(timer);timer=setTimeout(save,800);preview();
 }
 let pendingAction=null;
 async function action(name,extra={},confirmed=false){
  if(acting||(blocked&&name!=='reset'))return;
  if(name==='begin')extra.mode=document.getElementById('report-mode')?.value||'guided';
  const stage=({start:'pre',finish_live:'live',lock_roster:'post',confirm:'post',master_confirm:'post'})[name];
  if(stage && !validPhase(stage,name==='lock_roster'?extra.side:name==='confirm'?cfg.ownSide:''))return;
  if(!['begin','roll','special_recruit','repair_advance_roll'].includes(name) && !confirmed){
   pendingAction={name,extra};
   const final=['master_confirm','automate_assignment'].includes(name);
   document.getElementById('transition-confirm-text').textContent=name==='reset'?(cfg.phase==='scheduled'?cfg.ui.resetStartConfirm:cfg.ui.resetConfirm):final?cfg.ui.finalConfirm:name==='confirm'?cfg.ui.coachConfirm:cfg.ui.confirm;
   document.getElementById('confirm-phase').textContent=name==='reset'?cfg.ui.resetReport:final?cfg.ui.validateReport:name==='confirm'?cfg.ui.confirmReport:cfg.ui.confirmStep;
   document.getElementById('transition-confirm').hidden=false;document.getElementById('confirm-phase').focus();return;
  }
  document.getElementById('transition-confirm').hidden=true;
  if(name==='reset' && cfg.phase==='scheduled'){
   clearTimeout(timer);try{localStorage.removeItem(key);}catch{}
   const reportMode=document.getElementById('report-mode');if(reportMode)reportMode.value='guided';
   cfg.document={};dirty=false;blocked=false;pendingAction=null;
   document.getElementById('cache-conflict').hidden=true;message('');status.textContent=cfg.ui.selectMode;show(0);return;
  }
  if(!['begin','reset'].includes(name) && cfg.editable && !await save())return;
  if(name==='reset'){clearTimeout(timer);if(request)await request;}
  acting=true;document.querySelectorAll('[data-action],[data-hire-side],[data-special-recruit]').forEach(b=>b.disabled=true);cache();
  try{
   const response=await fetch(location.pathname+location.search,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({csrf:cfg.csrf,revision,document:name==='reset'?{}:collect(),action:name,team_revisions:cfg.teamRevisions,...extra})});
   const result=await response.json();
   if(response.status===409)conflict(result.error);
   else if(!response.ok){if(result.step){const target=steps.findIndex(s=>s.dataset.step===result.step);if(target>=0)show(target);}message(result.error||cfg.ui.offline);}
   else{
    try{localStorage.removeItem(key);}catch{}dirty=false;
    if(result.phase && result.phase!==cfg.phase){
     const stayInPost=result.phase==='post' && steps[current]?.dataset.phase==='post';
     const landing=({scheduled:'begin',pre:'fans',live:'report',post:'casualties',review:'review',closed:'final'})[result.phase];
     if(!stayInPost && landing)history.replaceState(null,'',location.pathname+location.search+'#'+landing);
    }
    location.reload();return;
   }
  }catch{message(cfg.ui.offline);}
  acting=false;document.querySelectorAll('[data-action],[data-hire-side],[data-special-recruit]').forEach(b=>b.disabled=false);
 }
 const value=name=>form.elements.namedItem(name)?.value??'';
 const number=name=>value(name)===''?NaN:Number(value(name));
 const formatNumber=new Intl.NumberFormat(document.documentElement.lang,{useGrouping:'always'}).format;
 const money=n=>formatNumber(n)+' gp';
 const out=(id,text)=>{const el=document.getElementById(id);if(el)el.textContent=text;};
 function syncMvp(section){
  const dice=section.querySelector('[data-mvp-mode]').value==='dice';
  for(const panel of section.querySelectorAll('[data-mvp-panel]')){
   const hidden=(panel.dataset.mvpPanel==='dice')!==dice;
   panel.hidden=hidden;
   panel.disabled=hidden;
  }
  const candidates=[...section.querySelectorAll('.match-mvp-candidates select')];
  const seen=new Set();
  for(const select of candidates){
   select.setCustomValidity(select.value && seen.has(select.value)?cfg.ui.mvpDuplicate:'');
   if(select.value)seen.add(select.value);
  }
  const winner=candidates[number(section.dataset.mvpSide+'_mvp_d6')-1];
  const result=section.querySelector('[data-mvp-result]');
  result.hidden=!dice || seen.size!==candidates.length || !winner?.value;
  result.textContent=result.hidden?'':cfg.ui.mvpResult.replace('{player}',()=>winner.selectedOptions[0].textContent);
 }
 function previewAdvanceRow(row){
  const prefix=row.dataset.prefix,type=row.querySelector('[data-advance-type]')?.value||'none',pendingDie=Number(row.dataset.pendingDie||0);
  const pendingRandom=type==='pending' && !!row.dataset.pendingOptions,pendingStat=type==='pending' && pendingDie>0;
  const display={skill:type==='selected'||type==='random'||type==='stat'||type==='pending',category:type==='random','random-dice':type==='random','stat-die':type==='stat','stat-choice':type==='stat'||pendingStat,'roll-button':type==='random'||type==='stat'};
  row.querySelectorAll('[data-advance-show]').forEach(el=>el.hidden=!display[el.dataset.advanceShow]);
  row.querySelectorAll('input[name]').forEach(el=>el.required=type==='random'&&el.name.includes('_d6_') || type==='stat'&&el.name.endsWith('_d8'));
  const skill=row.querySelector('[data-advance-skill]');if(skill)skill.required=type==='selected'||type==='random'||pendingRandom;
  const result=row.querySelector('[data-advance-result]');if(result)result.textContent='';
  let choices=null;
  if(type==='random'){
   const category=value(prefix+'category'),dice=[1,2].map(attempt=>[number(prefix+`d6_${attempt}_1`),number(prefix+`d6_${attempt}_2`)]);
   if(dice.every(pair=>pair.every(n=>Number.isInteger(n)&&n>=1&&n<=6))){choices=dice.map(([a,b])=>cfg.skillRollTable[category]?.[(a<=3?0:6)+b-1]);if(result)result.textContent=choices.every(Boolean)?cfg.ui.rolledSkills+': '+choices.join(' / '):'';}
  }else if(pendingRandom){try{choices=JSON.parse(row.dataset.pendingOptions);}catch{choices=[];}}
  if(skill){for(const option of skill.options)option.disabled=!!option.value && choices!==null && !choices.includes(option.value);if(skill.selectedOptions[0]?.disabled)skill.value='';}
  if(type==='stat'||pendingStat){
   const die=type==='stat'?number(prefix+'d8'):pendingDie,allowed={1:['av'],2:['av','pa'],3:['av','ma','pa'],4:['av','ma','pa'],5:['ma','pa'],6:['ag','ma'],7:['ag','st'],8:['ma','st','ag','pa','av']}[die]||[];
   const stat=form.elements.namedItem(prefix+'stat');if(stat){for(const option of stat.options)option.disabled=!!option.value && !allowed.includes(option.value);if(stat.selectedOptions[0]?.disabled)stat.value='';}
   if(result && allowed.length)result.textContent=cfg.ui.allowedStats+': '+allowed.map(s=>s.toUpperCase()).join(', ');
  }
 }
 function previewAdvances(){document.querySelectorAll('[data-advance-row]').forEach(row=>previewAdvanceRow(row));}
 function previewCurrentSpp(){
  document.querySelectorAll('[data-current-spp]').forEach(output=>{
   const player=output.closest('[data-advance-player]'),prefix=player.dataset.advancePlayer,side=prefix[0];
   const mvpField=value(side+'_mvp_mode')==='dice'?value(side+'_mvp_d6'):'player';
   const mvp=value(`${side}_mvp_${mvpField}`)===player.dataset.sppId?4:0;
   const total=Number(player.dataset.sppBase)
    +(number(prefix+'_td')||0)*Number(player.dataset.sppTd)
    +(number(prefix+'_cas')||0)*Number(player.dataset.sppCas)
    +(number(prefix+'_completions')||0)*Number(player.dataset.sppCompletion)
    +(number(prefix+'_throws')||0)+(number(prefix+'_interceptions')||0)*2
    +(number(prefix+'_landings')||0)+(number(prefix+'_prayer_spp')||0)+mvp;
   output.textContent=String(total);
  });
 }
 function journeyAdvancementValue(side,pid,p){
  let added=0;const categories=p.journeyCategories?.[pid];if(!categories)return 0;
  for(let slot=1;slot<=6;slot++){
   const prefix=`${side}_p${pid}_advance_${slot}_`,type=value(prefix+'type');if(!type||type==='none')break;
   const stat=value(prefix+'stat'),skill=value(prefix+'skill');
   if((type==='stat'||type==='pending')&&stat){added+=({ma:20000,st:60000,ag:30000,pa:20000,av:10000})[stat]||0;continue;}
   if(skill){const info=cfg.skillMeta?.[skill];if(info){added+=(categories.primary.includes(info.category)?20000:40000)+(info.elite?10000:0);}}
  }
  return added;
 }
 function rosterCost(side,p){
  let cost=0;
  for(let slot=1;slot<=16;slot++){const position=value(`${side}_hire_${slot}_position`);if(position!=='')cost+=Number(p.prices[position]||0);}
  for(const [kind,old] of Object.entries(p.staff||{})){const next=number(`${side}_staff_${kind}`);if(Number.isFinite(next) && next>old)cost+=(next-old)*(kind==='rerolls'?p.rerollCost:kind==='apothecary'?50000:10000);}
  for(const [pid,price] of Object.entries(p.journeyCosts||{})){
   const total=Number(price)+(p.specialFree?.[pid]?0:journeyAdvancementValue(side,pid,p)),output=document.querySelector(`[data-journey-price="${side}_${pid}"]`);
   if(output)output.textContent=cfg.ui.journeyPrice+': '+money(total);
   if(value(`${side}_journey_keep_${pid}`)==='keep')cost+=total;
  }
  return cost;
 }
 function previewStars(side,bank){
  document.querySelectorAll(`[data-star-contract="${side}"]`).forEach(row=>{
   const decision=row.querySelector('select[name$="_decision"]')?.value,output=row.querySelector('[data-star-status]'),cost=Number(row.dataset.starCost);
   if(!output)return;
   if(decision==='leave')output.textContent=cfg.ui.starLeaves;
   else if(decision==='keep' && Number.isFinite(bank)){
    if(bank>=cost){bank-=cost;output.textContent=cfg.ui.starCanStay+' · '+money(cost)+' · '+cfg.ui.finalBank+': '+money(bank);}
    else output.textContent=cfg.ui.starMustLeave;
   }else output.textContent='';
  });
 }
 function previewInducements(side,budget){
  const p=cfg.preview[side];let cost=0;
  for(const [id,item] of Object.entries(p.inducements||{}))cost+=(number(`${side}_ind_${id}`)||0)*item.cost;
  for(let slot=1;slot<=3;slot++){
   const position=value(`${side}_merc_${slot}_position`),skill=value(`${side}_merc_${slot}_skill`);
   const select=form.elements.namedItem(`${side}_merc_${slot}_skill`),primary=p.primaries[position]||'';
   if(select){for(const option of select.options)option.disabled=!!option.value && (!primary.includes(cfg.skillMeta[option.value]?.category||'?'));if(select.selectedOptions[0]?.disabled)select.value='';}
   if(position!=='')cost+=(p.prices[position]||0)+30000+(value(`${side}_merc_${slot}_skill`)?50000:0);
  }
  for(let slot=1;slot<=2;slot++)cost+=p.starPrices[value(`${side}_star_${slot}`)]||0;
  const prayers=number(`${side}_ind_prayers`)||0,rookies=number(`${side}_ind_riotous_rookies`)||0;
  const prayerDetail=document.querySelector(`[data-prayers="${side}"]`),rookieDetail=document.querySelector(`[data-rookies="${side}"]`);
  if(prayerDetail){prayerDetail.hidden=prayers===0;for(let i=1;i<=3;i++){const el=form.elements.namedItem(`${side}_prayer_${i}_d16`);if(el)el.required=i<=prayers;}}
  if(rookieDetail){rookieDetail.hidden=rookies===0;for(let i=1;i<=2;i++){const el=form.elements.namedItem(`${side}_rookies_d3_${i}`);if(el)el.required=rookies>0;}}
  out(side+'-inducement-cost',cfg.ui.inducementCost+': '+money(cost)+' · '+cfg.ui.remaining+': '+money(budget-cost));
 }
 function previewWinnings(){
  const sides=['h','a'];
  const factors={},scores={},winnings={};
  for(const side of sides){
   const {fans,factor}=cfg.preview[side];
   factors[side]=factor??fans+number(side+'_fans_d3');
   scores[side]=number(side+'_score');
   const total=factors[side];
   out(side+'-match-fans',Number.isFinite(total)?`${fans} + ${total-fans} = ${total}`:'—');
  }
  const attendance=factors.h+factors.a;
  out('match-attendance',Number.isFinite(attendance)?`${factors.h} + ${factors.a} = ${attendance}`:'—');
  const spectators=document.getElementById('match-spectators');
  if(spectators)spectators.textContent=Number.isFinite(attendance)?cfg.ui.spectators.replace('{number}',formatNumber(attendance*1000)):'';
  for(const side of sides){
   const liveStall=value(side+'_stall')==='1';
   const stallCell=document.querySelector(`[data-stall-side="${side}"]`);
   if(stallCell){
    const fieldset=stallCell.querySelector('[data-stall-post]');
    fieldset.hidden=fieldset.disabled=liveStall;
    stallCell.querySelector('[data-stall-recorded]').hidden=!liveStall;
   }
   const bonus=liveStall||value(side+'_stall_post')==='1'?0:1;
   const winningsTotal=(attendance/2+scores[side]+bonus)*10000;
   winnings[side]=winningsTotal;
   out(side+'-winnings-formula',Number.isFinite(winningsTotal)?`(${attendance} ÷ 2 + ${scores[side]} + ${bonus}) × ${formatNumber(10000)}`:'—');
   out(side+'-winnings',Number.isFinite(winningsTotal)?money(winningsTotal):'—');
  }
  const resultKnown=sides.every(side=>Number.isFinite(scores[side]));
  const draw=resultKnown && scores.h===scores.a;
  const fanRolls=document.getElementById('match-dedicated-fans-rolls');
  if(fanRolls){
   fanRolls.hidden=fanRolls.disabled=draw;
   document.getElementById('match-dedicated-fans-draw').hidden=!draw;
   for(const die of fanRolls.querySelectorAll('select'))die.required=resultKnown&&!draw;
  }
  return winnings;
 }
 function preview(){
  previewAdvances();
  previewCurrentSpp();
  const winnings=previewWinnings();
  document.querySelectorAll('[data-count]').forEach(el=>{const prefix=el.dataset.count;el.textContent=`TD ${number(prefix+'_td')||0} · CAS ${number(prefix+'_cas')||0}`;});
  const sum=number('h_weather_d6')+number('a_weather_d6');
  out('weather-result',Number.isFinite(sum)?cfg.ui.weather[sum===2?0:sum===3?1:sum===11?3:sum===12?4:2]:'');
  const ctv={};for(const s of ['h','a'])ctv[s]=cfg.preview[s].ctv+cfg.preview[s].missing*(cfg.preview[s].costs[value(s+'_journey')]||0);
  for(const s of ['h','a']){
   const o=s==='h'?'a':'h',p=cfg.preview[s],fund=ctv[s]<ctv[o]?ctv[o]-ctv[s]+(number(o+'_spend')||0):0;
   const budget=fund+(number(s+'_spend')||0);
   out(s+'-inducement-budget',cfg.ui.ctv+': '+money(ctv[s])+' · '+cfg.ui.fund+': '+money(fund)+' · '+cfg.ui.budget+': '+money(budget));
   previewInducements(s,budget);
   const rosterSpend=rosterCost(s,p),bank=p.treasury+winnings[s]-rosterSpend;
   const moneyLine=document.getElementById(s+'-roster-money');
   if(moneyLine){
    moneyLine.textContent=Number.isFinite(bank)
     ?`${cfg.ui.postCash}: ${money(p.treasury)} + ${cfg.ui.postWinnings}: ${money(winnings[s])} − ${cfg.ui.postSpend}: ${money(rosterSpend)} = ${cfg.ui.postBalance}: ${money(bank)}`
     :`${cfg.ui.postCash}: ${money(p.treasury)}`;
    moneyLine.classList.toggle('overspent',Number.isFinite(bank) && bank<0);
   }
   const die=number(s+'_expenses_d6');let kind=0;
   out(s+'-bank',Number.isFinite(bank)?cfg.ui.bankBeforeExpenses+': '+money(bank):'');
   if(!Number.isFinite(bank)){out(s+'-expenses','');previewStars(s,NaN);continue;}
   if(bank<100000){out(s+'-expenses',cfg.ui.noRoll);previewStars(s,bank);continue;}
   if(!Number.isInteger(die)||die<1||die>6){out(s+'-expenses','');previewStars(s,NaN);continue;}
   kind=[[1,0,0,0,0,0],[1,1,0,0,0,0],[2,1,1,0,0,0],[2,2,1,1,0,0],[3,2,2,1,1,0],[3,3,2,2,1,1]][Math.min(5,Math.floor(bank/100000)-1)][die-1];
   let after=bank;if(kind===1)after=bank-number(s+'_expenses_d3')*10000;if(kind===2)after=Math.floor(bank/2/5000)*5000;if(kind===3)after=(number(s+'_safe_d6_1')+number(s+'_safe_d6_2'))*10000;
   out(s+'-expenses',cfg.ui.expenseKinds[kind]+' · '+(Number.isFinite(after)?cfg.ui.finalBank+': '+money(after):cfg.ui.extraDice));
   previewStars(s,after);
  }
 }
 function revealInjuries(prefix){
  const entries=[...document.querySelectorAll(`[data-injury-for="${prefix}"]`)];
  let count=Number(value(prefix+'_injury_count'))||0;for(const row of entries){
   const index=Number(row.dataset.injuryNumber),filled=value(prefix+'_injury'+(index===1?'':'_'+index)+'_d16')!=='';
   if(filled)count=Math.max(count,index);
  }
  entries.forEach(row=>{row.hidden=Number(row.dataset.injuryNumber)>count;revealCasualtyDetail(row);});
  updateCasualtySummary(prefix);
  const button=document.querySelector(`[data-more-injury="${prefix}"]`);if(button)button.disabled=count>=entries.length;
 }
 function updateCasualtySummary(prefix){
  const player=document.querySelector(`[data-casualty-player="${prefix}"]`),summary=player?.querySelector('[data-casualty-summary]');
  if(!summary)return;
  const parts=[...player.querySelectorAll('[data-casualty-outcome]')]
   .filter(select=>select.value)
   .map(select=>select.selectedOptions[0].textContent.split(' — ',1)[0]);
  summary.textContent=parts.length?' ('+parts.join('; ')+')':'';
 }
 function revealCasualtyDetail(row){
  const select=row.querySelector('[data-casualty-outcome]'),outcome=select?.value||'';
  const detail=row.querySelector('[data-casualty-detail]'),die=row.querySelector('[data-casualty-characteristic]');
  if(!detail||!die)return;
  const lasting=outcome==='lasting_injury' || /^\d+$/.test(outcome) && select.dataset.casualtyLegacyBand==='lasting_injury';
  detail.hidden=!lasting;
  die.required=!row.hidden && lasting && !die.disabled;
 }
 document.querySelectorAll('[data-casualty-outcome]').forEach(el=>el.addEventListener('change',()=>{const row=el.closest('[data-injury-for]');revealCasualtyDetail(row);updateCasualtySummary(row.dataset.injuryFor);}));
 document.querySelectorAll('[data-more-injury]').forEach(b=>b.addEventListener('click',()=>{
  const prefix=b.dataset.moreInjury,entries=[...document.querySelectorAll(`[data-injury-for="${prefix}"]`)];
  const next=entries.find(row=>row.hidden);if(next){next.hidden=false;next.querySelector('input')?.focus();}
  b.disabled=!entries.some(row=>row.hidden);
 }));
 document.querySelectorAll('[data-add]').forEach(b=>b.addEventListener('click',()=>{const el=form.elements.namedItem(b.dataset.add);if(!el||el.disabled)return;el.value=Math.min(99,(Number(el.value)||0)+1);el.dispatchEvent(new Event('input',{bubbles:true}));}));
 document.querySelectorAll('[data-add-hire]').forEach(b=>b.addEventListener('click',()=>{const row=[...document.querySelectorAll(`[data-hire-row="${b.dataset.addHire}"]`)].find(el=>el.hidden);if(row){row.hidden=false;row.querySelector('select')?.focus();}b.disabled=![...document.querySelectorAll(`[data-hire-row="${b.dataset.addHire}"]`)].some(el=>el.hidden);}));
 document.querySelectorAll('[data-add-advance]').forEach(b=>b.addEventListener('click',()=>{const rows=[...b.closest('[data-advance-player]').querySelectorAll('[data-advance-row]')],row=rows.find(el=>el.hidden);if(row){row.hidden=false;row.querySelector('fieldset').disabled=false;row.querySelector('[data-advance-type]')?.focus();}b.disabled=!rows.some(el=>el.hidden);changed();}));
 document.querySelectorAll('[data-advance-row]').forEach(row=>row.addEventListener('change',e=>{const prefix=row.dataset.prefix;if(e.target.name===prefix+'stat' && e.target.value){const skill=row.querySelector('[data-advance-skill]');if(skill)skill.value='';}if(e.target.name===prefix+'skill' && e.target.value){const stat=form.elements.namedItem(prefix+'stat');if(stat)stat.value='';}}));
 document.getElementById('confirm-phase').addEventListener('click',()=>{if(pendingAction)action(pendingAction.name,pendingAction.extra,true);});
 document.getElementById('cancel-phase').addEventListener('click',()=>{pendingAction=null;document.getElementById('transition-confirm').hidden=true;});
 form.addEventListener('submit',e=>e.preventDefault());form.addEventListener('input',changed);form.addEventListener('change',changed);
 buttons.forEach(b=>b.addEventListener('click',()=>show(steps.findIndex(s=>s.dataset.step===b.dataset.go))));
 document.getElementById('step-prev').addEventListener('click',()=>show(current-1));document.getElementById('step-next').addEventListener('click',()=>show(current+1));
 document.querySelectorAll('[data-save-now]').forEach(b=>b.addEventListener('click',()=>{dirty=true;cache();save();}));
 document.querySelectorAll('[data-action]').forEach(b=>b.addEventListener('click',()=>action(b.dataset.action,b.dataset.side?{side:b.dataset.side}:{})));
 document.querySelectorAll('[data-roll]').forEach(b=>b.addEventListener('click',()=>{
  if(b.hasAttribute('data-mvp-roll')){
   const invalid=[...b.closest('[data-mvp-side]').querySelectorAll('.match-mvp-candidates select')].find(select=>!select.checkValidity());
   if(invalid){invalid.reportValidity();return;}
  }
  action('roll',{step:b.dataset.roll});
 }));
 document.querySelectorAll('[data-special-recruit]').forEach(b=>b.addEventListener('click',()=>{
  const side=b.dataset.specialRecruit,kind=b.dataset.specialKind,prefix=`special-${side}-${kind}`;
  action('special_recruit',{side,kind,source:kind==='undeath'?0:Number(document.getElementById(prefix+'-source')?.value),target:Number(document.getElementById(prefix+'-target')?.value),position:Number(document.getElementById(prefix+'-position')?.value)});
 }));
 document.querySelectorAll('[data-hire-side]').forEach(b=>b.addEventListener('click',()=>action('hire_journeyman',{side:b.dataset.hireSide,player:Number(b.dataset.hirePlayer)})));
 document.getElementById('print-report')?.addEventListener('click',()=>window.print());
 document.getElementById('download-draft').addEventListener('click',()=>{
  let cached;try{cached=JSON.parse(localStorage.getItem(key));}catch{}
  const blob=new Blob([JSON.stringify({match:cfg.id,phase:cfg.phase,revision,document:collect(),localDraft:cached},null,2)],{type:'application/json'}),url=URL.createObjectURL(blob),a=document.createElement('a');a.href=url;a.download=`referto-${cfg.id}.json`;a.click();setTimeout(()=>URL.revokeObjectURL(url),1000);
 });
 document.getElementById('use-server').addEventListener('click',()=>{try{const raw=localStorage.getItem(key);if(raw)localStorage.setItem(key+':backup:'+Date.now(),raw);localStorage.removeItem(key);}catch{}dirty=false;location.reload();});
 if(cfg.phase==='scheduled'){try{localStorage.removeItem(key);}catch{}}
 else if(cfg.editable){try{const cached=JSON.parse(localStorage.getItem(key));if(cached?.version===1 && cached.dirty){if(cached.revision!==revision || cached.phase!==cfg.phase)conflict();else{apply(cached.document);dirty=true;status.textContent=cfg.ui.restored;timer=setTimeout(save,500);}}}catch{cacheOK=false;status.textContent=cfg.ui.noCache;}}
 document.querySelectorAll('[data-hire-row]').forEach(row=>{if(row.querySelector('select[name$="_position"]')?.value!=='')row.hidden=false;});
 window.addEventListener('online',()=>{if(dirty)save();});
 window.addEventListener('storage',e=>{if(e.key===key && cfg.editable)conflict();});
 window.addEventListener('beforeunload',e=>{if(dirty && !cacheOK){e.preventDefault();e.returnValue='';}});
 document.addEventListener('visibilitychange',()=>{if(document.hidden && dirty){cache();save();}});
 setInterval(()=>{if(dirty&&!blocked&&!acting)save();},15000);
 for(const [step,roll] of Object.entries(cfg.rollLog||{})){
  const button=document.querySelector(`[data-roll="${step}"]`);if(button)button.disabled=true;
  for(const name of Object.keys(roll.values||{})){const el=form.elements.namedItem(name);if(el){el.disabled=true;el.closest('label')?.classList.add('locked-roll');}}
 }
 document.querySelectorAll('[data-injury-for]').forEach(row=>revealInjuries(row.dataset.injuryFor));
 document.querySelectorAll('[data-mvp-side]').forEach(syncMvp);
 form.querySelectorAll('[name$="_injury_count"]').forEach(el=>el.addEventListener('change',()=>revealInjuries(el.name.replace(/_injury_count$/,''))));
 const hashStep=({'#conferme':'review','#referto':'report'})[location.hash]||location.hash.slice(1);
 if(hashStep){const index=steps.findIndex(s=>s.dataset.step===hashStep);if(index>=0 && available(steps[index].dataset.phase))current=index;}
 show(current);preview();
})();
