# Acceso y cuenta: cómo nace una cuenta y cómo entra una persona

> **Qué es este archivo.** Cómo funciona hoy este proceso en Nexus, reconstruido del código de `develop`
> (commit `c69e88a5`, 7 de diciembre de 2026; credenciales temporales, CF-11, el 8 de diciembre de 2026). Describe lo que el sistema hace, no lo que debería hacer. Quien cambie
> el proceso actualiza este archivo en el mismo PR. Índice y simbología: [README.md](README.md).

## Resumen

Toda persona que usa Nexus tiene una cuenta (`users`) cuyo usuario es su RFC, su número de empleado o su número de
control. Las cuentas del personal y de los docentes **nacen activas y sin acceso** (sin contraseña) y se activan con
una **invitación de acceso**: un correo con el usuario y un enlace de 7 días para elegir la contraseña. Las de los
alumnos las crea la migración del SII con su NIP. Al entrar, Nexus obliga a cambiar la contraseña por defecto o el
NIP del SII y a aceptar el aviso de privacidad vigente; después la persona trabaja con su **perfil activo**. El admin
da de baja, reactiva y restablece (con un enlace al correo, o sin correo, con la contraseña por defecto y cambio
obligatorio); la contraseña olvidada se recupera con un enlace al correo institucional. El usuario se guarda siempre en
mayúsculas (AC-26). Lo que
queda listo es una cuenta con acceso a la que [Personas, puestos y permisos](02-personas-puestos-y-permisos.md) le
da sus puestos.

## Actores

| Actor | Permiso o puesto en el código | Qué hace aquí |
|---|---|---|
| Admin | puesto `admin`, con ese perfil activo; `core.user.create`, `core.user.update`, `core.user.invite`, `core.user.reset_password`, `core.user.deactivate`, `core.user.reactivate`, `core.access.manage` (candados de CF-03: ningún otro puesto los recibe) | Da de alta al personal, manda y reenvía invitaciones, manda credenciales temporales por correo, restablece contraseñas (con correo o sin él), da de baja y reactiva cuentas, decide qué perfiles inician sesión |
| Persona del personal (docentes incluidos) | cualquier puesto del personal, o ninguno | Activa su acceso con la invitación, entra, cambia su contraseña, acepta el aviso de privacidad, cambia de perfil y de periodo. Quien entra sin ningún puesto (lo permite «Personal sin puesto», encendido por omisión) no tiene perfil activo ni permisos: queda en Inicio (el mapa del campus) y el menú no le muestra «Resumen» |
| Alumno | puesto `alumno` | Entra con su número de control y su NIP del SII, y tiene que cambiarlo por una contraseña propia |
| Jefe de departamento | `faculty.teacher_user.invite` (por unidad) | Manda o reenvía la invitación a los docentes de su departamento sin otro puesto del personal, solo con el envío «Invitación al validar el catálogo de docentes» (`catalog_validation.teacher_invitation`, CE-03) encendido (por omisión, apagado). Con su perfil de jefe, «Docentes» no sale en su menú (MN-08; si además está enfocado en validar, MN-09, solo ve Mi espacio y lo que valida): llega a la ficha del docente por los enlaces de la revisión de docentes |
| Comunicación y Difusión (jefa y personal de área) | `core.login_notice.view` y `.manage`, `core.login_shortcut.view` y `.manage` (aplican a la unidad `COMUNICACION`); el admin también | Mantiene los avisos y los atajos de la pantalla de acceso |
| Directivo | `core.assignment.view` (excepción de fábrica de CF-03; solo lectura) | Ve la ficha de la persona y su bloque «Cuenta», sin acciones |
| Operador del servidor | comando `core:provision-staff` | Activa cuentas del personal con la contraseña por defecto (excepción de CO-11) |
| Nexus (automático) | colas, eventos y middleware del grupo `web` | Invita al validar el catálogo de docentes o al publicar una orden de selección (cada una solo con su envío encendido, CE-03), crea cuentas en la migración del SII, cierra sesiones |

## Diagrama

### Diagrama general

```mermaid
flowchart TB
    subgraph ADM["Admin"]
        A1(["Da de alta a una persona del personal"])
        A2["Envía o reenvía la invitación"]
        A3["Da de baja la cuenta"]
        A4["Reactiva la cuenta"]
    end
    subgraph SIS["Nexus (automático)"]
        S0(["Alta de un docente o migración del personal"])
        S9(["Migración del SII de los alumnos"])
        S1[["La cuenta nace activa y sin acceso"]]
        S10[["Le pone su NIP del SII como contraseña"]]
        S2[["Invitación automática por validación u orden de selección"]]
        S3[["Manda el correo con usuario y enlace de 7 días"]]
        S4{"¿El enlace sigue sirviendo?"}
        S5{"¿La contraseña nueva cumple?"}
        S6[["Activa el acceso e inicia la sesión"]]
        S7{"¿Debe cambiar su contraseña o su NIP?"}
        S8{"¿Aceptó el aviso de privacidad vigente?"}
        S11[["Termina sus puestos y le quita el acceso"]]
    end
    subgraph PER["Persona"]
        P1["Abre el enlace y elige su contraseña"]
        P2(["Este enlace ya no sirve"])
        P3["Entra con su usuario y contraseña o NIP"]
        P4["Cambia su contraseña y acepta el aviso"]
        P5["Lee el aviso y elige «Acepto»"]
        P6(["Usa Nexus con su perfil activo"])
    end
    A1 --> S1
    S0 --> S1
    S9 --> S10
    S10 --> P3
    S1 --> A2
    S1 --> S2
    A2 --> S3
    S2 --> S3
    S3 -.->|"avisa"| P1
    P1 --> S4
    S4 -->|"no"| P2
    S4 -->|"sí"| S5
    S5 -->|"no"| P1
    S5 -->|"sí"| S6
    S6 --> S8
    P3 --> S7
    S7 -->|"sí"| P4
    S7 -->|"no"| S8
    P4 --> P6
    S8 -->|"no"| P5
    S8 -->|"sí"| P6
    P5 --> P6
    A3 --> S11
    A4 --> S1
```

### Entrar a Nexus (primer ingreso y diario)

