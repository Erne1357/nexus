// Modo de edición del visor del mapa (MP-06). Solo lo pide el marco del editor del mapa (.ut-editor) y viaja en su propio
// trozo, para que el Inicio no lo descargue. app.js le pasa en un solo objeto lo que usa del visor y publica en
// window.UbicaTec lo que devuelve en `api`:
//   enableEdit({tab, selected, building, floor, marked})
//                                enciende el modo para una pestaña del editor. `selected` es lo que el formulario tiene
//                                abierto: el id de un elemento (se dibuja su contorno), otro valor en un alta o null sin
//                                formulario; cuando cambia, la vista previa anterior se borra. La cámara va a lo que se
//                                abre, salvo que lo haya elegido un toque en el visor: eso ya está a la vista y la cámara
//                                se queda donde el admin la tiene. Con la pestaña `spaces` el
//                                visor muestra un edificio por dentro: el del espacio abierto en el formulario, en su
//                                piso, o, sin él, el del filtro de la lista (`building`, el id del elemento del edificio)
//                                en el piso del filtro (`floor`). Sin edificio, o en otra pestaña, el interior se cierra.
//                                Con la pestaña `entrances` marca dónde está cada entrada (abajo, «entradas»). Con
//                                la pestaña `trees`, `selected` es el árbol elegido y `marked`, que llega en todas, los
//                                ids de los árboles que van en rojo (abajo, «árboles»); al entrar a esa pestaña el
//                                visor pasa a la vista de arriba, como al dibujar.
//   disableEdit()                lo apaga: un clic ya no avisa nada.
//   preview({shape, points, stay})
//                                dibuja encima, en el color de acento, el contorno que se edita (puntos en metros [x, z])
//                                y lleva la cámara a él, salvo con `stay`; sin puntos, o con algo que no sea una lista de
//                                pares de números, lo borra. Llega también por el evento de ventana `map-editor-preview`,
//                                que manda el formulario al abrirse y con cada cambio, siempre con `stay`: lo tecleado no
//                                mueve la cámara.
//   drawState()                  la sonda del motor de dibujo (abajo, «dibujo»).
//   trees()                      la sonda de los árboles de app.js y, además, `marked` (cuántos árboles llevan la
//                                marca roja) y `drag` (si ya llegó el arrastre, que es del motor de dibujo).
// Con el modo encendido, un clic sin arrastre emite en window `map-point-picked` con {x, z} (el punto del suelo o, con un
// edificio abierto por dentro, el del techo de los espacios del piso abierto; en metros con 2 decimales) y, si la pestaña
// encendida elige ahí un elemento, `map-element-picked` con {id}: cuál, lo decide `elementAt` (abajo). Con la pestaña
// `spaces` y sin formulario abierto, tocar un edificio además lo abre por dentro en el piso del filtro (la página, al
// recibir su id, deja la lista en ese edificio); con el interior abierto, lo que se toca es un espacio. En este marco el
// visor abre en 2D, sin el globo de «Usted está aquí», y no abre fichas, rutas ni el horario, ni toca la dirección ni los
// recientes (app.js). Después de un guardado (`map-editor-reload`, main.js) el visor nuevo arranca con la cámara donde la
// dejó el anterior.
// Lo que se dibuja (andador, fila de cajones, área verde, estacionamiento, jardinera) lo lleva el motor de dibujo, draw.js:
// mientras está encendido, los toques, el arrastre y Supr y Ctrl+Z son suyos, y el visor no avisa `map-point-picked`.
// Con el foco dentro de un diálogo o de un cajón (x-modal, x-drawer: abiertos atrapan el foco), o en un campo (app.js), el
// teclado no es del visor: ni Supr ni Ctrl+Z llegan al motor ni a los árboles.
export default function edit({THREE,D,S,B,SP,rootEl,stage,scene,camera,controls,ray,hit,setRay,flyRaw,setView,sig,pin,openInterior,closeInterior,FH,mergeGeoms,line,TR,drawTrees,toast}){
S.edit=null;S.preview=null;pin.visible=false;

// ---------- vista previa ----------
// Un color del tema (un token CSS, leído en el marco) o, si no se puede leer, `fallback`.
const token=(name,fallback)=>{const c=new THREE.Color(fallback),v=getComputedStyle(rootEl).getPropertyValue(name).trim();if(v)try{c.set(v)}catch(e){}return c};
const accent=token('--color-accent','#c2201e');
// Se dibuja sobre todo lo demás: sin prueba de profundidad y al final.
const over={depthTest:false,depthWrite:false,transparent:true};
const lineM=new THREE.LineBasicMaterial({color:accent,...over}),fillM=new THREE.MeshBasicMaterial({color:accent,opacity:.3,side:THREE.DoubleSide,...over}),dotM=new THREE.MeshBasicMaterial({color:accent,...over});
const dotG=new THREE.CircleGeometry(1,20);let pv=null;
// `stay`: dibuja el contorno sin mover la cámara (lo que abrió un toque en el visor, y toda vista previa del formulario).
const lift=()=>S.open?(S.floor-1)*FH+2.1:.6;
function preview(o,stay=o?.stay){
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
  pv.name='vista_previa';pv.position.y=lift();pv.traverse(x=>{x.renderOrder=999});scene.add(pv);if(stay)return;
  // cámara: al centro del contorno, a la distancia que lo deja entero a la vista (en 2D, desde arriba)
  const t=new THREE.Vector3((x0+x1)/2,0,(z0+z1)/2),dir=S.view==='2d'?new THREE.Vector3(0,1,.0001):camera.position.clone().sub(controls.target).normalize();if(dir.y<.6){dir.y=.6;dir.normalize()}
  flyRaw(t.clone().add(dir.multiplyScalar(Math.min(1150,Math.max(70,span*1.6+40)))),t)}

// ---------- entradas ----------
// Una entrada no tiene malla que tocar (el marcador del Inicio solo sale con una ruta o con su edificio elegido): en su
// pestaña cada una lleva un disco en su coordenada guardada, la que edita el formulario (ese marcador va pegado al muro),
// gris la estimada y del color de acento la confirmada. Van bajo la vista previa y se quitan al salir de la pestaña.
const estM=new THREE.MeshBasicMaterial({color:'#8A96A3',...over});let doors=null;
function showDoors(on){if(on===!!doors)return;if(doors){scene.remove(doors);doors=null;return}
  doors=new THREE.Group();doors.name='entradas';
  D.DOORS.forEach(d=>{const m=new THREE.Mesh(dotG,d.declared?dotM:estM);m.rotation.x=-Math.PI/2;m.position.set(d.c[0],.6,d.c[1]);m.scale.setScalar(1.5);m.renderOrder=998;doors.add(m)});scene.add(doors)}

// ---------- modo ----------
// Contorno de cada elemento del borrador por su id: lo que el formulario abre se dibuja desde aquí.
const OUT=new Map(),put=(id,shape,points)=>{if(id)OUT.set(id,{shape,points})};
put(D.TERRAIN_ID,'polygon',D.TERRAIN);D.BUILDINGS.forEach(b=>put(b.eid,'polygon',b.poly));D.SPACES.forEach(s=>put(s.eid,'polygon',s.poly));D.GROUNDS.forEach(g=>put(g.eid,'polygon',g.poly));D.GREENS.forEach(p=>put(p.eid,'polygon',p));D.PLANTERS.forEach(l=>put(l.eid,'polygon',l.poly));
D.WALKS.forEach(w=>put(w.eid,'line',w.p));D.DOORS.forEach(d=>put(d.eid,'point',[d.c]));D.STALLS.forEach(s=>put(s.id,'segment',[s.a,s.b]));
// `tapped`: el id que el último toque eligió, hasta que la página conteste (enable): si es lo que abre, la cámara no se mueve.
let selected,tapped=null;
// El piso en que se abre por dentro el edificio `bid`: `fl` si el edificio lo tiene (aunque no tenga espacios: el editor muestra
// el piso vacío) o, si no, el primero que tenga espacios; 0 si no tiene ni piso ni espacios.
const floorIn=(bid,fl)=>{if(fl>=1&&fl<=(D.BUILDINGS.find(b=>b.id===bid)?.floors||1))return fl;const f=D.SPACES.filter(s=>s.building===bid).map(s=>s.floor);return f.includes(fl)?fl:f.length?Math.min(...f):0};
// Deja abierto por dentro el edificio `bid` en ese piso; sin edificio, o si no tiene espacios, cierra el que esté abierto.
function inside(bid,fl){const f=bid?floorIn(bid,fl):0;if(!f){if(S.open)closeInterior();return}if(S.open!==bid||S.floor!==f)openInterior(bid,f)}
function enable(o){const tab=o?.tab||null,id=o?.selected??null,was=S.edit?.tab;S.edit={tab,floor:o?.floor||1};showDoors(tab==='entrances');
  // Antes de la vista previa: el contorno se dibuja a la altura del piso que queda abierto.
  const sp=tab==='spaces'?D.SPACES.find(s=>s.eid===id):null;
  inside(sp?sp.building:tab==='spaces'?D.BUILDINGS.find(b=>b.eid===o.building)?.id:null,sp?sp.floor:S.edit.floor);
  // Sin formulario no hay qué dibujar. Abrir un elemento no apaga el motor: eso lo decide la vista previa de su formulario.
  if(id!==selected){selected=id;if(id==null)drawOff();preview(OUT.get(id),id===tapped)}tapped=null;
  // Árboles: no hay formulario, así que el motor de dibujo se queda apagado y solo presta su arrastre (llega aquí, sin esperar
  // una vista previa). Al entrar a la pestaña el visor pasa a la vista de arriba, como al dibujar; después el admin puede volver a 3D.
  marked=new Set(o?.marked);tint();if(tab==='trees'){drawOff();loadDraw();if(was!=='trees'&&S.view!=='2d')setView('2d')}}
function disable(){S.edit=null;showDoors(false);drawOff();tint()}

// ---------- árboles ----------
// La pestaña Árboles no tiene formulario. Tocar suelo libre avisa en window `map-tree-placed` con {x, z}, solo en la vista
// de arriba: en 3D el punto del suelo queda detrás de lo que se toca (un muro, una copa) y un toque nunca agrega un árbol.
// Ahí, el toque que no eligió un árbol deja a la vista el aviso del motor de dibujo («Cambia a la vista de arriba para
// dibujar», `warn` de draw.js) hasta que el visor vuelve a la vista de arriba o sale de la pestaña (`hint`). Tampoco agrega
// nada un toque sobre un edificio: la cámara de la vista de arriba es de perspectiva, el punto del suelo de un techo cae
// detrás del muro, fuera del contorno, y el árbol quedaría escondido; el visor lo dice. Ni un toque a menos de una copa (la
// más ancha: 2.8 m por 1.4) de un punto ya avisado que la página no ha contestado (`sent`): un doble clic agrega un solo
// árbol.
// shortcut: cualquier respuesta a un alta vacía `sent` entero (un alta que nunca se contesta cierra su lugar solo hasta la
// siguiente respuesta), así que con dos altas en vuelo la respuesta de la primera deja de cuidar el punto de la segunda; si
// se llega a ver un árbol doble así, quitar de `sent` solo el punto contestado.
// Tocar un árbol avisa `map-element-picked` con su id, como en las demás; arrastrarlo (el arrastre es del motor de dibujo,
// draw.js, y solo en la vista de arriba: un arrastre que no pasa del umbral del toque es un toque) lo mueve en el visor y,
// al soltarlo, avisa `map-tree-moved` con {id, x, z}; Supr o Retroceso con un árbol elegido avisa `map-tree-removed` con
// {id}, una vez por árbol. Metros con 2 decimales.
// Qué árbol se toca o se agarra: el de la copa que toca el rayo del puntero (`crownAt`), que es lo que se ve; la cámara
// de la vista de arriba es de perspectiva, y lejos del centro una copa cae en pantalla a 2 o 3 m de su punto del suelo.
// Si el rayo no toca ninguna copa, el árbol más cercano al punto del suelo, hasta el radio de su copa (`elementAt`).
// La página contesta cada uno con `map-trees-changed` ({added: {id, p}}, {moved: {id, p}}, {removed: id} o
// {refused: {id, message}}): el visor cambia su lista (D.TREES) y rehace solo las mallas de los árboles (drawTrees, de
// app.js); no se arma otra vez. Un movimiento rechazado devuelve el árbol a `ok`, el último lugar que la página confirmó.
// En el editor la copa lleva el color por instancia: el suyo o, los de `marked` (dentro de un edificio: no se publican,
// MP-15), el de error del tema. Como el techo de un edificio de dos pisos tapa esa copa, cada marcado lleva además, sobre
// su copa y de su tamaño, un disco de ese rojo que no mira la profundidad (`arboles_marcados`): se ve desde arriba
// aunque el árbol no. El árbol elegido lleva un aro del color de acento alrededor de su copa (`arbol_elegido`). El disco
// y el aro van en el centro de la copa como está dibujada (su matriz en la malla), no en el punto del suelo, y se miden
// con la escala del árbol (`sc`, que deja drawTrees; la copa mide 2.8 m por esa escala).
const bad=token('--color-error','#b42318'),badM=new THREE.MeshBasicMaterial({color:bad,...over}),TREES=D.TREES||[],treeOf=id=>TREES.find(t=>t.eid===id);
const halo=new THREE.Mesh(new THREE.RingGeometry(1,1.15,32),dotM),marks=new THREE.Group(),M=new THREE.Matrix4();
halo.name='arbol_elegido';halo.rotation.x=-Math.PI/2;halo.renderOrder=998;halo.visible=false;marks.name='arboles_marcados';scene.add(halo,marks);
// `crowns`: la malla de las copas que hay (cambia con cada drawTrees). `white`, `green`: su material sin su color, y ese color. `gone`: el árbol que ya se pidió quitar.
// `sent`: los puntos avisados con `map-tree-placed` que la página no ha contestado. `hinting`: el aviso de 3D está a la vista.
let marked=new Set(),crowns=null,white=null,green=null,gone=null,sent=[],hinting=false;
// Deja `o` en el centro de la copa del árbol `i`, con `r` metros de radio.
const onCrown=(o,i,r)=>{crowns.getMatrixAt(i,M);o.position.setFromMatrixPosition(M);o.scale.setScalar(r)};
// Pone los colores, las marcas y el aro sobre las mallas que haya; las mallas son nuevas después de cada drawTrees().
function tint(){crowns=scene.getObjectByName('arboles_copas')||null;const s=crowns&&S.edit?.tab==='trees'?TREES.findIndex(t=>t.eid===selected):-1;
  marks.clear();halo.visible=s>=0;if(!crowns)return;
  if(s>=0)onCrown(halo,s,2.8*TREES[s].sc+.4);
  if(!white){white=crowns.material.clone();green=white.color.clone();white.color.set('#fff')}
  crowns.material=white;TREES.forEach((t,i)=>{const m=marked.has(t.eid);crowns.setColorAt(i,m?bad:green);if(!m)return;
    const d=new THREE.Mesh(dotG,badM);d.rotation.x=-Math.PI/2;d.renderOrder=997;onCrown(d,i,2.8*t.sc);marks.add(d)});
  if(crowns.instanceColor)crowns.instanceColor.needsUpdate=true}
// El árbol cuya copa toca el rayo del puntero, el que dejan hit() y under(); null si no toca ninguna.
const crownAt=()=>{if(!crowns)return null;crowns.updateWorldMatrix(true,false);return TREES[ray.intersectObject(crowns,false)[0]?.instanceId]?.eid??null};
function redraw(){drawTrees();tint()}
// Lo llama el arrastre del motor: el árbol sigue al puntero y, al soltarlo (`done`), se avisa a la página.
function moveTree(id,p,done){const t=treeOf(id);if(!t)return;t.ok??=t.p;t.p=[r2(p.x),r2(p.z)];redraw();if(done)emit('map-tree-moved',{id,x:t.p[0],z:t.p[1]})}
addEventListener('map-trees-changed',e=>{const d=e.detail||{},moved=treeOf(d.moved?.id),at=TREES.findIndex(t=>t.eid===d.removed),back=treeOf(d.refused?.id);
  if(d.added||d.refused&&!d.refused.id)sent=[];
  if(d.added)TREES.push({eid:d.added.id,p:d.added.p});
  if(moved)moved.p=moved.ok=d.moved.p;
  if(at>=0)TREES.splice(at,1);
  if(d.refused)gone=null;if(back?.ok)back.p=back.ok;
  redraw()},sig);
// El aviso de 3D dura mientras la pestaña sea Árboles y la vista no sea la de arriba: se revisa en cada cuadro.
function hint(){hinting=!!DR&&S.edit?.tab==='trees'&&S.view!=='2d'&&!sig.signal.aborted;DR?.warn(hinting);if(hinting)requestAnimationFrame(hint)}
// Un toque en Árboles que no eligió ningún árbol: agrega uno ahí o, si no se puede, dice por qué.
function plant(p,h){if(S.view!=='2d'){if(!hinting)hint();return}
  if(h.bid){toast('Un árbol no va dentro de un edificio.');return}
  if(!p||sent.some(q=>Math.hypot(p.x-q[0],p.z-q[1])<=3.92))return;
  const q=[r2(p.x),r2(p.z)];sent.push(q);emit('map-tree-placed',{x:q[0],z:q[1]})}

// ---------- clic ----------
// El plano que se lee es el que el admin ve: el suelo o, con un edificio abierto por dentro, el techo de los espacios del piso
// abierto (app.js `interior`: la losa mide .5 m y los muros 1.4 m). Desde arriba, lo dibujado a esa altura cae en pantalla lejos
// del suelo que tiene debajo: en el piso 2 son metros.
const seenY=()=>S.open?(S.floor-1)*FH+1.9:0,seen=new THREE.Plane(new THREE.Vector3(0,1,0),0),r2=v=>Math.round(v*100)/100;
const emit=(name,detail)=>window.dispatchEvent(new CustomEvent(name,{detail}));
// Geometría en el plano, con puntos [x, z] en metros y `p` como {x, z}: la distancia de `p` al tramo a–b, si `p` cae dentro
// del polígono `q` y el área de `q`.
const segDist=(p,a,b)=>{const dx=b[0]-a[0],dz=b[1]-a[1],l=dx*dx+dz*dz,t=l?Math.max(0,Math.min(1,((p.x-a[0])*dx+(p.z-a[1])*dz)/l)):0;return Math.hypot(p.x-a[0]-t*dx,p.z-a[1]-t*dz)};
const inPoly=(q,p)=>{let c=false;for(let i=0,j=q.length-1;i<q.length;j=i++)if((q[i][1]>p.z)!==(q[j][1]>p.z)&&p.x<(q[j][0]-q[i][0])*(p.z-q[i][1])/(q[j][1]-q[i][1])+q[i][0])c=!c;return c};
const area=q=>Math.abs(q.reduce((s,a,i)=>{const b=q[(i+1)%q.length];return s+a[0]*b[1]-b[0]*a[1]},0))/2;
// El id del elemento con la menor medida (`score`) entre los que no pasan de su tope (`max`); null si ninguno.
const least=(items,score,max=()=>1/0)=>{let best=null,bs=1/0;for(const it of items){const s=score(it);if(s<bs&&s<=max(it)){bs=s;best=it}}return best?.eid??null};
// Qué elemento del borrador elige un clic, según la pestaña del editor. Andadores, entradas y áreas no tienen malla que
// tocar: se buscan por `p`, el punto del plano que se lee, y ahí un edificio tocado no cuenta (manda la pestaña).
//   walkways   el andador del tramo más cercano, entre los que quedan a no más de la mitad de su ancho más 1.5 m
//   entrances  la entrada más cercana, a 3 m o menos
//   areas      el estacionamiento, la cancha, el área verde o la jardinera que contiene el punto (si son varios, el
//              más chico) o, si ninguno, el terreno cuando lo contiene
//   parkings   la fila de cajones cuya línea de frente queda a 1.5 m o menos (si son varias, la más cercana) y, si
//              ninguna, el estacionamiento que contiene el punto
//   trees      el árbol cuya copa tocó el rayo (`h.tree`, de `crownAt`); sin él, el árbol más cercano al punto, hasta el
//              radio de su copa (2.8 m por su escala) y 1.5 m como mínimo. Un toque dentro de una copa nunca agrega un
//              árbol: uno pegado a otro se agrega un poco más lejos y se arrastra
// En las demás decide `h`, lo que el rayo del clic tocó (hit()): el espacio, con el interior de su edificio abierto, o el
// edificio. Se publica tal cual como window.UbicaTec.elementAt({x, z}, tab), la sonda de las pruebas de navegador, que no
// trae rayo: en esas pestañas contesta null, y en `trees` mide solo desde el punto.
function elementAt(p,tab,h={}){
  if(tab==='trees')return h.tree??(p?least(TREES,t=>Math.hypot(p.x-t.p[0],p.z-t.p[1]),t=>Math.max(1.5,2.8*t.sc)):null);
  if(!['walkways','entrances','areas','parkings'].includes(tab))return h.sid?SP[h.sid].eid:h.bid?B[h.bid].eid:null;
  if(!p)return null;
  if(tab==='walkways')return least(D.WALKS,w=>Math.min(...w.p.slice(1).map((b,i)=>segDist(p,w.p[i],b))),w=>w.w/2+1.5);
  if(tab==='entrances')return least(D.DOORS,d=>Math.hypot(p.x-d.c[0],p.z-d.c[1]),()=>3);
  // Una fila del borrador trae su id como `id` (data.js no la toca); `least` lo lee de `eid`.
  const row=tab==='parkings'?least(D.STALLS.map(s=>({eid:s.id,a:s.a,b:s.b})),s=>segDist(p,s.a,s.b),()=>1.5):null;if(row)return row;
  // Un área verde es su lista de puntos; un estacionamiento (tipo 7), una cancha o una jardinera la llevan en `poly` (data.js).
  const poly=a=>a.poly||a,over=(tab==='areas'?[...D.GROUNDS,...D.GREENS,...D.PLANTERS]:D.GROUNDS.filter(g=>g.kind===7)).filter(a=>inPoly(poly(a),p));
  return least(over,a=>area(poly(a)))??(tab==='areas'&&inPoly(D.TERRAIN,p)&&D.TERRAIN_ID||null)}
// Lo llama app.js con el clic sin arrastre. hit() deja el rayo del clic en `ray`: de ahí sale el punto, antes de que el clic
// abra otro interior.
function tap(e){if(!S.edit)return;const h=hit(e);seen.constant=-seenY();const p=ray.ray.intersectPlane(seen,new THREE.Vector3());
  if(DR?.tap(p,e))return;
  if(p)emit('map-point-picked',{x:r2(p.x),z:r2(p.z)});
  // Un edificio sin espacios no tiene interior que abrir: el que esté abierto se queda hasta que la página cambie su filtro.
  if(S.edit.tab==='spaces'&&selected==null&&h.bid&&floorIn(h.bid,S.edit.floor))inside(h.bid,S.edit.floor);
  const trees=S.edit.tab==='trees';if(trees)h.tree=crownAt();
  const id=tapped=elementAt(p,S.edit.tab,h);if(id)emit('map-element-picked',{id});else if(trees)plant(p,h)}
// Lo llama app.js con cada tecla que no va a un campo. Primero el motor de dibujo; después, Supr sobre el árbol elegido.
function key(e){if(e.target?.closest?.('dialog,[role=dialog],.modal,.drawer'))return false;if(DR?.key(e))return true;
  if(S.edit?.tab!=='trees'||selected==null||selected===gone||e.key!=='Delete'&&e.key!=='Backspace')return false;
  e.preventDefault();emit('map-tree-removed',{id:gone=selected});return true}

// Sonda para las pruebas de navegador: dónde cae en pantalla el punto [x, z] del plano que se lee (coordenadas de cliente).
function screenOf(x,z){camera.updateMatrixWorld();const v=new THREE.Vector3(x,seenY(),z).project(camera),r=stage.getBoundingClientRect();return{x:Math.round(r.left+(v.x*.5+.5)*r.width),y:Math.round(r.top+(-v.y*.5+.5)*r.height)}}

// ---------- dibujo ----------
// El motor de dibujo (draw.js) llega en su propio trozo la primera vez que el formulario manda una vista previa con
// `draw: true`, y esa vista previa lo enciende. Lo apagan una vista previa del formulario con `draw` en falso (que se dibuja
// como siempre), cerrar el formulario, disableEdit() y soltar el visor. `want`: la vista previa que espera al trozo.
// Mientras el trozo llega, y si no baja (el rechazo queda a la vista a propósito), lo tecleado se dibuja como siempre.
// La pestaña Árboles lo pide al abrirse (enable), por su arrastre: `trees` es lo que el motor usa de aquí para eso.
let DR=null,asked=null,want=null;
const loadDraw=()=>asked??=import('./draw.js').then(m=>{DR=m.default({THREE,D,S,camera,controls,ray,setView,screenOf,rootEl,selected:()=>selected,stage,scene,preview,under,lift,accent,mergeGeoms,line,trees:{at:p=>elementAt(p,'trees',{tree:crownAt()}),move:moveTree,pick:id=>emit('map-element-picked',{id:tapped=id})}});if(want&&!sig.signal.aborted)DR.preview(want);want=null});
// Apunta el rayo al puntero y da el punto del plano que se lee.
const under=e=>{setRay(e);seen.constant=-seenY();return ray.ray.intersectPlane(seen,new THREE.Vector3())};
function drawOff(){want=null;DR?.reset()}
function formPreview(d){const draws=!!d?.draw;if(draws&&DR){DR.preview(d);return}
  if(!draws)drawOff();
  preview(d);if(!draws)return;
  want=d;loadDraw()}

// La cámara sobrevive a un guardado: al soltarse el visor queda anotada en el marco (el mismo elemento antes y después) y
// el visor que sigue arranca ahí, con su vista 2D o 3D y sin vuelo. El primer visor de la página abre en 2D.
const kept=rootEl.__cam;setView(kept?kept[2]:'2d');
if(kept){camera.position.fromArray(kept[0]);controls.target.fromArray(kept[1]);flyRaw(camera.position.clone(),controls.target.clone(),1)}
stage.addEventListener('ubicatec:stage-dispose',()=>{rootEl.__cam=[camera.position.toArray(),controls.target.toArray(),S.view];drawOff()},{once:true});
addEventListener('map-editor-preview',e=>formPreview(e.detail),sig);
addEventListener('map-draw-command',e=>DR?.command(e.detail?.name),sig);
// Un arrastre que el navegador cancela termina como si se soltara: los controles de la cámara no se quedan apagados.
stage.addEventListener('pointercancel',e=>DR?.pointerUp(e),sig);
return{tap,down:e=>!!DR?.pointerDown(e),move:e=>!!DR?.pointerMove(e),up:e=>!!DR?.pointerUp(e),key,
  api:{enableEdit:enable,disableEdit:disable,preview,screenOf,elementAt,trees:()=>({...TR,marked:marks.children.length,drag:!!DR}),drawState:()=>DR?DR.state():{active:false,adding:false,points:0,handles:0,selected:null,view:S.view,seq:0,snapped:null,lastPoint:null,rowStalls:0,rowSide:null}}};
}
