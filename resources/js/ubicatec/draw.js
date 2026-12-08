// Motor de dibujo del editor del mapa: en la vista de arriba el admin toca para agregar puntos, arrastra manijas, inserta y
// borra puntos, y el formulario recibe la lista entera. Solo lo pide edit.js, la primera vez que una vista previa del
// formulario trae `draw: true`, y viaja en su propio trozo: ni el Inicio ni el editor lo descargan antes de dibujar.
// edit.js le pasa lo que usa del visor (`under(e)` apunta el rayo al puntero y da el punto del plano que se lee, `lift()` la
// altura a la que va la vista previa, `preview` la dibuja) y le reenvía los eventos; un `true` de vuelta quiere decir que el
// motor consumió el evento.
//   preview(detail)   una vista previa del formulario con `draw: true`. La primera enciende el motor: pasa a la vista de
//                     arriba y toma sus puntos y si se está trazando (`adding`). Después solo cambia los puntos la que no
//                     trae `echo` (lo tecleado); la que lo trae es la respuesta a lo que el motor mandó, y sus puntos ya los
//                     tiene. Una sin `echo` que llega a medio arrastre se aplica al soltar, salvo el punto arrastrado.
//   tap(p)            con `adding`, agrega el punto al final; a menos de 1 m del último no lo duplica. Un polígono se cierra
//                     tocando su primer punto: a 1.5 m o menos de él o, si la marca del punto mide más en pantalla, sobre
//                     ella. Una línea, con dos toques a menos de 400 ms y de 1 m (o del radio de esa marca); un segmento,
//                     solo, en su segundo punto. Mientras el motor está encendido el toque no lee el punto.
//   pointerDown/Move/Up   arrastrar una manija mueve su punto (la cámara se queda quieta); la manija chica del centro de un
//                     lado inserta un punto ahí. Una manija tocada queda elegida. Mientras se traza cada punto lleva su
//                     marca, pero no se arrastra ni hay manijas de lado: ahí todo toque agrega o cierra.
//   key(e)            Supr (o Retroceso) borra la manija elegida si la forma conserva su mínimo; Ctrl+Z quita el último punto.
//   command(name)     `finish` cierra, `undo` quita el último punto y `restart` vacía y vuelve a trazar.
//   reset()           lo apaga: quita manijas, etiquetas, aviso y vista previa.
//   state()           la sonda window.UbicaTec.drawState().
// Cada cambio emite en window `map-points-drawn` con {points: [[x, z]…] en metros con 2 decimales, closed, seq}. Una forma
// con menos puntos que su mínimo no está terminada: no se cierra, y quitarle puntos la deja trazándose otra vez. En 3D no
// se dibuja: las manijas y las etiquetas se esconden y el visor lo dice.
export default function draw({THREE,S,camera,controls,ray,setView,screenOf,rootEl,stage,scene,preview,under,lift,accent}){
// Mínimo y máximo de puntos de cada forma que se dibuja (MapShape); el servidor los valida al guardar.
const LIM={polygon:[3,60],line:[2,60],segment:[2,2]};
const r2=v=>Math.round(v*100)/100,dist=(a,b)=>Math.hypot(a[0]-b[0],a[1]-b[1]);
// `acked`: el último `seq` que el formulario ya contestó. `drag`: la manija que se arrastra. `tapT`, `tapP`: el toque anterior.
let on=false,adding=false,shape='polygon',pts=[],sel=-1,seq=0,acked=0,drag=null,tapT=0,tapP=null,raf=0,note=null;

// ---------- manijas y etiquetas ----------
// Las manijas van sobre la vista previa (sin prueba de profundidad, y su grupo después del de ella) y miden lo mismo en
// pantalla a cualquier distancia: 9 px de radio la de un punto y 6 px la del centro de un lado, y más donde el puntero es un
// dedo. Las etiquetas son del DOM, en el contenedor de las del visor.
const over={depthTest:false,depthWrite:false,transparent:true},mat=o=>new THREE.MeshBasicMaterial({...o,...over});
const fillM=mat({color:'#fff'}),midM=mat({color:'#fff',opacity:.7}),selM=mat({color:accent}),ringM=mat({color:accent});
const discG=new THREE.CircleGeometry(1,24),ringG=new THREE.RingGeometry(.68,1,24),hs=new THREE.Group(),lb=[],host=rootEl.querySelector('#labels'),big=matchMedia('(pointer:coarse)').matches?1.6:1;hs.name='manijas';hs.renderOrder=1000;
const knob=(x,z,i,mid)=>{const h=new THREE.Mesh(discG,mid?midM:i===sel?selM:fillM),r=new THREE.Mesh(ringG,ringM);h.rotation.x=-Math.PI/2;h.position.set(x,0,z);h.userData={i,mid};r.renderOrder=1;h.add(r);return h};
// Los lados que se miden: un polígono ya cerrado los tiene todos; lo que se traza y las líneas, los tramos entre sus puntos.
const sides=()=>shape==='polygon'&&!adding&&pts.length>2?pts.length:Math.max(0,pts.length-1);
// El radio, en metros, de la marca de un punto: sus 9 px a la distancia del objetivo de la cámara. Lejos, mide varios metros.
const mark=()=>9*big*2*camera.position.distanceTo(controls.target)*Math.tan(camera.fov*Math.PI/360)/(stage.clientHeight||1);
// Acomoda lo que depende de la cámara; corre en cada cuadro mientras el motor está encendido.
function place(){const top=S.view==='2d';hs.visible=top;
  if(top===!!note){if(top){note.remove();note=null}else{note=document.createElement('div');note.id='draw3d';note.dataset.testid='map-draw-3d';note.setAttribute('role','status');note.textContent='Cambia a la vista de arriba para dibujar';rootEl.appendChild(note)}}
  if(!top){lb.forEach(el=>el.style.display='none');return}
  const r=mark();hs.position.y=lift();hs.children.forEach(h=>h.scale.setScalar(h.userData.mid?r*2/3:r));
  // Primero se lee todo y luego se escribe. Un lado que en pantalla mide menos que su etiqueta no la lleva.
  const rr=rootEl.getBoundingClientRect(),sp=pts.map(p=>screenOf(p[0],p[1]));
  lb.forEach((el,i)=>{const a=sp[i],b=sp[(i+1)%sp.length],fits=Math.hypot(a.x-b.x,a.y-b.y)>=48;el.style.display=fits?'':'none';if(fits)el.style.transform=`translate(-50%,-100%) translate(${(a.x+b.x)/2-rr.left}px,${(a.y+b.y)/2-rr.top-12}px)`})}
// Dibuja el estado: la vista previa (el contorno, de edit.js), las manijas y el largo de cada lado. `stay` en falso lleva la cámara al contorno.
function show(stay=true){preview({shape,points:pts},stay);hs.clear();const n=pts.length,k=sides();
  pts.forEach(([x,z],i)=>hs.add(knob(x,z,i,false)));if(!adding&&n<LIM[shape][1])for(let i=0;i<k;i++){const b=pts[(i+1)%n];hs.add(knob((pts[i][0]+b[0])/2,(pts[i][1]+b[1])/2,i,true))}
  while(lb.length>k)lb.pop().remove();while(lb.length<k){const el=document.createElement('div');el.className='ut-mea';host.appendChild(el);lb.push(el)}
  lb.forEach((el,i)=>el.textContent=dist(pts[i],pts[(i+1)%n]).toFixed(1)+' m');place()}
function tick(){if(!on)return;raf=requestAnimationFrame(tick);place()}

// ---------- cambios ----------
const emit=closed=>window.dispatchEvent(new CustomEvent('map-points-drawn',{detail:{points:pts.map(p=>[r2(p[0]),r2(p[1])]),closed,seq:++seq}}));
function close(){adding=pts.length<LIM[shape][0];emit(!adding);show();return true}
function onPreview(d){const got=(Array.isArray(d.points)?d.points:[]).filter(p=>Array.isArray(p)&&Number.isFinite(p[0])&&Number.isFinite(p[1])).map(p=>[p[0],p[1]]);
  shape=LIM[d.shape]?d.shape:'polygon';
  // setView vuela desde donde esté la cámara: solo si hace falta, para no cortar el vuelo que abrió el elemento; y ahí la cámara va al contorno.
  if(!on){on=true;adding=!!d.adding;pts=got;sel=-1;acked=seq;tapP=null;scene.add(hs);const fly=S.view!=='2d';if(fly)setView('2d');show(!fly);tick();return}
  if(d.echo!=null){acked=Math.max(acked,d.echo);return}
  // El formulario todavía no contesta lo último dibujado: esta vista previa es de antes, y lo dibujado la va a reemplazar.
  if(acked<seq)return;
  if(drag){drag.later=got;return}
  pts=got;if(sel>=pts.length)sel=-1;show()}
function tap(p){if(!on)return false;if(S.view!=='2d'||!p)return true;
  if(!adding){if(sel>=0){sel=-1;show()}return true}
  // Tocar el primer punto es tocar su marca: con la cámara lejos, 1.5 m son un par de pixeles y la marca mide 9 de radio.
  const q=[r2(p.x),r2(p.z)],now=performance.now(),n=pts.length,r=mark(),twice=tapP&&now-tapT<400&&dist(q,tapP)<Math.max(1,r),first=shape==='polygon'&&n&&dist(q,pts[0])<=Math.max(1.5,r);tapT=now;tapP=q;
  if(first&&n>2||shape==='line'&&twice)return close();
  if(first||n&&dist(q,pts[n-1])<1||n>=LIM[shape][1])return true;
  pts.push(q);if(shape==='segment'&&n===1)return close();
  emit(false);show();return true}
function command(name){if(!on||drag)return;if(name==='finish')return void close();
  if(name==='undo'){pts.pop();if(pts.length<LIM[shape][0])adding=true}else if(name==='restart'){pts=[];adding=true}else return;
  sel=-1;tapP=null;emit(false);show()}
function key(e){if(!on||S.view!=='2d')return false;const undo=(e.ctrlKey||e.metaKey)&&!e.shiftKey&&e.key?.toLowerCase()==='z';
  if(!undo&&e.key!=='Delete'&&e.key!=='Backspace')return false;e.preventDefault();if(drag)return true;
  if(undo)command('undo');else if(sel>=0&&pts.length>LIM[shape][0]){pts.splice(sel,1);sel=-1;emit(false);show()}
  return true}

// ---------- arrastre ----------
function pointerDown(e){if(!on||adding||drag||e.button||S.view!=='2d')return false;
  // Las manijas se acomodan en cada cuadro: aquí se ponen al día antes de lanzar el rayo. Sobre la de un lado gana la de un punto.
  under(e);place();hs.updateMatrixWorld(true);const hit=ray.intersectObjects(hs.children,false),h=(hit.find(x=>!x.object.userData.mid)||hit[0])?.object.userData;if(!h)return false;
  drag={i:h.i,mid:h.mid,id:e.pointerId,x:e.clientX,y:e.clientY,moved:false};if(!h.mid&&sel!==h.i){sel=h.i;show()}
  controls.enabled=false;try{stage.setPointerCapture(e.pointerId)}catch(err){} // un evento sintético (las pruebas) no tiene puntero activo
  return true}
function pointerMove(e){if(!drag)return false;if(e.pointerId!==drag.id||!drag.moved&&Math.hypot(e.clientX-drag.x,e.clientY-drag.y)<=6)return true;
  const p=under(e);if(!p)return true;
  // La manija del centro de un lado se vuelve un punto nuevo, después del primero de ese lado, al empezar a moverse.
  if(drag.mid){drag.mid=false;drag.ins=true;pts.splice(++drag.i,0,[0,0]);sel=drag.i}
  drag.moved=true;pts[drag.i]=[r2(p.x),r2(p.z)];show();return true}
function pointerUp(e){if(!drag)return false;if(e.pointerId!==drag.id)return true;
  const d=drag;drag=null;controls.enabled=true;try{stage.releasePointerCapture(d.id)}catch(err){}
  if(d.later){const kept=pts[d.i];pts=d.later;if(d.moved){if(d.ins)pts.splice(d.i,0,kept);else if(d.i<pts.length)pts[d.i]=kept}if(sel>=pts.length)sel=-1;show()}
  if(d.moved)emit(false);return true}

function reset(){if(!on)return;on=adding=false;pts=[];sel=-1;tapP=null;if(drag){drag=null;controls.enabled=true}
  cancelAnimationFrame(raf);hs.clear();scene.remove(hs);lb.splice(0).forEach(el=>el.remove());note?.remove();note=null;preview(null)}
const state=()=>({active:on,adding,points:pts.length,handles:on&&!adding&&S.view==='2d'?hs.children.length:0,selected:sel<0?null:sel,view:S.view,seq});
return{preview:onPreview,pointerDown,pointerMove,pointerUp,tap,key,command,reset,state};
}