```mermaid
flowchart TB
    subgraph PER["Persona"]
        P1(["Abre la pantalla de acceso"])
        P2["Escribe su usuario (en mayúsculas o minúsculas) y su contraseña o NIP"]
        P3["Cambia su contraseña y marca la casilla del aviso"]
        P4["Lee el aviso de privacidad y elige «Acepto»"]
        P5["Puede elegir otro perfil en «Actuando como»"]
        P6(["Trabaja con su perfil activo"])
    end
    subgraph SIS["Nexus (automático)"]
        S0[["Pasa el usuario a mayúsculas"]]
        S1{"¿El usuario acumula fallos y debe esperar?"}
        S2(["Demasiados intentos, con los segundos que faltan"])
        S3{"¿Activo, con contraseña y la escribió bien?"}
        S4(["Mismo mensaje que una contraseña incorrecta"])
        S5{"¿Le queda algún perfil habilitado para entrar?"}
        S6(["Tu acceso a Nexus todavía no está habilitado"])
        S7[["Anota el acceso y toma el último perfil usado"]]
        S8{"¿Debe cambiar su contraseña o su NIP?"}
        S9{"¿Aceptó el aviso de privacidad vigente?"}
        S10{"¿Tiene más de un puesto?"}
    end
    P1 --> P2
    P2 --> S0
    S0 --> S1
    S1 -->|"sí"| S2
    S1 -->|"no"| S3
    S3 -->|"no"| S4
    S3 -->|"sí"| S5
    S5 -->|"no"| S6
    S5 -->|"sí"| S7
    S7 --> S8
    S8 -->|"sí"| P3
    S8 -->|"no"| S9
    P3 --> S10
    S9 -->|"no"| P4
    S9 -->|"sí"| S10
    P4 --> S10
    S10 -->|"sí"| P5
    S10 -->|"no"| P6
    P5 --> P6
```

### Recuperar la contraseña

```mermaid
flowchart TB
    subgraph PER["Persona"]
        P1(["Elige «¿Olvidaste tu contraseña?» en la pantalla de acceso"])
        P2["Escribe su usuario"]
        P3["Abre el enlace y elige la contraseña nueva"]
        P4(["Vuelve a la pantalla de acceso y entra"])
        P5(["Este enlace ya no sirve"])
    end
    subgraph ADM["Admin"]
        A1["«Restablecer y enviar por correo» en la ficha"]
        A2{"¿Activa, con contraseña, correo institucional y cuenta de envío conectada?"}
        A3(["Ve el motivo y no sale el enlace"])
        A4["«Restablecer sin correo» en la ficha"]
        A5{"¿Cuenta activa y no es la suya?"}
        A6(["Ve el motivo y no cambia nada"])
        A7["«Enviar credenciales» en «Turnos del día»<br/>(confirma viendo el correo de destino)"]
        A8{"¿Puede invitarla, cuenta activa, no alumno, no la suya, correo institucional<br/>y, si ya usa su cuenta, el correo de su cuenta?"}
        A9{"¿El correo sale de verdad (transporte que no sea log ni array)<br/>y hay cuenta de envío conectada?"}
        A10(["Ve el motivo y no cambia nada"])
        A11["Reintenta el correo «Fallido» en «Correos y colas»<br/>o vuelve a mandar las credenciales"]
    end
    subgraph SIS["Nexus (automático)"]
        S1[["Responde siempre lo mismo y encola el envío"]]
        S2{"¿Activo, con contraseña y correo institucional confirmado o de alumno?"}
        S3(["No manda nada"])
        S4[["Crea el enlace de 60 minutos y manda el correo"]]
        S5{"¿Es el último enlace y no ha vencido?"}
        S6{"¿La contraseña nueva cumple?"}
        S7[["Guarda la contraseña propia y cierra las demás sesiones"]]
        S8[["Pone la contraseña por defecto con cambio obligatorio, sin correo, y cierra sus demás sesiones"]]
        S9[["Pone una contraseña temporal propia con cambio obligatorio, cierra sus demás sesiones<br/>y encola el correo; si no se puede encolar, no cambia nada"]]
    end
    P1 --> P2
    P2 --> S1
    S1 --> S2
    S2 -->|"no"| S3
    S2 -->|"sí"| S4
    A1 --> A2
    A2 -->|"no"| A3
    A2 -->|"sí"| S4
    A4 --> A5
    A5 -->|"no"| A6
    A5 -->|"sí"| S8
    S8 -.->|"entra con la por defecto y debe cambiarla"| P4
    A7 --> A8
    A8 -->|"no"| A10
    A8 -->|"sí"| A9
    A9 -->|"no"| A10
    A9 -->|"sí"| S9
    S9 -.->|"entra con la temporal y debe cambiarla"| P4
    S9 -.->|"si el servicio de correo no lo entrega, queda «Fallido»"| A11
    S4 -.->|"avisa"| P3
    P3 --> S5
    S5 -->|"no"| P5
    S5 -->|"sí"| S6
    S6 -->|"no"| P3
    S6 -->|"sí"| S7
    S7 --> P4
```

### Dar de baja y reactivar una cuenta del personal

```mermaid
flowchart TB
    subgraph ADM["Admin"]
        A1(["«Dar de baja» en la ficha de la persona"])
        A2["Elige el motivo y revisa la vista previa"]
        A3(["«Reactivar» en la ficha de una cuenta inactiva"])
        A4["Captura su correo y manda la invitación"]
    end
    subgraph SIS["Nexus (automático)"]
        S1{"¿Es él mismo, un alumno o el último admin?"}
        S2(["No se da de baja y dice por qué"])
        S3[["Termina hoy sus puestos, salvo docente y alumno"]]
        S4[["Cuenta inactiva, sin contraseña ni invitación"]]
        S5(["Su sesión se cierra en la siguiente petición"])
        S6{"¿La dio de baja el panel?"}
        S7(["No se reactiva aquí y dice dónde"])
        S8[["Cuenta activa y sin acceso, sus puestos no regresan"]]
        S9{"¿Tiene correo institucional?"}
        S10[["Manda la invitación del admin"]]
    end
    subgraph PER["Persona"]
        P1(["Recibe la invitación y activa su acceso"])
    end
    A1 --> A2
    A2 --> S1
    S1 -->|"sí"| S2
    S1 -->|"no"| S3
    S3 --> S4
    S4 --> S5
    A3 --> S6
    S6 -->|"no"| S7
    S6 -->|"sí"| S8
    S8 --> S9
    S9 -->|"sí"| S10
    S9 -->|"no"| A4
    A4 --> S10
    S10 -.->|"avisa"| P1
```

