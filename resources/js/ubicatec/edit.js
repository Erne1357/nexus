// Modo de edición del visor del mapa (MP-06). Solo lo pide el marco del editor del mapa (.ut-editor) y viaja en su propio
// trozo, para que el Inicio no lo descargue. app.js le pasa en un solo objeto lo que usa del visor y publica en
// window.UbicaTec lo que devuelve en `api`:
//   enableEdit({tab, selected, building, floor})
//                                enciende el modo para una pestaña del editor. `selected` es lo que el formulario tiene
//                                abierto: el id de un elemento (se dibuja su contorno), otro valor en un alta o null sin
//                                formulario; cuando cambia, la vista previa anterior se borra. Con la pestaña `spaces` el
//                                visor muestra un edificio por dentro: el del espacio abierto en el formulario, en su
//                                piso, o, sin él, el del filtro de la lista (`building`, el id del elemento del edificio)
//                                en el piso del filtro (`floor`). Sin edificio, o en otra pestaña, el interior se cierra.
//   disableEdit()                lo apaga: un clic ya no avisa nada.
//   preview({shape, points})     dibuja encima, en el color de acento, el contorno que se edita (puntos en metros [x, z])
//                                y lleva la cámara a él; sin puntos, o con algo que no sea una lista de pares de números,
//                                lo borra. Llega también por el evento de ventana `map-editor-preview`, que manda el
//                                formulario con cada coordenada tecleada.
// Con el modo encendido, un clic sin arrastre emite en window `map-point-picked` con {x, z} (el punto del suelo o, con un
// edificio abierto por dentro, el del techo de los espacios del piso abierto; en metros con 2 decimales) y, si tocó un
// elemento, `map-element-picked` con {id}. Con la pestaña `spaces` y sin formulario abierto, tocar un edificio además lo
// abre por dentro en el piso del filtro (la página, al recibir su id, deja la lista en ese edificio); con el interior
// abierto, lo que se toca es un espacio. En este marco el visor abre en 2D, sin el
// globo de «Usted está aquí», y no abre fichas, rutas ni el horario, ni toca la dirección ni los recientes (app.js). Después
// de un guardado (`map-editor-reload`, main.js) el visor nuevo arranca con la cámara donde la dejó el anterior.
export default function edit({THREE,D,S,B,SP,rootEl,stage,scene,camera,controls,ray,hit,flyRaw,setView,sig,pin,openInterior,closeInterior,FH}){
S.edit=null;S.preview=null;pin.visible=false;

// ---------- vista previa ----------
const accent=new THREE.Color('#c2201e');{const c=getComputedStyle(rootEl).getPropertyValue('--color-accent').trim();if(c)try{accent.set(c)}catch(e){}}
// Se dibuja sobre todo lo demás: sin prueba de profundidad y al final.
const over={depthTest:false,depthWrite:false,transparent:true};
const lineM=new THREE.LineBasicMaterial({color:accent,...over}),fillM=new THREE.MeshBasicMaterial({color:accent,opacity:.3,side:THREE.DoubleSide,...over}),dotM=new THREE.MeshBasicMaterial({color:accent,...over});
const dotG=new THREE.CircleGeometry(1,20);let pv=null;
function preview(o){
  if(pv){scene.remove(pv);pv.traverse(x=>{if(x.geometry&&x.geometry!==dotG)x.geometry.dispose()});pv=null}
  // Solo se dibuja una lista de pares [x, z] de números finitos; cualquier otra cosa deja el visor sin vista previa.
  const pts=Array.isArray(o?.points)&&o.points.every(p=>Array.isArray(p)&&Number.isFinite(p[0])&&Number.isFinite(p[1]))?o.points.map(p=>[p[0],p[1]]):[];
  S.preview=pts.length?{shape:o.shape,points:pts}:null;if(!pts.length)return;
  let x0=1/0,x1=-1/0,z0=1/0,z1=-1/0;pts.forEach(([x,z])=>{x0=Math.min(x0,x);x1=Math.max(x1,x);z0=Math.min(z0,z);z1=Math.max(z1,z)});const span=Math.max(x1-x0,z1-z0);
  pv=new THREE.Group();const closed=o.shape==='polygon'&&pts.length>2;
  if(closed){const m=new THREE.Mesh(new THREE.ShapeGeometry(new THREE.Shape(pts.map(([x,z])=>new THREE.Vector2(x,-z)))),fillM);m.rotation.x=-Math.PI/2;pv.add(m)}
  if(pts.length>1)pv.add(new (closed?THREE.LineLoop:THREE.Line)(new THREE.BufferGeometry().setFromPoints(pts.map(([x,z])=>new THREE.Vector3(x,0,z))),lineM));
  // un disco en cada punto tecleado: se ve cada esquina, y es todo el dibujo de un punto suelto
  const r=Math.max(.6,Math.min(3,span*.02));pts.forEach(([x,z])=>{const d=new THREE.Mesh(dotG,dotM);d.rotation.x=-Math.PI/2;d.position.set(x,0,z);d.scale.setScalar(r);pv.add(d)});
  // Con un edificio abierto por dentro el contorno va a la altura del piso que se ve, justo sobre sus espacios (que miden 1.9 m
  // desde su losa): en el piso 2 queda 6 m arriba, donde están sus salones, y no en el suelo.
  pv.name='vista_previa';pv.position.y=S.open?(S.floor-1)*FH+2.1:.6;pv.traverse(x=>{x.renderOrder=999});scene.add(pv);
  // cámara: al centro del contorno, a la distancia que lo deja entero a la vista (en 2D, desde arriba)
  const t=new THREE.Vector3((x0+x1)/2,0,(z0+z1)/2),dir=S.view==='2d'?new THREE.Vector3(0,1,.0001):camera.position.clone().sub(controls.target).normalize();if(dir.y<.6){dir.y=.6;dir.normalize()}
  flyRaw(t.clone().add(dir.multiplyScalar(Math.min(1150,Math.max(70,span*1.6+40)))),t)}

// ---------- modo ----------
// Contorno de cada elemento del borrador por su id: lo que el formulario abre se dibuja desde aquí.
const OUT=new Map(),put=(id,shape,points)=>{if(id)OUT.set(id,{shape,points})};
put(D.TERRAIN_ID,'polygon',D.TERRAIN);D.BUILDINGS.forEach(b=>put(b.eid,'polygon',b.poly));D.SPACES.forEach(s=>put(s.eid,'polygon',s.poly));D.GROUNDS.forEach(g=>put(g.eid,'polygon',g.poly));D.GREENS.forEach(p=>put(p.eid,'polygon',p));
D.WALKS.forEach(w=>put(w.eid,'line',w.p));D.DOORS.forEach(d=>put(d.eid,'point',[d.c]));D.STALLS.forEach(s=>put(s.id,'segment',[s.a,s.b]));
let selected;
// El piso en que se puede abrir por dentro el edificio `bid`: `fl` o, si ese piso no tiene espacios, el primero que sí (el
// visor no sabe mostrar un piso vacío); 0 si el edificio no tiene ningún espacio.
const floorIn=(bid,fl)=>{const f=D.SPACES.filter(s=>s.building===bid).map(s=>s.floor);return f.includes(fl)?fl:f.length?Math.min(...f):0};
// Deja abierto por dentro el edificio `bid` en ese piso; sin edificio, o si no tiene espacios, cierra el que esté abierto.
function inside(bid,fl){const f=bid?floorIn(bid,fl):0;if(!f){if(S.open)closeInterior();return}if(S.open!==bid||S.floor!==f)openInterior(bid,f)}
function enable(o){const tab=o?.tab||null,id=o?.selected??null;S.edit={tab,floor:o?.floor||1};
  // Antes de la vista previa: el contorno se dibuja a la altura del piso que queda abierto.
  const sp=tab==='spaces'?D.SPACES.find(s=>s.eid===id):null;
  inside(sp?sp.building:tab==='spaces'?D.BUILDINGS.find(b=>b.eid===o.building)?.id:null,sp?sp.floor:S.edit.floor);
  if(id!==selected){selected=id;preview(OUT.get(id))}}
function disable(){S.edit=null}

// ---------- clic ----------
// El plano que se lee es el que el admin ve: el suelo o, con un edificio abierto por dentro, el techo de los espacios del piso
// abierto (app.js `interior`: la losa mide .5 m y los muros 1.4 m). Desde arriba, lo dibujado a esa altura cae en pantalla lejos
// del suelo que tiene debajo: en el piso 2 son metros.
const seenY=()=>S.open?(S.floor-1)*FH+1.9:0,seen=new THREE.Plane(new THREE.Vector3(0,1,0),0),r2=v=>Math.round(v*100)/100;
const emit=(name,detail)=>window.dispatchEvent(new CustomEvent(name,{detail}));
// Qué elemento del borrador hay en lo que se tocó, según la pestaña del editor. Hoy, en cualquier pestaña: el espacio tocado
// (con el interior de su edificio abierto) o el edificio. Aquí va lo que falta: andadores, áreas, entradas y cajones se
// buscan por el punto del suelo `p`, que no tienen malla que tocar.
function elementAt({bid,sid},p,tab){return sid?SP[sid].eid:bid?B[bid].eid:null}
// Lo llama app.js con el clic sin arrastre. hit() deja el rayo del clic en `ray`: de ahí sale el punto, antes de que el clic
// abra otro interior.
function tap(e){if(!S.edit)return;const h=hit(e);seen.constant=-seenY();const p=ray.ray.intersectPlane(seen,new THREE.Vector3());
  if(p)emit('map-point-picked',{x:r2(p.x),z:r2(p.z)});
  // Un edificio sin espacios no tiene interior que abrir: el que esté abierto se queda hasta que la página cambie su filtro.
  if(S.edit.tab==='spaces'&&selected==null&&h.bid&&floorIn(h.bid,S.edit.floor))inside(h.bid,S.edit.floor);
  const id=elementAt(h,p,S.edit.tab);if(id)emit('map-element-picked',{id})}

// Sonda para las pruebas de navegador: dónde cae en pantalla el punto [x, z] del plano que se lee (coordenadas de cliente).
function screenOf(x,z){camera.updateMatrixWorld();const v=new THREE.Vector3(x,seenY(),z).project(camera),r=stage.getBoundingClientRect();return{x:Math.round(r.left+(v.x*.5+.5)*r.width),y:Math.round(r.top+(-v.y*.5+.5)*r.height)}}

// La cámara sobrevive a un guardado: al soltarse el visor queda anotada en el marco (el mismo elemento antes y después) y
// el visor que sigue arranca ahí, con su vista 2D o 3D y sin vuelo. El primer visor de la página abre en 2D.
const kept=rootEl.__cam;setView(kept?kept[2]:'2d');
if(kept){camera.position.fromArray(kept[0]);controls.target.fromArray(kept[1]);flyRaw(camera.position.clone(),controls.target.clone(),1)}
stage.addEventListener('ubicatec:stage-dispose',()=>{rootEl.__cam=[camera.position.toArray(),controls.target.toArray(),S.view]},{once:true});
addEventListener('map-editor-preview',e=>preview(e.detail),sig);
return{tap,api:{enableEdit:enable,disableEdit:disable,preview,screenOf}};
}
