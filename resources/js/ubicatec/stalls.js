// Cajones de las filas de un estacionamiento (MP-10). Viaja en su propio trozo: app.js lo pide solo cuando el mapa trae
// filas de cajones (D.STALLS), así que un mapa sin filas no lo descarga ni crea nada.

// La geometría de una fila, en metros [x, z] y sin three.js. La fila va de `a` a `b` con `n` cajones del mismo ancho. Con
// `u` la dirección de `a` a `b`, la normal izquierda es (u.z, −u.x): con el norte arriba y caminando de `a` a `b`, la mano
// izquierda. Devuelve:
//   lines  las rayas, cada una [p1, p2]: una división en cada borde de cajón (n + 1), del largo del fondo y hacia el lado
//          de la fila (con `both` cruza la línea de frente y es una sola raya, de un fondo al otro), y la línea de frente,
//          de `a` a `b`;
//   fills  en una fila de discapacitados, el rectángulo [p1, p2, p3, p4] de cada cajón (con `both`, los de los dos lados).
// Una fila sin largo, sin cajones o sin fondo no da nada.
export function stallStrips({a,b,n,t,side,depth}){
  const dx=b[0]-a[0],dz=b[1]-a[1],L=Math.hypot(dx,dz),lines=[],fills=[];
  if(!(L>0&&n>=1&&depth>0))return{lines,fills};
  const w=L/n,u=[dx/L,dz/L],l=[u[1]*depth,-u[0]*depth];
  // hacia dónde abren los cajones: 1 es la izquierda y −1 la derecha
  const sides=side==='both'?[1,-1]:side==='right'?[-1]:[1];
  // el punto a `i` cajones de `a` sobre la fila y a `k` fondos hacia la izquierda
  const at=(i,k)=>[a[0]+u[0]*i*w+l[0]*k,a[1]+u[1]*i*w+l[1]*k];
  for(let i=0;i<=n;i++)lines.push([at(i,sides.length>1?-1:0),at(i,sides[0])]);
  lines.push([a,b]);
  if(t==='accessible')for(const k of sides)for(let i=0;i<n;i++)fills.push([at(i,0),at(i+1,0),at(i+1,k),at(i,k)]);
  return{lines,fills}}

// Dibuja todas las filas (`rows`) en dos mallas para todo el campus: `cajones_lineas`, las rayas, con el material de las
// líneas del visor (`line`), y `cajones_accesibles`, los rellenos azules de los cajones de discapacitados; la que no tiene
// nada que dibujar no se crea. Las rayas miden 12 cm de ancho y van 3 cm sobre la losa del estacionamiento (`y` es la
// altura de la losa); los rellenos, 1 cm más abajo, para que las rayas queden encima. Cada raya y cada relleno son dos
// triángulos acostados: no proyectan sombra y no hay trabajo por cuadro. Las mallas quedan en `parent`, dentro de la
// escena: al soltarse el visor el escenario libera sus geometrías y materiales con los de todo lo demás (three-d-stage,
// `dispose`). Devuelve la cuenta que publica la sonda window.UbicaTec.stalls().
export default function draw({THREE,rows,parent,mergeGeoms,line,y}){
  const mid=(p,q)=>[(p[0]+q[0])/2,(p[1]+q[1])/2],len=(p,q)=>Math.hypot(q[0]-p[0],q[1]-p[1]);
  // un rectángulo acostado a la altura `h`: su centro `c`, su largo de `p` hacia `q` y su ancho `wid`
  const flat=(c,p,q,wid,h)=>new THREE.PlaneGeometry(len(p,q),wid).rotateX(-Math.PI/2).rotateY(-Math.atan2(q[1]-p[1],q[0]-p[0])).translate(c[0],h,c[1]);
  const L=[],F=[];
  for(const r of rows){const s=stallStrips(r);
    for(const [p,q] of s.lines)L.push(flat(mid(p,q),p,q,.12,y+.03));
    for(const [p,q,o] of s.fills)F.push(flat(mid(p,o),p,q,len(q,o),y+.02))}
  // `m` arma el material solo si la malla se crea
  const mesh=(list,name,m)=>{if(!list.length)return 0;const me=new THREE.Mesh(mergeGeoms(list),m());me.name=name;me.receiveShadow=true;parent.add(me);return 1};
  // El relleno lleva su desplazamiento de polígono entre el de la losa (2) y el de las líneas (8), como las capas del suelo en app.js.
  const blue=()=>new THREE.MeshStandardMaterial({name:'cajon_accesible',color:'#2F6DB5',roughness:.9,metalness:0,polygonOffset:true,polygonOffsetFactor:-5,polygonOffsetUnits:-10});
  return{rows:rows.length,lines:L.length,fills:F.length,meshes:mesh(L,'cajones_lineas',()=>line)+mesh(F,'cajones_accesibles',blue)}}