## Estados

El estado del acceso no se guarda: lo calcula `Core\Enums\UserAccess` con la contraseña, la invitación y el cambio
obligatorio. Que la cuenta esté activa (`users.is_active`) es aparte: una cuenta inactiva no entra aunque tenga
contraseña, y la que dio de baja el panel lleva además `users.deactivated_at`.

```mermaid
stateDiagram-v2
    [*] --> sin_acceso : Nace la cuenta (alta en el panel, docente o migración del personal)
    sin_acceso --> invitado : Se manda la invitación de acceso
    invitado --> invitado : Se reenvía la invitación y el enlace anterior deja de servir
    invitado --> con_acceso : La persona abre el enlace y elige su contraseña
    invitado --> sin_acceso : Cambia o se borra el correo, se revoca el acceso, se da de baja o un paquete deja sin efecto la invitación
    sin_acceso --> con_acceso : La migración del SII le pone su NIP (alumno)
    sin_acceso --> debe_cambiar : El comando de aprovisionamiento pone la contraseña por defecto
    invitado --> debe_cambiar : El comando de aprovisionamiento pone la contraseña por defecto
    con_acceso --> debe_cambiar : Entra escribiendo la contraseña por defecto
    sin_acceso --> debe_cambiar : El admin usa «Restablecer sin correo»
    con_acceso --> debe_cambiar : El admin usa «Restablecer sin correo»
    sin_acceso --> debe_cambiar : El admin manda credenciales temporales
    invitado --> debe_cambiar : El admin manda credenciales temporales
    con_acceso --> debe_cambiar : El admin manda credenciales temporales
    debe_cambiar --> con_acceso : Cambia su contraseña o la restablece con el enlace
    con_acceso --> sin_acceso : Baja de la cuenta o acceso revocado (también por paquete)
    debe_cambiar --> sin_acceso : Baja de la cuenta o acceso revocado (también por paquete)
```

| Estado (valor en el código) | Cómo lo ve el usuario | Qué significa |
|---|---|---|
| `sin_acceso` | «Sin acceso» | Sin contraseña y sin invitación registrada. No puede entrar. |
| `invitado` | «Invitación enviada» | Sin contraseña, con `access_invited_at`. Solo sirve el último enlace y vence a los 7 días; una invitación vencida sigue viéndose así hasta que se reenvía. |
| `debe_cambiar` | «Debe cambiar su contraseña» | Con contraseña y `must_change_password`. Entra, pero solo ve la pantalla de cambio de contraseña. Aquí cae también quien tiene una contraseña temporal de CF-11 (`password_origin = temporary`). |
| `con_acceso` | «Con acceso» | Con contraseña y sin cambio pendiente. El alumno que sigue con su NIP del SII sale en este estado, aunque al entrar Nexus le obliga a cambiarlo (lo decide el origen de la contraseña, `password_origin = sii_nip`). |

## Paso a paso

**Cómo nace la cuenta**

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 1 | Admin | «Personas y puestos» › «Dar de alta» (`/personas`, `core.people`) | `CreateStaffUser`, y después `InviteUser` | `core.user.create`. Usuario obligatorio (sin espacios en los extremos, único; se guarda en mayúsculas, AC-26), nombre de hasta 160 caracteres, correo opcional del dominio institucional y que ningún otro usuario tenga (`UserAccountRules`) | Cuenta activa, sin contraseña y con `must_change_password`; bitácora «Dio de alta al usuario …, sin acceso». Lleva a su ficha para nombrarla | Con correo y `core.user.invite`, la invitación de la fila 5. Sin correo, el aviso dice que queda sin acceso hasta capturarlo; si la invitación falla, el alta queda y el aviso lo dice |
| 2 | Jefe o admin, en Docentes | Alta o reactivación de un docente, «Dar de alta usuarios» de la lista de Docentes, importación de docentes | `SyncTeacherAccess` (crea con `CreateStaffUser`); `ProvisionTeacherUsers` en la cola (`ProvisionTeacherUsersJob`) | Docente activo. Si ya hay un usuario con su RFC, se liga solo si está activo, no es de otro docente y no tiene más puesto que `docente`; si no, queda en conflicto. Una cuenta dada de baja por el panel no se reactiva | Cuenta sin acceso con el puesto `docente`. Si el docente tiene correo personal y ningún otro usuario lo usa, la cuenta nace con ese correo, sin confirmar; la invitación lo reemplaza. Detalle en [Captura docente](07-captura-docente.md) | — |
| 3 | Nexus (migración del SII) | Paso `staff` de la migración | `SyncStaffMember` | Cada RFC de la plantilla del SII y cada docente activo | Si no existe, cuenta sin acceso ni puesto, con el correo del SII si nadie más lo tiene; pone el tipo de personal. Una cuenta existente conserva nombre, correo, acceso y puestos | — |
| 4 | Nexus (migración del SII) | Paso de cuentas de alumnos, por bloques en la cola | `SyncStudentAccounts` (`SyncStudentAccountsJob`) | Alumno migrado. Activa solo si su estatus es activo o baja temporal y no está borrado; una cuenta con puesto del personal sigue activa; una dada de baja por el panel no se toca | Usuario = número de control, contraseña = su NIP con bcrypt (`password_origin = sii_nip`) mientras no tenga una propia, correo institucional calculado si está libre, puesto `alumno` | — |

