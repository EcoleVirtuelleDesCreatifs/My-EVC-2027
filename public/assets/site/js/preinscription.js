/* EVC · Préinscription en 4 étapes */
(()=>{
const escapeHtml = value => String(value).replace(/[&<>"']/g, char => ({'&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;'})[char]);
const formationKey = hash => ['design', 'cm', 'gia'].includes(hash) ? hash : null;
const $=(s,c=document)=>c.querySelector(s), $$=(s,c=document)=>[...c.querySelectorAll(s)];
const form=$('#piForm'); if(!form) return;
const steps=$$('.pi-step',form), dots=$$('#piStepper li'), bar=$('#piBar');
const prev=$('#piPrev'), next=$('#piNext'), submit=$('#piSubmit'), saved=$('#piSaved');
const KEY='evc-preinscription'; const files={};
let cur=0;

/* Pré-sélection depuis l'URL (#design, #cm, #gia) */
const h=formationKey(location.hash.slice(1)); const pre=h?$(`input[data-key="${h}"]`):null; if(pre) pre.checked=true;

/* Brouillon (sans les fichiers) */
function save(){try{const d={};new FormData(form).forEach((v,k)=>{if(v instanceof File)return;(d[k]=d[k]||[]).push(v)});localStorage.setItem(KEY,JSON.stringify(d));saved.classList.add('on');clearTimeout(save.t);save.t=setTimeout(()=>saved.classList.remove('on'),1400)}catch(e){}}
function load(){try{const d=JSON.parse(localStorage.getItem(KEY)||'null');if(!d)return;
  Object.entries(d).forEach(([k,vals])=>{$$(`[name="${CSS.escape(k)}"]`,form).forEach(el=>{
    if(el.type==='checkbox'||el.type==='radio'){if(vals.includes(el.value)) el.checked=true}
    else if(el.type!=='file') el.value=vals[0]})})}catch(e){}}
load(); if(pre) pre.checked=true;
/* Brouillon ancien : une date devenue passée bloquerait l'étape, on la redemande. */
$$('input[type=date][min]',form).forEach(el=>{if(el.value&&el.value<el.min) el.value=''});
form.addEventListener('input',()=>{save();sync()}); form.addEventListener('change',()=>{save();sync()});

/* Affichage conditionnel : data-show-if (valeur radio) + data-form-only (formation cochée) */
function cond(){$$('[data-show-if],[data-form-only]',form).forEach(el=>{let h=false;
  if(el.dataset.showIf){const [n,vals]=el.dataset.showIf.split('=');const v=(form.querySelector(`[name="${CSS.escape(n)}"]:checked`)||{}).value;h=!vals.split('|').includes(v)}
  if(!h&&el.dataset.formOnly){const keys=el.dataset.formOnly.split('|');h=!$$('input[name="Formations"]:checked',form).some(i=>keys.includes(i.dataset.key))}
  el.hidden=h})}

/* Sélection (encart latéral) */
function sync(){cond();
  const sel=$$('input[name="Formations"]:checked',form);
  $('#piSel').innerHTML=sel.length?sel.map(i=>`<div class="pi-sel-i"><b>${escapeHtml(i.value)}</b><span>${escapeHtml(i.dataset.price)} F</span></div>`).join(''):'<span class="text-muted-evc small">Aucune formation choisie.</span>';
  const tot=sel.reduce((a,i)=>a+parseInt(i.dataset.price.replace(/\D/g,'')),0);
  $('#piTotal').hidden=!sel.length; $('#piTotal b').textContent=tot.toLocaleString('fr-FR').replace(/ | /g,' ')+' FCFA';
  $('.pi-err[data-for="Formations"]').classList.remove('on');
}

/* Navigation */
function show(i){cur=i;miss.hidden=true;steps.forEach((s,k)=>s.hidden=k!==i);
  dots.forEach((d,k)=>{d.classList.toggle('on',k===i);d.classList.toggle('done',k<i)});
  bar.style.width=((i)/(steps.length-1)*100)+'%';
  prev.hidden=i===0; next.hidden=i===steps.length-1; submit.hidden=i!==steps.length-1;
  if(i===steps.length-1) recap();
  const ms=$('#piMstep'); if(ms) ms.textContent=`Étape ${i+1} sur ${steps.length} · ${dots[i].querySelector('span').textContent}`;
  const top=$('#piStepper').getBoundingClientRect().top+scrollY-110; if(scrollY>top) scrollTo({top,behavior:'smooth'});
  const f=steps[i].querySelector('input:not([type=file]):not([type=checkbox]):not([type=radio]),select,textarea'); }
/* Chaque blocage est expliqué : message sous le champ, et liste de ce qui manque à côté du bouton. */
const miss=document.createElement('p');miss.className='pi-miss';miss.setAttribute('role','alert');miss.hidden=true;$('.pi-nav',form).prepend(miss);
const NAMES={c1:'conditions d’inscription',c2:'données personnelles',c4:'conditions du certificat',c3:'droit à l’image',Photo:'photo d’identité',Formations:'formation',Objectif:'objectif principal',Source:'comment vous avez connu l’EVC',Commune:'commune / quartier'};
const nameOf=el=>NAMES[el.id]||NAMES[el.name]||el.name.replace(/^Contact - (.+)$/,(m,x)=>x+' (contact d’urgence)').toLowerCase();
function why(el){const v=el.validity;
  if(v.valueMissing) return el.type==='checkbox'?'Cochez cette case pour continuer.':'Champ obligatoire.';
  if(v.typeMismatch) return 'Vérifiez l’adresse e-mail (exemple : nom@gmail.com).';
  if(v.tooShort) return `Écrivez au moins ${el.minLength} caractères (${el.value.length} pour le moment).`;
  if(v.rangeUnderflow) return 'Choisissez la date d’aujourd’hui ou une date à venir.';
  return 'Vérifiez ce champ.'}
function fieldMsg(at,msg){let m=at.nextElementSibling;
  if(!m||!m.classList.contains('pi-fe')){if(!msg) return;m=document.createElement('div');m.className='pi-err pi-fe';at.after(m)}
  m.textContent=msg;m.classList.toggle('on',!!msg)}
const anchor=el=>el.type==='checkbox'?el.parentNode.querySelector('label'):el;
function mark(el,ok){el.classList.toggle('is-invalid',!ok);fieldMsg(anchor(el),ok?'':why(el))}
function valid(i){const s=steps[i],manque=[],seen=new Set();
  const err=(n,on)=>{const e=$(`.pi-err[data-for="${CSS.escape(n)}"]`,s);if(e) e.classList.toggle('on',on)};
  $$('[data-need-one]',s).forEach(g=>{const ok=$$('input:checked',g).length>0;err(g.dataset.needOne,!ok);if(!ok) manque.push(NAMES[g.dataset.needOne]||g.dataset.needOne)});
  if(s.querySelector('input[name="Photo"]')){const ok=(files.Photo||[]).length>0;$('#avatarUp').classList.toggle('bad',!ok);err('Photo',!ok);if(!ok) manque.push(NAMES.Photo)}
  $$('input,select,textarea',s).forEach(el=>{if(el.closest('[hidden]')||el.type==='file'||el.name==='Formations') return;
    if(el.type==='radio'){if(seen.has(el.name)) return;seen.add(el.name);
      const g=$$(`[name="${CSS.escape(el.name)}"]`,s),box=el.closest('.chips-in'),ok=!g.some(x=>x.required)||g.some(x=>x.checked);
      box.classList.toggle('bad',!ok);fieldMsg(box,ok?'':'Choisissez une réponse.');if(!ok) manque.push(nameOf(el));return}
    if(/^(text|tel|email|textarea)$/.test(el.type)&&el.value!==el.value.trim()) el.value=el.value.trim();   // des espaces seuls ne remplissent pas un champ
    const ok=el.checkValidity();mark(el,ok);if(!ok) manque.push(nameOf(el))});
  $$('[data-need-files]',s).filter(g=>!g.closest('[hidden]')).forEach(g=>{const n=g.dataset.needFiles,ok=(files[n]||[]).length>0;g.classList.toggle('bad',!ok);err(n,!ok);if(!ok) manque.push(n.toLowerCase())});
  miss.hidden=true;void miss.offsetWidth;miss.hidden=!manque.length;   // relance l'animation à chaque essai
  miss.textContent=manque.length?`Pour continuer, complétez : ${manque.slice(0,3).join(', ')}${manque.length>3?` et ${manque.length-3} autre${manque.length>4?'s':''}`:''}.`:'';
  if(manque.length){const b=s.querySelector('.is-invalid,.bad,.pi-err.on');if(b) b.scrollIntoView({behavior:'smooth',block:'center'})}
  return !manque.length}
/* Une photo encore en préparation ne doit pas passer pour une photo manquante. */
let jobs=[];
async function go(){const label=next.innerHTML;if(jobs.length){next.disabled=true;next.textContent='Photo en cours…';await Promise.all(jobs);next.disabled=false;next.innerHTML=label}
  if(valid(cur)) show(cur+1)}
next.addEventListener('click',go);
prev.addEventListener('click',()=>show(cur-1));
dots.forEach((d,k)=>d.addEventListener('click',()=>{if(k<cur) show(k); else if(k===cur+1) go()}));
form.addEventListener('input',e=>{miss.hidden=true;if(e.target.classList.contains('is-invalid')) mark(e.target,e.target.checkValidity())});
form.addEventListener('change',e=>{miss.hidden=true;if(e.target.type==='radio'){const b=e.target.closest('.chips-in');if(b){b.classList.remove('bad');fieldMsg(b,'')}}});

/* Fichiers : aperçu, glisser-déposer, suppression */
const size=b=>b>1048576?(b/1048576).toFixed(1)+' Mo':Math.round(b/1024)+' Ko';
function render(name){const list=files[name]||[];const inp=form.querySelector(`input[type=file][name="${CSS.escape(name)}"]`);const mode=inp.dataset.preview;
  if(mode==='avatar'){const img=$('#avatarUp img'),ph=$('#avatarUp .av-ph');if(list[0]){img.src=URL.createObjectURL(list[0]);img.hidden=false;ph.hidden=true}else{img.hidden=true;ph.hidden=false}
    if(list[0]){$('#avatarUp').classList.remove('bad');$('.pi-err[data-for="Photo"]').classList.remove('on')}return}
  const box=form.querySelector(mode==='grid'?`[data-thumbs="${CSS.escape(name)}"]`:`[data-files="${CSS.escape(name)}"]`);
  box.innerHTML=list.map((f,i)=>mode==='grid'
    ?`<figure><img src="${URL.createObjectURL(f)}" alt=""><button type="button" data-rm="${escapeHtml(name)}" data-i="${i}" aria-label="Retirer">×</button></figure>`
    :`<div class="file-i"><span>${f.type.includes('pdf')?'PDF':'IMG'}</span><b>${escapeHtml(f.name)}</b><small>${size(f.size)}</small><button type="button" data-rm="${escapeHtml(name)}" data-i="${i}" aria-label="Retirer">×</button></div>`).join('');
  if(list.length){const z=inp.closest('.drop'),e=$(`.pi-err[data-for="${CSS.escape(name)}"]`);if(z) z.classList.remove('bad');if(e) e.classList.remove('on')}}
/* Limites du serveur, et réduction des photos avant l'envoi (une photo de téléphone dépasse souvent la limite) */
const LIMIT={file:+form.dataset.maxFile||10485760,total:+form.dataset.maxTotal||8388608};
const MARGIN=262144;
function note(msg){let box=$('#piErr');if(!box){box=document.createElement('div');box.id='piErr';box.className='alert alert-danger mt-3';box.setAttribute('role','alert');form.appendChild(box)}
  box.hidden=!msg;box.textContent=msg||'';if(msg) box.scrollIntoView({behavior:'smooth',block:'center'})}
async function shrink(f){
  if(f.type==='application/pdf'||(f.type&&!/^image\//.test(f.type))||(f.size<=700*1024&&/^image\/(jpeg|png|webp)$/.test(f.type)))return f;
  try{const bmp=await createImageBitmap(f),k=Math.min(1,1600/Math.max(bmp.width,bmp.height));
    const c=document.createElement('canvas');c.width=Math.round(bmp.width*k);c.height=Math.round(bmp.height*k);
    const g=c.getContext('2d');g.fillStyle='#fff';g.fillRect(0,0,c.width,c.height);g.drawImage(bmp,0,0,c.width,c.height);bmp.close&&bmp.close();
    const blob=await new Promise(r=>c.toBlob(r,'image/jpeg',.85));
    if(!blob||(blob.size>=f.size&&/^image\/(jpeg|png|webp)$/.test(f.type)))return f;
    return new File([blob],f.name.replace(/\.[^.]+$/,'')+'.jpg',{type:'image/jpeg',lastModified:Date.now()})}
  catch(e){return f}}
/* Formats lisibles par l'école : une photo HEIC que le téléphone n'a pas su convertir est signalée tout de suite, pas à l'envoi. */
const usable=(f,inp)=>(f.type?inp.accept.split(',').includes(f.type):(inp.name==='Photo'?/\.(jpe?g|png|webp)$/i:/\.(jpe?g|png|webp|pdf)$/i).test(f.name));
function addFiles(inp,list){const j=readFiles(inp,[...list]).catch(()=>{});jobs.push(j);j.then(()=>{jobs=jobs.filter(x=>x!==j)});return j}
async function readFiles(inp,list){if(!list.length) return;const name=inp.name,max=+inp.dataset.max||(inp.multiple?10:1);
  const read=await Promise.all(list.slice(0,inp.multiple?max:1).map(shrink)),picked=read.filter(f=>usable(f,inp)),refused=read.filter(f=>!usable(f,inp));
  const tooBig=picked.filter(f=>f.size>LIMIT.file);
  let arr=picked.filter(f=>f.size<=LIMIT.file);if(!arr.length&&!inp.multiple) arr=files[name]||[];
  arr=(inp.multiple?(files[name]||[]).concat(arr):arr.slice(0,1)).slice(0,max);files[name]=arr;render(name);
  if(refused.length){const m=`« ${refused[0].name} » n’est pas lisible ici : choisissez une image JPG ou PNG${name==='Photo'?'. Une capture d’écran de votre photo convient aussi':', ou un PDF'}.`;
    const e=$(`.pi-err[data-for="${CSS.escape(name)}"]`,form);if(e&&!arr.length){e.dataset.texte=e.dataset.texte||e.textContent;e.textContent=m;e.classList.add('on')}else note(m);return}
  const e0=$(`.pi-err[data-for="${CSS.escape(name)}"]`,form);if(e0&&e0.dataset.texte) e0.textContent=e0.dataset.texte;
  note(tooBig.length?`${tooBig.map(f=>'« '+f.name+' »').join(', ')} : ${tooBig.length>1?'ces fichiers dépassent':'ce fichier dépasse'} la taille maximale de ${size(LIMIT.file)} et n’${tooBig.length>1?'ont':'a'} pas été ajouté${tooBig.length>1?'s':''}. Réduisez-${tooBig.length>1?'les':'le'} (par exemple en PDF compressé) puis réessayez.`:'')}
$$('input[type=file]',form).forEach(inp=>inp.addEventListener('change',()=>{addFiles(inp,inp.files);inp.value=''}));
$$('[data-drop]',form).forEach(z=>{const inp=$('input',z);
  ['dragenter','dragover'].forEach(ev=>z.addEventListener(ev,e=>{e.preventDefault();z.classList.add('over')}));
  ['dragleave','drop'].forEach(ev=>z.addEventListener(ev,e=>{e.preventDefault();z.classList.remove('over')}));
  z.addEventListener('drop',e=>addFiles(inp,e.dataTransfer.files))});
form.addEventListener('click',e=>{const b=e.target.closest('[data-rm]');if(!b)return;e.preventDefault();files[b.dataset.rm].splice(+b.dataset.i,1);render(b.dataset.rm)});

/* Récapitulatif */
function data(){const d={};new FormData(form).forEach((v,k)=>{if(v instanceof File||!String(v).trim())return;(d[k]=d[k]||[]).push(v)});return d}
const GROUPS=[["Formations",["Formations"]],["Identité",["Nom","Prénoms","Genre","Date de naissance","Nationalité","Téléphone","E-mail","Pays","Ville","Commune"]],
 ["Votre projet",["Situation","Niveau d'études","Objectif","Source","Motivation","Date souhaitée d’inscription et de paiement","Logiciels de création","Pages réseaux sociaux","Liens pages et profils","Logiciels bureautique"]],
 ["En cas d'urgence",["Contact - Nom","Contact - Prénoms","Contact - WhatsApp","Contact - Lien","Contact - Ville"]]];
function recap(){const d=data();const fl=Object.entries(files).filter(([k,v])=>v.length&&k!=='Photo');
  $('#piRecap').innerHTML=GROUPS.map(([g,keys],gi)=>{const rows=keys.filter(k=>d[k]).map(k=>`<div><span>${k.replace('Contact - ','')}</span><b>${escapeHtml(d[k].join(', '))}</b></div>`).join('');
    const extra=(g==='Votre projet'&&fl.length?fl.map(([k,v])=>`<div><span>${k}</span><b>${v.length} fichier${v.length>1?'s':''}</b></div>`).join(''):'')
      +(g==='Identité'&&files['Photo']&&files['Photo'].length?`<div><span>Photo d'identité</span><b>${escapeHtml(files['Photo'][0].name)}</b></div>`:'');
    const step=[0,1,2,2][gi];
    return (rows||extra)?`<section><h6>${g}<button type="button" data-goto="${step}">Modifier</button></h6>${rows}${extra}</section>`:''}).join('')}
$('#piRecap').addEventListener('click',e=>{const b=e.target.closest('[data-goto]');if(b)show(+b.dataset.goto)});

/* Envoi : le dossier est enregistré sur le serveur (référence PRE-AAAA-NNNN), puis proposé sur WhatsApp */
form.addEventListener('submit',async e=>{e.preventDefault();if(!valid(cur))return;
  const btn=form.querySelector('[type=submit]'),label=btn?btn.innerHTML:'';
  const d=data(),fd=new FormData();
  Object.entries(d).forEach(([k,vals])=>vals.forEach(v=>fd.append(`answers[${k}][]`,v)));
  Object.entries(files).forEach(([k,list])=>list.forEach(f=>fd.append(`fichiers[${k}][]`,f,f.name)));
  const total=Object.values(files).flat().reduce((t,f)=>t+f.size,0);
  if(total>LIMIT.total-MARGIN){note(`L’ensemble des documents joints pèse ${size(total)}, au-delà des ${size(LIMIT.total-MARGIN)} acceptés en un seul envoi. Retirez ou réduisez certains fichiers, puis réessayez.`);return}
  note('');if(btn){btn.disabled=true;btn.textContent='Envoi en cours…'}
  let res;
  try{const r=await fetch('/preinscription',{method:'POST',body:fd,headers:{'X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content,'Accept':'application/json'}});
    if(r.status===413) throw {errors:{fichiers:['Les documents joints sont trop volumineux pour être envoyés en une seule fois. Retirez ou réduisez certains fichiers, puis réessayez.']}};
    if(r.status===419){note('Votre session a expiré : la page va se recharger (vos réponses sont conservées) ; ajoutez de nouveau vos fichiers puis renvoyez.');setTimeout(()=>location.reload(),3000);return}
    if(r.status===429) throw {errors:{_:['Trop d’envois successifs : patientez une minute puis réessayez.']}};
    res=await r.json();if(!r.ok) throw res}
  catch(err){if(btn){btn.disabled=false;btn.innerHTML=label}
    const msg=err&&err.errors?[...new Set(Object.values(err.errors).flat())].join(' '):"L'envoi n'a pas abouti. Vérifiez votre connexion puis réessayez.";
    note(msg);return}
  const lines=[`Bonjour EVC, voici ma PRÉINSCRIPTION (référence ${res.reference}) :`,''];
  GROUPS.forEach(([g,keys])=>{const r=keys.filter(k=>d[k]).map(k=>`• ${k} : ${d[k].join(', ')}`);if(r.length){lines.push(`*${g}*`,...r,'')}});
  const fl=Object.entries(files).filter(([k,v])=>v.length);
  if(fl.length) lines.push('*Documents joints*',...fl.map(([k,v])=>`• ${k} : ${v.map(f=>f.name).join(', ')}`),'(déjà joints à mon dossier en ligne)');
  if(d["Droit à l'image"]) lines.push('',"Droit à l'image : accepté");
  $('#piWa').href='https://wa.me/'+(document.body.dataset.wa||'2250747259507')+'?text='+encodeURIComponent(lines.join('\n'));
  const pn=(d['Prénoms']||d['Prénom']||[''])[0];$('#piName').textContent=pn?`Merci ${pn},`:'Merci,';
  $('#piRef').textContent=res.reference;$('#piSuivi').href=res.suivi;
  $('#piFilesNote').hidden=!fl.length;
  form.hidden=true;$('#piStepper').hidden=true;$('.pi-bar').hidden=true;$('#piDone').hidden=false;
  try{localStorage.removeItem(KEY)}catch(e){}
  if(window.evcTrack)window.evcTrack('generate_lead',{formation:(res.formations||[]).join('+'),content_name:(res.formations||[]).join('+'),lead_source:'preinscription'});
  scrollTo({top:$('#piDone').getBoundingClientRect().top+scrollY-140,behavior:'smooth'})});

show(0); sync();
})();
