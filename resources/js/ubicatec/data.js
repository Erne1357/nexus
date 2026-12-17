// Geometría de la publicación del mapa (un solo JSON, ya en metros: CampusMapPayload) + datos académicos reales que manda el servidor (#ubicatec-data, CampusMapQuery).
export const norm=s=>(s||'').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'');

// Estilo por clave de departamento (color, sigla y palabras de búsqueda). Las claves sin estilo usan uno neutro.
const DEPT_STYLE={
  '110100':{short:'Ciencias Básicas',abbr:'CB',color:'#4A8B37',alias:'ciencias basicas matematicas fisica quimica cb'},
  '110200':{short:'Metal Mecánica',abbr:'MM',color:'#4F6475',alias:'mecanica metal mecanica manufactura mec'},
  '110300':{short:'Industrial',abbr:'II',color:'#D9861A',alias:'industrial ind logistica'},
  '110303':{short:'Industrial',abbr:'II',color:'#8A6D1F',alias:'industrial ind logistica'},
  '110500':{short:'Eléctrica y Electrónica',abbr:'EE',color:'#C6A019',alias:'electrica electronica ele elc electromecanica'},
  '110600':{short:'Sistemas',abbr:'SC',color:'#2F6DB5',alias:'sistemas computacion computacionales isc software programacion'},
  '110700':{short:'Económico-Adm.',abbr:'CEA',color:'#B2437A',alias:'economico administrativo contador contaduria administracion cea gestion empresarial'},
  '110900':{short:'Posgrado',abbr:'PI',color:'#5A3D2B',alias:'posgrado maestria doctorado investigacion'},
  '111200':{short:'Mecatrónica',abbr:'MT',color:'#D5502F',alias:'mecatronica mct robotica'},
  '111300':{short:'Logística',abbr:'LG',color:'#8A6D1F',alias:'logistica log cadena suministro'},
  '112300':{short:'Empresarial',abbr:'IE',color:'#22968A',alias:'empresarial gestion ige'},
};
const NEUTRAL={color:'#7A6F66',alias:''};
export const KINDS={0:'Edificio',2:'Escalera',3:'Salón',4:'Pasillo',5:'Baños',6:'Oficina',7:'Estacionamiento',8:'Baños hombres',9:'Baños mujeres',10:'Elevador',11:'Punto de venta',12:'Laboratorio',13:'Área de descanso',14:'Bodega',15:'Cancha',16:'Área común'};
export const KIND_COLORS={2:'#9BC48A',3:'#F0E1CB',4:'#EEE8DF',5:'#B7B0D9',6:'#DE9A8C',7:'#B9B9B9',8:'#8FB8DE',9:'#E3A6C9',10:'#7FA7A0',11:'#BB8FCE',12:'#EFA058',13:'#F6C96B',14:'#D8CFB8',15:'#7FB069',16:'#D9C7A3'};
export const KIND_GLYPH={2:'↕',10:'⇅',8:'WC♂',9:'WC♀',5:'WC'};

const centroid=p=>{let a=0,cx=0,cz=0;for(let i=0,j=p.length-1;i<p.length;j=i++){const f=p[j][0]*p[i][1]-p[i][0]*p[j][1];a+=f;cx+=(p[j][0]+p[i][0])*f;cz+=(p[j][1]+p[i][1])*f}if(Math.abs(a)<1e-9){const n=p.length;return[p.reduce((s,q)=>s+q[0],0)/n,p.reduce((s,q)=>s+q[1],0)/n]}a*=.5;return[cx/(6*a),cz/(6*a)]};
const EMPTY={term:null,source:null,buildings:{},rooms:{},departments:[],subjects:[],groups:[],profs:[],classes:[]};
// Datos académicos del servidor: JSON embebido en la página (sin API). Si falta o está dañado, el mapa sigue con la geometría.
export function readServer(){try{const el=document.getElementById('ubicatec-data');return el?{...EMPTY,...JSON.parse(el.textContent||'{}')}:EMPTY}catch(e){return EMPTY}}