**La invitación de acceso**

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 5 | Admin | Ficha de la persona › «Acciones» › «Enviar invitación» o «Reenviar invitación» (`/personas/{user}`); ficha del docente; «Correos y colas» › «Reenviar» (`/configuracion/correos-y-colas`) | `InviteUser` → `SendAccessInvitation` (del admin) | `core.user.invite`. Cuenta activa, sin contraseña, que no sea de alumno, con correo institucional (`UserAccountRules::invitationBlocker`); el correo no puede ser de otro usuario. Que tenga un puesto no lo impide | `users.email` = ese correo, sin confirmar; `access_invited_at` = ahora; `access_invited_by` = el admin. El enlace anterior deja de servir. Bitácora `access-invited` con el correo | La persona: correo con su usuario y el enlace (sale de la cola; ver [Correo y notificaciones](04-correo-y-notificaciones.md)) |
| 6 | Nexus o jefe de departamento | Al validar la revisión de docentes; al capturar después el correo, adscribir o crear el usuario; ficha del docente › «Enviar invitación» o «Reenviar invitación» | `InviteReviewTeachers` (en la cola); `InviteTeacherAccess::resend` (el jefe); los dos → `SendAccessInvitation` (automática) | Solo con el envío `catalog_validation.teacher_invitation` encendido (CE-03; por omisión, apagado: el trabajo no invita a nadie y la ficha dice «Por ahora el acceso lo da el admin.»). Docente activo, sin contraseña, con correo institucional y sin otro puesto del personal vigente o por empezar. El jefe manda la primera solo si un departamento del docente ya validó su catálogo de docentes | Igual que la fila 5, con `access_invited_by` nulo. Detalle en [Validación de catálogos](06-validacion-de-catalogos.md) | El docente, por correo |
| 7 | Nexus | Al publicar una orden de selección | `InviteSelectionTeachers` (`InviteSelectionTeachersJob`) → `InviteTeacherAccess::forSelection` | Docente activo de la cola, con usuario sin contraseña, sin invitación vigente y sin otro puesto del personal. Si un departamento suyo ya validó su catálogo de docentes, va a su correo institucional (o, si no lo tiene, al personal); si no, al personal (o, si no lo tiene, al institucional). Sin ningún correo válido no sale. No depende del envío de la validación: es del envío `staffing.selection_invitation` (SEL-13, CE-03); apagado, el trabajo no invita a nadie | Igual que la fila 6, con ese correo. Detalle en [Orden de selección](13-orden-de-seleccion.md) | El docente, por correo |
| 8 | Jefe de departamento o admin | Ficha del docente › «Reenviar al correo personal»; monitor de la orden de selección › «Enviar invitación» o «Reenviar invitación» (para quien no tiene correo institucional) | `InviteTeacherAccess::resendToPersonal` → `SendAccessInvitation` (automática) | `faculty.teacher_user.invite` sobre un departamento del docente. En la ficha, el jefe solo con el envío `catalog_validation.teacher_invitation` encendido; el admin siempre. El monitor pide además `staffing.selection.manage` (de fábrica, solo el admin). Docente activo sin correo institucional, con correo personal válido, en la cola de una orden de selección no cancelada, con usuario sin contraseña y sin otro puesto del personal | Igual que la fila 6, a su correo personal; el enlace anterior deja de servir | El docente, en su correo personal (excepción SEL-13 de CE-01) |
| 9 | Admin | Ficha de la persona › «Editar datos» | `UpdateUserProfile` | `core.user.update`; no se edita la cuenta de un alumno. El correo nuevo, del dominio institucional y libre | Cambiar el correo lo deja sin confirmar, borra el enlace de restablecer pendiente y deja sin efecto la invitación pendiente (no la reenvía) | El correo anterior recibe el aviso del cambio (`UserEmailChanged`), sin enlaces |
| 10 | Jefe o admin, en Docentes | Correo institucional del docente | `UpdateTeacher` | Quien puede cambiar el correo institucional del docente (ver [Captura docente](07-captura-docente.md)). La invitación solo se toca si su usuario no tiene contraseña y ya tenía una | Correo nuevo: la invitación se manda otra vez a ese correo. Correo borrado, docente inactivo o con otro puesto: se deja sin efecto (`CancelAccessInvitation`). Si el usuario ya tiene contraseña, o nunca se le invitó, solo cambia la ficha del docente: el correo de la cuenta, al que van los enlaces para restablecer la contraseña, no cambia (lo cambia el admin con «Editar datos», fila 9) | El docente, si se reenvió |

**El correo de la cuenta y quién reenvía la invitación**

El correo de la cuenta (`users.email`) es al que van la invitación y los enlaces para restablecer la contraseña. Es
distinto del correo institucional y del personal de la ficha del docente (`teachers.institutional_email`,
`teachers.email`).

- **Al crear la cuenta** lo pone quien la crea: el correo institucional que captura el admin en «Dar de alta»; el del
  SII en la migración del personal; el correo personal del docente al crear su usuario desde Docentes; el institucional
  calculado del alumno. En los tres últimos, solo si ningún otro usuario lo tiene.
- **Cada invitación** lo reemplaza por el correo al que va y lo deja sin confirmar; al activar el acceso queda
  confirmado. Dejar sin efecto una invitación (`CancelAccessInvitation`) borra el correo si seguía sin confirmar.
- **Después de activar**, solo lo cambia el admin con «Editar datos» (fila 9), y queda sin confirmar. Cambiar el
  correo institucional en la ficha del docente no lo toca si la cuenta ya tiene contraseña o nunca se invitó (fila 10).
- **Para mandar un enlace de restablecer**, `PasswordResetRules` pide, en este orden: cuenta activa, con contraseña,
  correo de un dominio institucional y, salvo que lo mande el admin, correo confirmado. Al alumno (sin ningún puesto del
  personal) no se le pide confirmado. A un correo que no es institucional no sale ningún enlace, ni el del admin.
- **Quién manda o reenvía una invitación:** el admin siempre (ficha de la persona, ficha del docente, «Correos y
  colas», monitor de la orden de selección), a cualquier cuenta activa sin contraseña que no sea de alumno y tenga correo
  institucional, tenga o no un puesto. El jefe de departamento, solo a sus docentes sin otro puesto del personal y solo con
  el envío `catalog_validation.teacher_invitation` encendido (supuesto por confirmar); apagado, que es lo de omisión,
  solo el admin. Nexus manda sola la de la validación y la de la orden de selección, cada una solo con su envío
  encendido (`catalog_validation.teacher_invitation` y `staffing.selection_invitation`, CE-03); la de un botón es del
  envío `core.access_invitation`.

**Activar el acceso**

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 11 | Persona invitada | «Activa tu acceso» (GET `/acceso/{user}/{hash}`, `access.accept`; el botón del correo dice «Activar mi acceso»), con la credencial de las pantallas de contraseña (1.145) | — (solo muestra el formulario) | Firma válida y no vencida; huella de la invitación vigente (mismo correo, misma hora y mismo admin); cuenta activa, sin contraseña y con correo; si la invitación fue automática, sin puesto del personal vigente o por empezar. Si algo falla: «Este enlace ya no sirve» (403), sin decir qué; la página dice «Puede que haya vencido, que ya se haya usado o que te hayan mandado uno más nuevo. Pide a tu jefe de departamento que te reenvíe la invitación.» y ofrece «Ir a iniciar sesión» | Nada: abrir el enlace no escribe | — |
| 12 | Persona invitada | El mismo enlace (POST, `access.accept.store`), 60 por minuto por IP | `AcceptAccessInvitation` | Las de la fila 11. Contraseña confirmada, de 8 o más caracteres con letras y números, distinta de la por defecto; el botón «Activar mi acceso» sigue apagado hasta que la contraseña cumple, y si aun así el servidor la rechaza, regresa al formulario del mismo enlace. El formulario lleva el usuario en un campo que los gestores de contraseñas reconocen, y los campos de contraseña no ponen mayúsculas ni corrigen solos | Contraseña propia (`password_origin = user`), sin cambio obligatorio, correo confirmado, «Recordarme» anterior inválido. Cierra la sesión que hubiera en ese equipo, inicia la suya y va a Inicio. Bitácora `access-accepted` | — |

**Entrar**

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 13 | Persona | Pantalla de acceso (`/login`, de Fortify) | `FortifyServiceProvider::authenticate`; `RequirePasswordChange`, `UpgradePasswordHash`; al entrar, `RecordLogin` | El usuario escrito se pasa a mayúsculas antes de buscarlo y de contar los fallos (AC-26). Esperas crecientes por usuario desde el 5.º fallo, 5 intentos por minuto por usuario e IP, 60 por IP y 120 por red (AC-14). Cuenta activa, con contraseña y bien escrita (al alumno con NIP corto se le completa con ceros). Inexistente, inactiva o sin acceso: el mismo mensaje que una contraseña incorrecta. Si ninguno de sus perfiles está habilitado (AC-21): «Tu acceso a Nexus todavía no está habilitado.» | `last_login_at`. Si escribió la contraseña por defecto, `must_change_password` = verdadero. El hash del NIP se rehace con el costo normal. Perfil activo: el último que usó (`users.last_role`) si aún lo tiene; si no, el primero | — |
| 14 | Persona con cambio pendiente | «Cambiar contraseña» (GET `/cambiar-contrasena`, `user-password.edit`; PUT `user-password.update`) | `UpdateUserPassword` (y `AcceptPrivacyNotice` en la misma transacción) | `EnsurePasswordIsChanged` la lleva ahí si tiene `must_change_password` o entra con el NIP del SII; mientras tanto solo ve esa pantalla, el aviso público, la recuperación y salir (JSON o Livewire: 403). Contraseña actual, nueva confirmada, distinta, conforme y no la por defecto; si no ha aceptado el aviso, la casilla «He leído el aviso de privacidad…» es obligatoria | Contraseña propia, sin cambio obligatorio, «Recordarme» anterior inválido; las demás sesiones se cierran en su siguiente petición. Acuse con folio de la bitácora y «Entrar a Nexus» hacia la página que había pedido. Bitácora `password-changed` (y `privacy-notice-accepted`) | — |
| 15 | Persona sin el aviso vigente aceptado | «Aviso de privacidad» (GET y POST `/aviso-de-privacidad/aceptar`, `privacy-notice.accept` y `.store`) | `AcceptPrivacyNotice` | `EnsurePrivacyNoticeAccepted`: `privacy_notice_version` distinta de la vigente (`2026-03-03`). Mientras tanto solo ve esa pantalla, el aviso público, la de cambio de contraseña y salir (JSON o Livewire: 403). «Salir» cierra la sesión | `privacy_notice_accepted_at` y `privacy_notice_version`; bitácora `privacy-notice-accepted` con la versión. Sigue a la página que había pedido | — |
| 16 | Cualquiera | Aviso de privacidad público (`/aviso-de-privacidad`, `privacy-notice`), 240 por minuto | — | Sin sesión; enlazado desde la pantalla de acceso y la de cambio de contraseña | — | — |
| 17 | Persona | «Cambiar contraseña» desde el menú de la banda, su Resumen o «Mis datos» | `UpdateUserPassword` | Igual que la fila 14, voluntario; «Volver sin cambiarla» regresa a la página anterior | Igual que la fila 14 | — |