export async function load(srv=readServer(),url){
  // La publicación ya trae los puntos en metros [x, z], girados, y los textos de cada edificio y espacio.
  const M=await fetch(url,{headers:{'X-Requested-With':'XMLHttpRequest'}}).then(r=>{if(!r.ok)throw new Error('mapa '+r.status);return r.json()});
  // ---- departamentos (= áreas) ----
  const AREAS={};
  const addArea=(id,name)=>{if(!id||AREAS[id])return;const st=DEPT_STYLE[id]||{};AREAS[id]={name:name||'Departamento '+id,short:st.short||name||id,abbr:st.abbr||'·',color:(st.color||NEUTRAL.color),alias:norm((st.alias||'')+' '+(name||''))}};
  srv.departments.forEach(d=>addArea(d.id,d.name));
  [...srv.subjects,...srv.groups,...srv.profs].forEach(x=>{if(x.area&&!AREAS[x.area])addArea(x.area,null)});
  const BUILDINGS=M.b.map(b=>{const sv=srv.buildings[b.k]||{};return{id:b.k,eid:b.id,name:sv.name||b.n,code:sv.code||b.c,cat:b.cat,floors:b.fl,h:b.h,desc:b.desc,img:b.img||null,phone:b.tel,syn:b.syn,areas:(b.deps||[]).filter(k=>AREAS[k]),poly:b.p,c:centroid(b.p)}});
  const GROUNDS=M.g.map((g,i)=>({id:'g'+i,eid:g.id,name:g.n,kind:g.t,poly:g.p,c:centroid(g.p),sport:g.sport,h:g.h})),SPACES=[];
  const BK=Object.fromEntries(BUILDINGS.map(b=>[norm(b.id),b]));
  const SPKEY={};
  M.sp.forEach(s=>{const b=BK[norm(s.b)];if(!b)return;
    const name=s.t===3&&/^\d+$/.test(s.n)?'Salón '+s.n:s.n;
    // El salón del catálogo se une por la llave del espacio (su `map_key` es «edificio|llave»), no por el nombre: el segundo espacio con el mismo nombre en un edificio lleva otra llave (#2), y renombrar un espacio no lo desliga.
    const key=`${b.id}|${s.k}`;const sv=srv.rooms[key]||null;
    const sp={id:key,eid:s.id,name:sv?.name||name,raw:s.n,kind:s.t,building:b.id,floor:s.f,poly:s.p,c:centroid(s.p),desc:s.desc,img:s.img||null,syn:s.syn};
    // Solo lo que dice el servidor: sin datos no hay dueño, capacidad ni horario.
    if(sv){sp.sched=true;sp.code=sv.code||null;sp.type=sv.type||null;sp.cap=sv.capacity||null;sp.owner=sv.owner&&AREAS[sv.owner]?sv.owner:null}
    if(!(key in SPKEY))SPKEY[key]=sp.id;SPACES.push(sp);});
  // ---- materias, grupos, docentes y clases ----
  const SUBJECTS=srv.subjects.map(s=>({id:s.id,name:s.name,area:s.area&&AREAS[s.area]?s.area:null,cred:s.cred??null}));
  const GROUPS=srv.groups.map(g=>({id:g.id,subject:g.subject,code:g.code,area:g.area&&AREAS[g.area]?g.area:null,career:g.career||null,turno:g.turno||null}));
  // ---- departamentos con oficina: solo los que tienen edificio se ubican en el mapa ----
  const DEPTS=srv.departments.filter(d=>d.b&&BK[norm(d.b)]).map(d=>{const bb=BK[norm(d.b)];const sp=SPACES.find(s=>s.id===bb.id+'|'+d.room);
    return{id:d.id,name:d.name,area:d.id,b:bb.id,room:d.room,location:d.location||null,phone:d.phone||null,email:d.email||null,web:d.web||null,space:sp?.id||null,img:sp?.img||bb.img||null}});
  const DB=Object.fromEntries(DEPTS.map(d=>[d.area,d]));
  const PROFS=srv.profs.map(p=>{const d=DB[p.area];return{id:p.id,name:p.name,area:p.area&&AREAS[p.area]?p.area:null,email:p.email||null,building:d?.b||null,cub:d?.space||null,loc:d?(d.location||d.room||null):null}});
  const DAYS_ALL=['Lun','Mar','Mié','Jue','Vie','Sáb'],LONG_ALL=['Lunes','Martes','Miércoles','Jueves','Viernes','Sábado'];
  const nd=Math.max(5,...srv.classes.flatMap(c=>c.days.map(d=>d+1)));
  const h0=Math.min(7,...srv.classes.map(c=>c.hour)),h1=Math.max(21,...srv.classes.map(c=>c.end));
  const CLASSES=srv.classes.map((c,i)=>({id:'C'+i,subject:c.subject,group:c.group,prof:c.prof||null,room:c.room&&SPKEY[c.room]||null,roomLabel:c.roomLabel||null,days:c.days,hour:c.hour,end:Math.max(c.end||0,c.hour+1)}));
  const HOURS=Array.from({length:h1-h0},(_,i)=>h0+i);
  const DOORS=M.d.map(d=>({b:d.b,c:d.c,name:d.n,declared:!d.est,eid:d.id}));
  // El borrador del editor trae el `id` de cada elemento (aquí `eid`) y el del terreno; la publicación no. Un área verde llega como sus puntos en la publicación y como {id,p} en el borrador: aquí siempre queda como sus puntos.
  const GREENS=M.gr.map(g=>g.p?Object.assign(g.p,{eid:g.id}):g),WALKS=M.w.map(w=>({...w,eid:w.id}));
  const PLANTERS=(M.pl||[]).map(l=>({poly:l.p,eid:l.id}));
  // Un árbol llega como [x,z] en la publicación y como {id,p} en el borrador; sin `tr` (JSON v1) es null y el visor siembra los suyos.
  const TREES=M.tr?M.tr.map(t=>Array.isArray(t)?{p:t}:{p:t.p,eid:t.id}):null;
  return {SRV:srv,AREAS,TERRAIN:M.t,TERRAIN_ID:M.tid,CENTER:M.c,WALKS,STALLS:M.st,PLANTERS,TREES,DOORS,GREENS,BUILDINGS,GROUNDS,SPACES,SUBJECTS,GROUPS,PROFS,CLASSES,DEPTS,DAYS:DAYS_ALL.slice(0,nd),DAYS_LONG:LONG_ALL.slice(0,nd),HOURS,START:M.s};
}