**Recuperar la contraseña**

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 18 | Persona | «¿Olvidaste tu contraseña?» (GET `/recuperar-contrasena`, `password.request`; POST `password.email`) | `SendPasswordResetLinkJob` (3 intentos) → `SendPasswordResetLink` | Pide el usuario, nunca el correo, y responde siempre igual. Límites: 3 por usuario cada 15 minutos, 10 por minuto por IP, un enlace por usuario por minuto. Solo se manda si la cuenta está activa, tiene contraseña y correo institucional, y ese correo está confirmado; al alumno (sin puestos del personal) no se le pide confirmado | Token nuevo, que reemplaza al anterior; bitácora `password-reset-link-issued` con el correo, sin el token | La persona: correo con el enlace, que vale 60 minutos |
| 19 | Admin | Ficha de la persona o del docente › «Acciones» › «Restablecer y enviar por correo» | `SendUserPasswordReset` | `core.user.reset_password`. Cuenta activa, con contraseña y correo institucional (no pide que esté confirmado); no otro enlace en el último minuto. Sin cuenta de envío conectada la entrada sale deshabilitada con «No hay cuenta de envío conectada» (CF-08, CF-S9) | Token marcado con el admin (`issued_by`); bitácora. Si el correo falla, borra el token y deja otra entrada; si falla por falta de cuenta de envío, el aviso dice «Usa «Restablecer sin correo».» | La persona: el correo sale en la misma petición, no en la cola |
| 19 bis | Admin | Ficha de la persona o del docente › «Acciones» › «Restablecer sin correo» (confirma con el diálogo de Nexus, `x-confirm`) | `ResetUserPasswordToDefault` | `core.user.reset_password`. Cualquier cuenta activa menos la propia, con o sin correo institucional y con o sin contraseña previa (a una que nunca la tuvo le da acceso con la por defecto, supuesto por confirmar); no depende de la cuenta de envío (CF-10) | Contraseña por defecto de la institución con `must_change_password` y `password_origin = default` (el admin no la ve); rota el `remember_token` (cierra sus demás sesiones) y borra los enlaces de restablecimiento pendientes. Bitácora `password-reset-to-default` con el admin como causante y `mail_sent = false`, nunca la contraseña. Al entrar, la persona cambia la contraseña (fila 14) | Nadie: no usa correo ni cola, y no hay aviso en la campana |
| 19 ter | Admin | Orden de selección › pestaña «Turnos del día», «Enviar credenciales» (modal con el correo de destino; si ya eligió su contraseña, el aviso de que se reemplaza; si ya se le mandaron, cuándo y que la contraseña de ese correo deja de servir) o «Enviar credenciales a los de este día», solo a quienes nunca entraron ni las recibieron (ver [Orden de selección](13-orden-de-seleccion.md), paso 17 sexies); también con la selección en borrador | `SendTeacherCredentials::byAdmin` (Faculty) → `SendTemporaryCredentials` | `core.user.invite`. Docente activo y sin borrar, con usuario y correo institucional; cuenta activa, no de alumno, no la propia. Si la cuenta ya se usa (contraseña propia o correo confirmado), el correo institucional del docente tiene que ser el de su cuenta; si no, «Ya usa su cuenta, que tiene otro correo: corrige el correo o usa «Restablecer y enviar por correo».». El correo tiene que salir de verdad: con el transporte `log` o `array` no se manda (ADR-0024), ni sin cuenta de envío conectada (CF-08). La pantalla siempre pide confirmar con el correo de destino a la vista, avisa que se reemplaza si tiene una contraseña propia y dice si ya se le mandaron; un rechazo sale en el modal con «No cambió nada.» | Contraseña temporal de 12 caracteres con hash, `password_origin = temporary`, `must_change_password`, `credentials_sent_at`; rota el `remember_token` (cierra sus demás sesiones) y borra los enlaces de restablecimiento pendientes. Bitácora `user_temporary_credentials_sent` con el correo, nunca la contraseña. Todo en una transacción con el encolado del correo: si no se puede encolar, no cambia nada. Si se encola y después el servicio de correo no lo entrega, la contraseña nueva ya quedó: el correo queda «Fallido» en «Correos y colas» (y «Turnos del día» lo dice en la línea de acceso del docente) y el admin lo reintenta ahí (misma contraseña) o vuelve a mandar las credenciales (otra). Si la cola está detenida, el correo queda pendiente, no fallido, y sale cuando la cola vuelve a correr | La persona: correo con su usuario, la contraseña temporal y el enlace a la pantalla de acceso (en cola, cifrado) |
| 20 | Persona | El enlace (GET `/restablecer-contrasena`, `password.reset`; POST `password.update`) | `ResetForgottenPassword` | Token vigente, el último, de un usuario que sigue cumpliendo la fila 18 o 19; si no, «Este enlace ya no sirve» (403). Contraseña confirmada, conforme y no la por defecto | Contraseña propia, sin cambio obligatorio, correo confirmado, «Recordarme» inválido, token borrado; las demás sesiones se cierran. No inicia sesión: vuelve a la pantalla de acceso con un aviso. Bitácora `password-reset-with-link` | — |

**Perfil activo y periodos**

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 21 | Persona con dos o más puestos | Credencial de la banda › «Actuando como» | `SwitchRole` | Que tenga ese puesto y esté habilitado (AC-21) | `users.last_role` y el perfil de la sesión; olvida las páginas recientes del menú; bitácora «Cambió al perfil …»; va a Inicio. Las otras pestañas abiertas con el perfil anterior reciben 419 y ofrecen recargar (AZ-S5) | — |
| 22 | Persona | Credencial › «Periodo» (consulta) y «Carga» | `SetActiveContext` | «Carga» solo para quien trabaja la carga | Solo la sesión (sin bitácora); olvida las páginas recientes y recarga la página | — |

**Contenido de la pantalla de acceso**

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 23 | Comunicación y Difusión o admin | «Avisos y atajos» › Avisos (`/configuracion/avisos-y-atajos`, `core.login-content`; en el menú de Comunicación o de Configuración) | `CreateLoginNotice`, `UpdateLoginNotice`, `SetLoginNoticeActive`, `MoveLoginNotice`, `DeleteLoginNotice` | `core.login_notice.manage`. Título; enlace solo http(s); fin después del inicio; imagen jpg, png o webp de hasta 5 MB | El aviso sale en el carrusel mientras esté activo, sin borrar y vigente, por su orden; borrar es lógico y conserva la imagen; bitácora | — |
| 24 | Comunicación y Difusión o admin | «Avisos y atajos» › Atajos | `CreateLoginShortcut`, `UpdateLoginShortcut`, `SetLoginShortcutActive`, `MoveLoginShortcut`, `DeleteLoginShortcut` | `core.login_shortcut.manage`. Un enlace http(s) o un pdf de hasta 10 MB | El botón «Atajos» aparece sobre la foto mientras haya alguno activo y vigente; se consulta sin sesión | — |

**Baja, reactivación y revocación**

| # | Quién | Dónde (pantalla y ruta) | Qué hace (Action) | Condiciones | Qué cambia | A quién avisa |
|---|---|---|---|---|---|---|
| 25 | Admin | Ficha de la persona › «Acciones» › «Dar de baja» (cajón con vista previa) | `DeactivateUser` | `core.user.deactivate`. Motivo de la lista (Renuncia, Jubilación, Cambio de área, Fin de nombramiento, Otro) y nota opcional de hasta 500 caracteres. No a uno mismo, no a un alumno, no a una cuenta ya inactiva, no si deja algún día sin admin vigente (hoy incluido) | Termina hoy cada nombramiento vigente y quita los que no han empezado, salvo `docente` y `alumno`. Cuenta inactiva, sin contraseña, sin invitación y sin enlace de restablecer; `deactivated_at` y `deactivated_by`. Su sesión se cierra en la siguiente petición. Bitácora con el motivo y la nota | Nadie |
| 26 | Admin | Ficha › «Acciones» › «Reactivar» | `ReactivateUser`, y después `InviteUser` | `core.user.reactivate`. Solo una cuenta que dio de baja el panel; la de un docente se reactiva en Docentes y la de un alumno sigue su estatus | Cuenta activa, sin acceso y sin la marca de baja. Si es el mismo día de la baja, esos nombramientos terminan ayer (o se quitan, si empezaban hoy). Los puestos no regresan | La persona recibe la invitación si tiene correo institucional; si no, el aviso pide capturarlo y mandarla desde la ficha |
| 27 | Jefe de departamento | Revisión de docentes: agregar a un docente inactivo | `RevokeUserAccess` | Ver [Validación de catálogos](06-validacion-de-catalogos.md) | Quita contraseña e invitación; vuelve a entrar solo con una invitación nueva | — |
| 28 | Jefe o admin, en Docentes | Desactivar a un docente | `SetTeacherActive` → `SyncTeacherAccess` | Si le queda otro puesto del personal vigente, o es admin vigente o hace falta para que ningún día quede sin admin, la cuenta sigue activa | Terminan sus jefaturas académicas. Si no le queda otro puesto: cuenta inactiva (conserva su contraseña) y, si no tenía contraseña, su invitación queda sin efecto. Ver [Captura docente](07-captura-docente.md) | — |
| 29 | Admin | «Parámetros» › «Módulos» › «Quién inicia sesión» (`/configuracion/parametros`) | `UpdateSettings` (parámetro `core.role_access`) | `core.access.manage`; el admin nunca se apaga | Un perfil apagado deja de contar; quien se queda sin perfiles no entra, y con la sesión abierta sale en su siguiente petición con «Tu acceso a Nexus todavía no está habilitado.» | — |
| 30 | Operador del servidor | `php artisan core:provision-staff <csv> [--dry-run]` | `UpdateUserProfile`, `SetStaffPhoto`, `GrantDefaultAccess` | CSV `usuario,nombre,foto` en el servidor; la cuenta debe existir, ser del personal y estar activa; requiere `NEXUS_DEFAULT_PASSWORD` | Corrige el nombre, pone la foto y, a quien no eligió su contraseña ni tiene una temporal de CF-11, le pone la por defecto con cambio obligatorio (`password_origin = default`) | — |
| 31 | Operador del servidor | Paquete de datos con `core.access_invitation` (`php artisan data:apply`, en el servidor `nexus datos aplicar`; ver [datos-produccion.md](../../operacion/datos-produccion.md)) | `CancelAccessInvitation`; con `estado: sin_acceso`, `RevokeUserAccess` | Usuario existente. Con `estado: sin_efecto` no toca a quien ya activó su cuenta (la línea dice «ya tiene contraseña») y sin invitación vigente no cambia nada | `sin_efecto`: el enlace de la invitación deja de servir y la persona queda sin acceso. `sin_acceso`: quita contraseña, invitación y credenciales temporales aunque ya la haya activado, sin dar de baja la cuenta; en la orden de selección vuelve a salir con «Enviar invitación». Bitácora del paquete | — |

## Reglas que aplican

- `AC-01` — sin contraseña no hay acceso; el login responde igual a un usuario inexistente, inactivo o sin acceso, y `EnsureUserIsActive` cierra la sesión de quien se queda inactivo o sin contraseña.
- `AC-03`, `AC-05`, `CF-07` — el personal entra por la invitación del admin; el panel solo pone la contraseña por defecto en «Restablecer sin correo» (CF-10), y una temporal solo en «Enviar credenciales» (CF-11).
- `AC-07`, `AC-08` — invitación por enlace de 7 días; solo sirve el último; la automática no abre a quien tiene un puesto del personal, la del admin sí (`AccessInvitationLink::opens`).
- `AC-09` — invitación automática al validar el catálogo de docentes, apagada por omisión con su envío `catalog_validation.teacher_invitation` (CE-03).
- `AC-10`, `AC-11`, `AC-12`, `AC-14` — cuentas de alumno con NIP del SII, NIP corto completado con ceros, cambio obligatorio del NIP y frenos contra adivinar contraseñas.
- `AC-16`, `AC-17`, `AC-18` — recuperación por enlace al correo institucional confirmado, 60 minutos, una vez, con límites por usuario y por IP.
- `AC-21` — «Quién inicia sesión» por perfil; `EnsureAccessIsEnabled` saca a quien se queda sin ninguno.
- `AC-22`, `AC-23` — todo usuario acepta el aviso de privacidad vigente antes de usar Nexus; la página pública siempre está enlazada y lleva, igual que la pantalla de aceptación, la línea de derechos «© 2026 Instituto Tecnológico de Ciudad Juárez | Nexus. Todos los derechos reservados | Centro de Cómputo» (componente `core::copyright`, LG-03, tarea 1.110).
- `AC-25` — la sesión se cierra tras el tiempo sin actividad configurado (15 minutos por omisión).
- `CF-10` — «Restablecer sin correo»: contraseña por defecto con cambio obligatorio, sin correo ni campana, a cualquier cuenta activa menos la propia.
- `CF-11` — credenciales temporales por correo: contraseña propia de la persona, nunca la por defecto; mismo correo y misma guardia que la invitación, y a una cuenta que ya se usa solo el correo de su cuenta; no cambia nada si el correo no sale de verdad (`log` o `array`), si no hay cuenta de envío o si no se puede encolar; si se encola y el servicio de correo no lo entrega, la contraseña nueva ya quedó y el admin reintenta o vuelve a mandar; con la cola detenida, el correo espera y sale al volver a correr.
- `AC-26` — el usuario se guarda siempre en mayúsculas (modelo, CHECK `users_username_uppercase` y migración que convierte los existentes) y quien lo escribe puede usar minúsculas: login, recuperación, enlace y comandos lo normalizan antes de buscar.
- `CF-05`, `CF-06`, `CF-08`, `CF-09`, `CF-S3`, `CF-S4` — baja, reactivación y restablecimiento desde el panel; la baja del panel se respeta en Faculty y en la migración del SII; la cuenta de un alumno es de solo lectura.
- `CF-S6`, `LG-01`, `LG-02`, `LG-03` — avisos y atajos de la pantalla de acceso, con su vigencia.
- `CO-11` — `core:provision-staff` pone la contraseña por defecto en lote; en el panel solo lo hace «Restablecer sin correo» (CF-10).
- `AZ-S4`, `AZ-S5`, `AZ-S6` — perfil activo al entrar, pestañas con otro perfil y cambio de perfil.
- `AZ-S12` — no se da de baja a quien dejaría algún día sin admin vigente.
- `MN-08`, `MN-09` — con su perfil de jefe de departamento, «Docentes» no sale en el menú (y, enfocado en validar, solo ve Mi espacio y lo que valida); la ficha del docente, donde reenvía la invitación, se abre desde la revisión de docentes.
- `SEL-13`, `CE-01` — la invitación de una orden de selección puede ir al correo personal; cualquier otra, solo al institucional.

## Lo que hace solo el sistema

- **En cada petición** (grupo `web`, `bootstrap/app.php`): `AuthenticateSession` cierra las demás sesiones cuando cambia la contraseña; `CloseIdleSession` cierra la que pasó su plazo sin actividad (AC-25) y lleva a la pantalla de acceso con su aviso; `EnsureUserIsActive` saca a quien quedó inactivo o sin contraseña («Tu sesión terminó. Vuelve a iniciar sesión.»); `EnsureAccessIsEnabled` saca a quien se quedó sin perfil habilitado; `EnsurePasswordIsChanged` y `EnsurePrivacyNoticeAccepted` retienen en sus pantallas.
- **Al iniciar sesión** (evento `Login`): `RecordLogin` anota `last_login_at` y `ForgetActiveRole` olvida el perfil de una sesión anterior.
- **Colas:** el correo de la invitación (`AccessInvitation`) y el aviso del cambio de correo (`UserEmailChanged`) salen después del commit; el de las credenciales temporales (`TemporaryCredentials`) se encola cifrado dentro de la transacción que cambia la contraseña (no después del commit): si no se puede encolar, la contraseña no cambia; si se encola y el servicio de correo no lo entrega, sí cambió, y se reintenta desde «Correos y colas»; `SendPasswordResetLinkJob` manda el enlace de autoservicio (3 intentos, uno por minuto); `InviteReviewTeachersJob`, `InviteSelectionTeachersJob`, `ProvisionTeacherUsersJob` y `SyncStudentAccountsJob` crean cuentas o invitan por lotes.
- **Otras pestañas:** `ActiveRoleHook` rechaza con 419 la acción de una pestaña pintada con otro perfil y ofrece recargar.
- **Eventos sin escucha hoy:** `StaffUserCreated`, `UserProfileUpdated`, `UserDeactivated` y `UserReactivated` salen después del commit, pero ningún módulo los atiende.

## Dónde está en el código

- Actions: `app/Modules/Core/Actions/` — `CreateStaffUser`, `SyncStaffMember`, `InviteUser`, `SendAccessInvitation`, `CancelAccessInvitation`, `AcceptAccessInvitation`, `UpdateUserPassword`, `RequirePasswordChange`, `UpgradePasswordHash`, `RecordLogin`, `AcceptPrivacyNotice`, `SendPasswordResetLink`, `SendUserPasswordReset`, `ResetUserPasswordToDefault`, `SendTemporaryCredentials` (CF-11), `ResetForgottenPassword`, `UpdateUserProfile`, `DeactivateUser`, `ReactivateUser`, `RevokeUserAccess`, `GrantDefaultAccess`, `SwitchRole`, `SetActiveContext`, y las de `LoginNotice` y `LoginShortcut`.
- Reglas y apoyo: `app/Modules/Core/Rules/UserAccountRules.php`, `PasswordResetRules.php`, `AccessRequirements.php`; `app/Modules/Core/Support/AccessInvitationLink.php`, `Username.php`, `PasswordResetTokens.php`, `PrivacyNotice.php`, `LoginThrottle.php`; `app/Modules/Core/Authorization/RoleAccess.php`, `SessionTimeout.php`.
- Login y Fortify: `app/Modules/Core/Providers/FortifyServiceProvider.php`, `config/fortify.php`, `app/Modules/Core/Http/Responses/`.
- Controladores y middleware: `app/Modules/Core/Http/Controllers/` (`AccessInvitationPage`, `ChangePasswordPage`, `AcceptPrivacyNoticePage`, `ForgotPasswordPage`, `ResetPasswordPage`); `app/Modules/Core/Http/Middleware/` (`EnsureUserIsActive`, `EnsureAccessIsEnabled`, `EnsurePasswordIsChanged`, `EnsurePrivacyNoticeAccepted`, `CloseIdleSession`); `bootstrap/app.php`.
- Rutas: `app/Modules/Core/Routes/web.php`.
- Pantallas: `app/Modules/Core/Livewire/pages/people`, `person` (con `Livewire/Concerns/ManagesAccount.php`), `login-content`, `components/context-switcher`; vistas en `app/Modules/Core/Views/auth/` y `Views/privacy-notice/`.
- Enums: `app/Modules/Core/Enums/UserAccess.php`, `PasswordOrigin.php`, `DeactivationReason.php`.
- Policies: `app/Modules/Core/Policies/UserPolicy.php`, `LoginNoticePolicy.php`, `LoginShortcutPolicy.php`, `MailLogPolicy.php` (`resendInvitation`).
- Avisos: `app/Modules/Core/Notifications/TemporaryCredentials.php` (CF-11).
- Otros módulos: `app/Modules/Faculty/Actions/SyncTeacherAccess.php`, `InviteTeacherAccess.php`, `SendTeacherCredentials.php` (CF-11), `ProvisionTeacherUsers.php`, `UpdateTeacher.php`; `app/Modules/CatalogValidation/Actions/InviteReviewTeachers.php` y sus listeners; `app/Modules/Staffing/Actions/Selection/InviteSelectionTeachers.php` y el monitor `app/Modules/Staffing/Livewire/pages/selection-admin` con su pestaña «Turnos del día» (`Livewire/components/selection-day`); `app/Modules/Students/Actions/SyncStudentAccounts.php`; `app/Modules/Imports/Sii/Steps/StaffStep.php`; `app/Modules/Core/Console/ProvisionStaffCommand.php`.
- Pruebas: `tests/Feature/Core/` — `AccessInvitationTest`, `InviteUserTest`, `LoginTest`, `SiiNipLoginTest`, `LoginThrottleTest`, `ChangePasswordTest`, `PrivacyNoticeAcceptanceTest`, `PasswordResetTest`, `SendUserPasswordResetTest`, `ResetUserPasswordToDefaultTest`, `SendTemporaryCredentialsTest`, `DeactivateUserTest`, `ReactivateUserTest`, `SwitchRoleTest`, `ContextSwitcherTest`, `RoleAccessTest`, `SessionTimeoutTest`, `LoginContentActionsTest`, `ProvisionStaffCommandTest`; `tests/Feature/Faculty/SendTeacherCredentialsTest.php`.
